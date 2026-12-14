<?php
/**
 * Action Scheduler queue for sync runs.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild;

use Bobuild\Sync\Chain;
use Bobuild\Sync\Runner;
use Bobuild\Sync\RunState;
use Bobuild\Sync\SyncConfig;
use Bobuild\Wp\Assets;
use Bobuild\Wp\Clients;
use Bobuild\Wp\Fields;
use Bobuild\Wp\LinkStore;
use Bobuild\Wp\Posts;

/**
 * Decides when a sync is due and processes it in short batches.
 */
final class Scheduler {

	public static function hooks(): void {
		add_action( 'init', array( self::class, 'ensure_dispatch' ) );
		add_action( 'bobuild_dispatch', array( self::class, 'dispatch' ) );
		add_action( 'bobuild_sync_batch', array( self::class, 'batch' ) );
		add_action( 'action_scheduler_failed_action', array( self::class, 'failed_action' ) );
	}

	public static function ensure_dispatch(): void {
		if ( ! function_exists( 'as_has_scheduled_action' ) || ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}
		if ( ! as_has_scheduled_action( 'bobuild_dispatch', array(), 'bobuild' ) ) {
			as_schedule_recurring_action( time() + 60, 5 * MINUTE_IN_SECONDS, 'bobuild_dispatch', array(), 'bobuild', true );
		}
	}

	public static function dispatch(): void {
		foreach ( Repository::syncs() as $sync ) {
			if ( ! is_array( $sync ) ) {
				continue;
			}
			$id      = (string) $sync['id'];
			$running = Runs::running( $id );
			if ( $running > 0 ) {
				self::resume( $id, $running );
				continue;
			}
			$mode = self::due( $sync );
			if ( null !== $mode ) {
				self::start( $id, $mode );
			}
		}
	}

	public static function start( string $sync_id, string $mode, bool $inline = false ): int {
		$sync = Repository::sync( $sync_id );
		if ( null === $sync ) {
			return 0;
		}
		if ( 'incremental' === $mode && '' === (string) ( $sync['modified_field'] ?? '' ) ) {
			$mode = 'full';
		}
		if ( ! self::lock( $sync_id ) ) {
			return 0;
		}
		$modified = '';
		if ( 'incremental' === $mode ) {
			$modified = wp_date( 'Y-m-d H:i:s', time() - 120 );
		}
		$run_id = Runs::create( $sync_id, $mode, $modified );
		if ( $inline ) {
			self::process( $run_id, null );
			return $run_id;
		}
		self::enqueue( $run_id, 1 );
		return $run_id;
	}

	/**
	 * @param int|string $run_id Run id passed by Action Scheduler.
	 */
	public static function batch( int|string $run_id ): void {
		self::process( (int) $run_id, time() + 20 );
	}

	/**
	 * A batch that dies leaves the run marked running and holds the queue.
	 *
	 * @param int $action_id Action Scheduler action id.
	 */
	public static function failed_action( int $action_id ): void {
		if ( ! class_exists( 'ActionScheduler' ) ) {
			return;
		}
		$action = \ActionScheduler::store()->fetch_action( $action_id );
		if ( ! is_object( $action ) || ! method_exists( $action, 'get_hook' ) || 'bobuild_sync_batch' !== $action->get_hook() ) {
			return;
		}
		$args   = method_exists( $action, 'get_args' ) ? $action->get_args() : array();
		$args   = is_array( $args ) ? $args : array();
		$run_id = (int) ( $args['run_id'] ?? 0 );
		$state  = Runs::load( $run_id );
		if ( null === $state || 'running' !== $state->status ) {
			return;
		}
		self::unlock( $state->sync_id );
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( 'bobuild_sync_batch', array( 'run_id' => $run_id ), 'bobuild' ) ) {
			return;
		}
		self::enqueue( $run_id, 1 );
	}

	public static function refresh_post( int $post_id ): bool {
		$sync_id     = (string) get_post_meta( $post_id, '_bobuild_sync_id', true );
		$endpoint_id = (string) get_post_meta( $post_id, '_bobuild_endpoint_id', true );
		$record_id   = (int) get_post_meta( $post_id, '_bobuild_record_id', true );
		$stored      = Repository::sync( $sync_id );
		if ( null === $stored || $record_id <= 0 ) {
			return false;
		}
		$config   = SyncConfig::from_array( $stored );
		$endpoint = null;
		foreach ( $config->endpoints as $candidate ) {
			if ( $candidate['id'] === $endpoint_id ) {
				$endpoint = $candidate;
			}
		}
		if ( null === $endpoint ) {
			return false;
		}
		$state          = new RunState();
		$state->sync_id = $sync_id;
		$state->mode    = 'full';
		self::runner()->record( $config, $state, $endpoint, $record_id );
		return 'failed' !== $state->status;
	}

	private static function resume( string $sync_id, int $run_id ): void {
		if ( ! self::lock( $sync_id ) ) {
			return;
		}
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( 'bobuild_sync_batch', array( 'run_id' => $run_id ), 'bobuild' ) ) {
			self::unlock( $sync_id );
			return;
		}
		self::enqueue( $run_id, 1 );
	}

	private static function process( int $run_id, ?int $deadline ): void {
		$state = Runs::load( $run_id );
		if ( null === $state || 'running' !== $state->status ) {
			return;
		}
		$stored = Repository::sync( $state->sync_id );
		if ( null === $stored ) {
			$state->status = 'failed';
			$state->add_error( 'The sync was deleted.' );
			Runs::save( $state );
			self::unlock( $state->sync_id );
			return;
		}
		self::touch( $state->sync_id );
		$runner = self::runner();
		$config = SyncConfig::from_array( $stored );
		$steps  = 0;
		do {
			$state = $runner->step( $config, $state, $deadline );
			Runs::save( $state );
			foreach ( $state->watermarks as $endpoint_id => $value ) {
				Repository::set_watermark( $state->sync_id, (string) $endpoint_id, (string) $value );
			}
			++$steps;
			if ( null !== $state->retry_after ) {
				self::enqueue( $run_id, $state->retry_after );
				return;
			}
		} while ( 'running' === $state->status && ( null === $deadline || time() < $deadline ) && $steps < 10000 );

		if ( 'running' === $state->status ) {
			self::enqueue( $run_id, 1 );
			return;
		}
		self::unlock( $state->sync_id );
		if ( 'complete' !== $state->status ) {
			return;
		}
		$summaries = array();
		foreach ( Repository::syncs() as $sync ) {
			if ( is_array( $sync ) ) {
				$summaries[] = array(
					'id'        => (string) $sync['id'],
					'run_after' => (string) ( $sync['run_after'] ?? '' ),
				);
			}
		}
		foreach ( Chain::followers( $state->sync_id, $summaries ) as $next ) {
			self::start( $next, $state->mode );
		}
	}

	/**
	 * @param array<string,mixed> $sync Sync.
	 */
	private static function due( array $sync ): ?string {
		if ( ! empty( $sync['schedule_paused'] ) ) {
			return null;
		}
		$modified  = (string) ( $sync['modified_field'] ?? '' );
		$regular   = self::seconds( (string) ( $sync['interval'] ?? 'hourly' ) );
		$full      = self::seconds( (string) ( $sync['full_interval'] ?? 'daily' ) );
		$full_wait = '' === $modified ? $regular : $full;
		if ( $full_wait > 0 && self::elapsed( (string) $sync['id'], 'full' ) >= $full_wait ) {
			return 'full';
		}
		if ( '' !== $modified && $regular > 0 && self::elapsed( (string) $sync['id'], 'incremental' ) >= $regular ) {
			return 'incremental';
		}
		return null;
	}

	private static function elapsed( string $sync_id, string $mode ): int {
		$last = Runs::last_finished( $sync_id, $mode );
		if ( 0 === $last ) {
			return PHP_INT_MAX;
		}
		return time() - $last;
	}

	private static function seconds( string $interval ): int {
		return match ( $interval ) {
			'15min' => 15 * MINUTE_IN_SECONDS,
			'hourly' => HOUR_IN_SECONDS,
			'twicedaily' => 12 * HOUR_IN_SECONDS,
			'daily' => DAY_IN_SECONDS,
			'weekly' => 7 * DAY_IN_SECONDS,
			default => 0,
		};
	}

	private static function enqueue( int $run_id, int $delay ): void {
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}
		as_schedule_single_action( time() + max( 1, $delay ), 'bobuild_sync_batch', array( 'run_id' => $run_id ), 'bobuild' );
	}

	private static function lock( string $sync_id ): bool {
		$key = self::lock_key( $sync_id );
		if ( add_option( $key, time(), '', false ) ) {
			return true;
		}
		$started = (int) get_option( $key, 0 );
		if ( time() - $started > 15 * MINUTE_IN_SECONDS ) {
			update_option( $key, time(), false );
			return true;
		}
		return false;
	}

	private static function touch( string $sync_id ): void {
		update_option( self::lock_key( $sync_id ), time(), false );
	}

	private static function unlock( string $sync_id ): void {
		delete_option( self::lock_key( $sync_id ) );
	}

	private static function lock_key( string $sync_id ): string {
		return 'bobuild_lock_' . $sync_id;
	}

	private static function runner(): Runner {
		return new Runner( new Clients(), new LinkStore(), new Posts(), new Fields(), new Assets() );
	}
}

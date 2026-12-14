<?php
/**
 * WP-CLI command.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild;

/**
 * wp bobuild run <sync-id> [--full]
 */
final class Cli {

	public static function register(): void {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
			return;
		}
		\WP_CLI::add_command( 'bobuild run', array( self::class, 'run' ) );
	}

	/**
	 * Run a sync now.
	 *
	 * ## OPTIONS
	 *
	 * <sync-id>
	 * : Sync id.
	 *
	 * [--full]
	 * : Read the whole endpoint and remove missing posts when the strategy says so.
	 *
	 * @param list<string>         $args       Positional args.
	 * @param array<string,mixed>  $assoc_args Flags.
	 */
	public static function run( array $args, array $assoc_args ): void {
		$id = $args[0] ?? '';
		if ( null === Repository::sync( $id ) ) {
			\WP_CLI::error( 'Unknown sync.' );
		}
		$mode = isset( $assoc_args['full'] ) ? 'full' : 'incremental';
		$run  = Scheduler::start( $id, $mode, true );
		if ( 0 === $run ) {
			\WP_CLI::error( 'A run for this sync is already in progress.' );
		}
		$state = Runs::load( $run );
		if ( null === $state ) {
			\WP_CLI::error( 'The run did not start.' );
		}
		\WP_CLI::success( wp_json_encode( $state->stats ) ?: $state->status );
	}
}

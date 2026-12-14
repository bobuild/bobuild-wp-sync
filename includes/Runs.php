<?php
/**
 * Run rows.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild;

use Bobuild\Sync\RunState;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- run history lives in a plugin table.

/**
 * Persists run cursors in bobuild_runs.
 */
final class Runs {

	public static function create( string $sync_id, string $mode, string $modified_after ): int {
		global $wpdb;

		$now = current_time( 'mysql', true );
		$wpdb->insert(
			self::table(),
			array(
				'sync_id'        => $sync_id,
				'mode'           => $mode,
				'status'         => 'running',
				'phase'          => 'fetch',
				'endpoint_index' => 0,
				'modified_after' => $modified_after,
				'stats'          => wp_json_encode( ( new RunState() )->stats ),
				'watermarks'     => '{}',
				'started_at'     => $now,
				'updated_at'     => $now,
			)
		);
		return (int) $wpdb->insert_id;
	}

	public static function load( int $id ): ?RunState {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			return null;
		}
		$state                  = new RunState();
		$state->id              = (int) $row['id'];
		$state->sync_id         = (string) $row['sync_id'];
		$state->mode            = (string) $row['mode'];
		$state->status          = (string) $row['status'];
		$state->phase           = (string) $row['phase'];
		$state->endpoint_index  = (int) $row['endpoint_index'];
		$state->cursor          = is_string( $row['cursor_url'] ) && '' !== $row['cursor_url'] ? $row['cursor_url'] : null;
		$state->modified_after  = (string) $row['modified_after'];
		$stats                  = json_decode( (string) $row['stats'], true );
		$marks                  = json_decode( (string) $row['watermarks'], true );
		if ( is_array( $stats ) ) {
			$state->stats = array_merge( $state->stats, $stats );
		}
		if ( is_array( $marks ) ) {
			$state->watermarks = $marks;
		}
		return $state;
	}

	public static function save( RunState $state ): void {
		global $wpdb;

		$finished = in_array( $state->status, array( 'complete', 'failed' ), true ) ? current_time( 'mysql', true ) : null;
		$wpdb->update(
			self::table(),
			array(
				'status'         => $state->status,
				'phase'          => $state->phase,
				'endpoint_index' => $state->endpoint_index,
				'cursor_url'     => $state->cursor ?? '',
				'stats'          => wp_json_encode( $state->stats ),
				'watermarks'     => wp_json_encode( $state->watermarks ),
				'updated_at'     => current_time( 'mysql', true ),
				'finished_at'    => $finished,
			),
			array( 'id' => $state->id )
		);
	}

	public static function running( string $sync_id ): int {
		global $wpdb;

		$id = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE sync_id = %s AND status = %s ORDER BY id DESC LIMIT 1', self::table(), $sync_id, 'running' ) );
		return (int) $id;
	}

	public static function last_finished( string $sync_id, string $mode ): int {
		global $wpdb;

		$at = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT finished_at FROM %i WHERE sync_id = %s AND mode = %s AND status = %s ORDER BY id DESC LIMIT 1',
				self::table(),
				$sync_id,
				$mode,
				'complete'
			)
		);
		if ( ! is_string( $at ) || '' === $at ) {
			return 0;
		}
		$stamp = strtotime( $at . ' UTC' );
		return false === $stamp ? 0 : $stamp;
	}

	/**
	 * @return list<array<string,mixed>>
	 */
	public static function recent( int $limit = 50 ): array {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', self::table(), $limit ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'bobuild_runs';
	}
}

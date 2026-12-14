<?php
/**
 * Link rows in the database.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild\Wp;

use Bobuild\Sync\LinkStore as LinkStorePort;

/**
 * Maps a Bobuild record on one endpoint to a WordPress post.
 */
final class LinkStore implements LinkStorePort {

	public function find_for_endpoint( string $sync_id, string $endpoint_id, array $record_ids ): array {
		if ( array() === $record_ids ) {
			return array();
		}
		global $wpdb;

		$placeholders = implode( ',', array_fill( 0, count( $record_ids ), '%d' ) );
		$sql          = "SELECT record_id, post_id, content_hash, pending FROM {$this->table()} WHERE sync_id = %s AND endpoint_id = %s AND record_id IN ({$placeholders})";
		$prepared     = $wpdb->prepare( $sql, array_merge( array( $sync_id, $endpoint_id ), $record_ids ) );
		$rows         = $wpdb->get_results( $prepared, ARRAY_A );
		$out          = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (int) $row['record_id'] ] = array(
				'post_id'      => (int) $row['post_id'],
				'content_hash' => (string) $row['content_hash'],
				'pending'      => '1' === (string) $row['pending'],
			);
		}
		return $out;
	}

	public function resolve( string $sync_id, string $endpoint_key, array $record_ids ): array {
		if ( '' === $sync_id || array() === $record_ids ) {
			return array();
		}
		global $wpdb;

		$placeholders = implode( ',', array_fill( 0, count( $record_ids ), '%d' ) );
		$sql          = "SELECT record_id, post_id FROM {$this->table()} WHERE sync_id = %s AND endpoint_key = %s AND record_id IN ({$placeholders})";
		$prepared     = $wpdb->prepare( $sql, array_merge( array( $sync_id, $endpoint_key ), $record_ids ) );
		$rows         = $wpdb->get_results( $prepared, ARRAY_A );
		$out          = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (int) $row['record_id'] ] = (int) $row['post_id'];
		}
		return $out;
	}

	public function save( string $sync_id, string $endpoint_id, string $endpoint_key, int $record_id, int $post_id, string $hash, bool $pending, int $run_id ): void {
		global $wpdb;

		$table    = $this->table();
		$existing = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, last_run_id FROM {$table} WHERE sync_id = %s AND endpoint_id = %s AND record_id = %d",
				$sync_id,
				$endpoint_id,
				$record_id
			),
			ARRAY_A
		);
		if ( 0 === $run_id && is_array( $existing ) ) {
			$run_id = (int) $existing['last_run_id'];
		}
		$data = array(
			'sync_id'      => $sync_id,
			'endpoint_id'  => $endpoint_id,
			'endpoint_key' => $endpoint_key,
			'record_id'    => $record_id,
			'post_id'      => $post_id,
			'content_hash' => $hash,
			'pending'      => $pending ? 1 : 0,
			'last_run_id'  => $run_id,
		);
		if ( is_array( $existing ) ) {
			$wpdb->update( $table, $data, array( 'id' => (int) $existing['id'] ) );
			return;
		}
		$wpdb->insert( $table, $data );
	}

	public function stamp( string $sync_id, string $endpoint_id, array $record_ids, int $run_id ): void {
		if ( array() === $record_ids || 0 === $run_id ) {
			return;
		}
		global $wpdb;

		$placeholders = implode( ',', array_fill( 0, count( $record_ids ), '%d' ) );
		$sql          = "UPDATE {$this->table()} SET last_run_id = %d WHERE sync_id = %s AND endpoint_id = %s AND record_id IN ({$placeholders})";
		$wpdb->query( $wpdb->prepare( $sql, array_merge( array( $run_id, $sync_id, $endpoint_id ), $record_ids ) ) );
	}

	public function stale( string $sync_id, string $endpoint_id, int $run_id, int $limit ): array {
		global $wpdb;

		$sql  = "SELECT l.id AS link_id, l.post_id, l.record_id
			FROM {$this->table()} l
			LEFT JOIN {$wpdb->postmeta} m ON m.post_id = l.post_id AND m.meta_key = '_bobuild_paused' AND m.meta_value = '1'
			WHERE l.sync_id = %s AND l.endpoint_id = %s AND l.last_run_id <> %d AND m.meta_id IS NULL
			LIMIT %d";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $sync_id, $endpoint_id, $run_id, $limit ), ARRAY_A );
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array(
				'link_id'   => (int) $row['link_id'],
				'post_id'   => (int) $row['post_id'],
				'record_id' => (int) $row['record_id'],
			);
		}
		return $out;
	}

	public function delete( int $link_id ): void {
		global $wpdb;
		$wpdb->delete( $this->table(), array( 'id' => $link_id ), array( '%d' ) );
	}

	private function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'bobuild_links';
	}
}

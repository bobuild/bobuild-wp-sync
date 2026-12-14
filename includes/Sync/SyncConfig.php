<?php
/**
 * The part of a sync the runner needs.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild\Sync;

/**
 * Normalized sync configuration.
 */
final class SyncConfig {

	/**
	 * @param list<array{id:string,connection_id:string,path:string,key:string}> $endpoints
	 * @param list<array<string,mixed>>                                          $mappings
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $strategy,
		public readonly string $post_status,
		public readonly int $author,
		public readonly string $modified_field,
		public readonly string $endpoint_taxonomy,
		public readonly string $post_type,
		public readonly array $endpoints,
		public readonly array $mappings
	) {
	}

	/**
	 * @param array<string,mixed> $data Stored sync.
	 */
	public static function from_array( array $data ): self {
		$endpoints = array();
		foreach ( (array) ( $data['endpoints'] ?? array() ) as $endpoint ) {
			if ( ! is_array( $endpoint ) ) {
				continue;
			}
			$endpoints[] = array(
				'id'            => (string) ( $endpoint['id'] ?? '' ),
				'connection_id' => (string) ( $endpoint['connection_id'] ?? '' ),
				'path'          => (string) ( $endpoint['path'] ?? '' ),
				'key'           => (string) ( $endpoint['key'] ?? '' ),
			);
		}
		$mappings = array();
		foreach ( (array) ( $data['mappings'] ?? array() ) as $mapping ) {
			if ( is_array( $mapping ) ) {
				$mappings[] = $mapping;
			}
		}
		$strategy = (string) ( $data['strategy'] ?? 'add_update' );
		if ( ! in_array( $strategy, array( 'add', 'add_update', 'add_update_prune' ), true ) ) {
			$strategy = 'add_update';
		}
		$status = (string) ( $data['post_status'] ?? 'publish' );
		if ( ! in_array( $status, array( 'publish', 'draft', 'pending', 'private' ), true ) ) {
			$status = 'publish';
		}
		return new self(
			(string) ( $data['id'] ?? '' ),
			$strategy,
			$status,
			(int) ( $data['author'] ?? 0 ),
			(string) ( $data['modified_field'] ?? '' ),
			(string) ( $data['endpoint_taxonomy'] ?? '' ),
			(string) ( $data['post_type'] ?? '' ),
			$endpoints,
			$mappings
		);
	}
}

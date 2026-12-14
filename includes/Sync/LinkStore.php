<?php
/**
 * Identity rows: one Bobuild record on one endpoint, and the post it became.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild\Sync;

/**
 * The runner looks up and updates links through this port.
 */
interface LinkStore {

	/**
	 * @param list<int> $record_ids Bobuild ids on this page.
	 * @return array<int,array{post_id:int,content_hash:string,pending:bool}>
	 */
	public function find_for_endpoint( string $sync_id, string $endpoint_id, array $record_ids ): array;

	/**
	 * @param list<int> $record_ids Bobuild ids to resolve inside one endpoint key.
	 * @return array<int,int> Bobuild id => WordPress post id.
	 */
	public function resolve( string $sync_id, string $endpoint_key, array $record_ids ): array;

	public function save( string $sync_id, string $endpoint_id, string $endpoint_key, int $record_id, int $post_id, string $hash, bool $pending, int $run_id ): void;

	/**
	 * @param list<int> $record_ids Records seen on this page.
	 */
	public function stamp( string $sync_id, string $endpoint_id, array $record_ids, int $run_id ): void;

	/**
	 * Rows this run did not see. Paused posts are omitted.
	 *
	 * @return list<array{link_id:int,post_id:int,record_id:int}>
	 */
	public function stale( string $sync_id, string $endpoint_id, int $run_id, int $limit ): array;

	public function delete( int $link_id ): void;
}

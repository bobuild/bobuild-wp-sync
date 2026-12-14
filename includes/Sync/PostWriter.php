<?php
/**
 * Creates and updates the WordPress post for one record.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild\Sync;

/**
 * Post storage used by the runner.
 */
interface PostWriter {

	public function is_paused( int $post_id ): bool;

	/**
	 * @param array<string,mixed> $core Post fields and sync identity. Absent keys are left alone on update.
	 */
	public function upsert( ?int $existing_post_id, array $core ): int;

	public function thumbnail( int $post_id, int $attachment_id ): void;

	public function trash( int $post_id ): void;
}

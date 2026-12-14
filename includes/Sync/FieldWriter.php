<?php
/**
 * Writes mapped values that are not the post title, content, excerpt, slug, or status.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild\Sync;

/**
 * Custom fields, taxonomies, relations, and fields from other plugins.
 */
interface FieldWriter {

	/**
	 * @param array<string,mixed> $mapping Mapping row.
	 */
	public function write( int $post_id, array $mapping, mixed $value ): void;
}

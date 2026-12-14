<?php
/**
 * Turns file URLs into media-library attachment ids.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild\Sync;

/**
 * Image and file downloads used by the runner.
 */
interface AssetStore {

	/**
	 * @param list<string> $urls HTTPS URLs.
	 * @return array{ids:list<int>,downloaded:int}
	 */
	public function attachments( int $post_id, array $urls, string $alt, string $slot ): array;
}

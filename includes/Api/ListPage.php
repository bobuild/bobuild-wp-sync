<?php
/**
 * One page from a Bobuild List endpoint.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild\Api;

/**
 * Result of a single List request.
 */
final class ListPage {

	/**
	 * @param list<array<string,mixed>> $items Records on this page.
	 */
	public function __construct(
		public readonly int $status,
		public readonly array $items,
		public readonly ?string $next,
		public readonly ?int $retry_after,
		public readonly string $error,
		public readonly string $url
	) {
	}

	public function ok(): bool {
		return $this->status >= 200 && $this->status < 300 && '' === $this->error;
	}
}

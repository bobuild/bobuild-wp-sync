<?php
/**
 * List client bound to one endpoint.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild\Api;

/**
 * Fetches pages for a single endpoint. The runner does not see API keys.
 */
interface EndpointClient {

	/**
	 * @param array<string,string> $query Filters that must survive paging.
	 */
	public function page( ?string $next, array $query ): ListPage;
}

<?php
/**
 * List clients bound to stored connections.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild\Wp;

use Bobuild\Api\Client;
use Bobuild\Api\EndpointClient;
use Bobuild\Api\EndpointClients;
use Bobuild\Api\ListPage;
use Bobuild\Repository;
use Bobuild\Support;

/**
 * Looks up the API key for an endpoint and returns a client for that app.
 */
final class Clients implements EndpointClients {

	public function for_endpoint( array $endpoint ): EndpointClient {
		$connection = Repository::connection( $endpoint['connection_id'] );
		$origin     = Support::origin( (string) ( $connection['host'] ?? '' ) );
		$key        = (string) ( $connection['api_key'] ?? '' );
		if ( null === $connection || '' === $origin || '' === $key ) {
			return new FailingClient( 'The endpoint has no usable connection.' );
		}
		return new BoundClient( new Client( new Transport(), $origin, $key ), $endpoint['path'] );
	}
}

/**
 * Client plus the path configured on one endpoint.
 */
final class BoundClient implements EndpointClient {

	public function __construct(
		private readonly Client $client,
		private readonly string $path
	) {
	}

	public function page( ?string $next, array $query ): ListPage {
		return $this->client->page( $next, $this->path, $query );
	}
}

/**
 * Used when a connection is missing so the run records an error and moves on.
 */
final class FailingClient implements EndpointClient {

	public function __construct( private readonly string $error ) {
	}

	public function page( ?string $next, array $query ): ListPage {
		return new ListPage( 0, array(), null, null, $this->error, '' );
	}
}

<?php
/**
 * Builds a client for the connection an endpoint points at.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild\Api;

/**
 * The runner asks this for one client per endpoint.
 */
interface EndpointClients {

	/**
	 * @param array{id:string,connection_id:string,path:string,key:string} $endpoint Endpoint.
	 */
	public function for_endpoint( array $endpoint ): EndpointClient;
}

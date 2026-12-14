<?php
/**
 * WordPress HTTP transport.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild\Wp;

use Bobuild\HttpClient;

/**
 * HTTP through the WordPress HTTP API.
 */
final class Transport implements HttpClient {

	public function send( string $method, string $url, array $headers, ?string $body, float $timeout ): array {
		$args = array(
			'method'      => $method,
			'timeout'     => $timeout,
			'redirection' => 3,
			'headers'     => $headers,
		);
		if ( null !== $body ) {
			$args['body'] = $body;
		}
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return array(
				'status'  => 0,
				'body'    => '',
				'headers' => array(),
			);
		}
		$flat = array();
		foreach ( wp_remote_retrieve_headers( $response ) as $name => $value ) {
			$flat[ strtolower( (string) $name ) ] = is_array( $value ) ? implode( ', ', $value ) : (string) $value;
		}
		return array(
			'status'  => (int) wp_remote_retrieve_response_code( $response ),
			'body'    => (string) wp_remote_retrieve_body( $response ),
			'headers' => $flat,
		);
	}
}

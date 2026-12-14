<?php
/**
 * Bobuild List endpoint client.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild\Api;

use Bobuild\Client as BobuildClient;
use Bobuild\HttpClient;
use Bobuild\Support;

/**
 * Fetches one page through the official Bobuild client and keeps extra filters on later pages.
 */
final class Client {

	private readonly BobuildClient $client;

	public function __construct(
		HttpClient $transport,
		private readonly string $origin,
		string $api_key
	) {
		// phpcs:disable WordPress.WP.AlternativeFunctions.parse_url_parse_url -- this class is also constructed from tests that do not load WordPress.
		$host = (string) parse_url( $origin, PHP_URL_HOST );
		$port = parse_url( $origin, PHP_URL_PORT );
		// phpcs:enable WordPress.WP.AlternativeFunctions.parse_url_parse_url
		if ( is_int( $port ) ) {
			$host .= ':' . $port;
		}
		$this->client         = new BobuildClient( $host, $api_key, $transport );
		$this->client->useTls = str_starts_with( $origin, 'https://' );
	}

	/**
	 * @param array<string,string> $query Filters that must stay on every page, such as a modified-at bound.
	 */
	public function page( ?string $next, string $path, array $query ): ListPage {
		if ( null === $next || '' === $next ) {
			$url = $this->origin . '/_api' . Support::path( $path );
		} else {
			$url = $this->absolute( $next, $path );
		}

		$url  = $this->with_query( $url, $query );
		$page = $this->client->getPage( $url );

		return new ListPage( $page->status, $page->items, $page->next, $page->retryAfter, $page->error, $page->url );
	}

	/**
	 * Request an absolute next link as the server returned it. Resolve a relative one against the connection.
	 */
	private function absolute( string $next, string $path ): string {
		if ( preg_match( '#^https?://#i', $next ) ) {
			return $next;
		}
		if ( str_starts_with( $next, '//' ) ) {
			return 'https:' . $next;
		}
		if ( str_starts_with( $next, '?' ) ) {
			return $this->origin . '/_api' . Support::path( $path ) . $next;
		}
		if ( str_starts_with( $next, '/' ) ) {
			return $this->origin . $next;
		}
		return $this->origin . '/' . $next;
	}

	/**
	 * Append required filters the next link dropped. Leave the rest of the URL untouched
	 * so a keyset cursor Bobuild generated stays intact.
	 *
	 * @param array<string,string> $query
	 */
	private function with_query( string $url, array $query ): string {
		if ( array() === $query ) {
			return $url;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- this class is also constructed from tests that do not load WordPress.
		$parts = parse_url( $url );
		$raw   = (string) ( $parts['query'] ?? '' );
		$extra = array();
		foreach ( $query as $key => $value ) {
			if ( ! $this->query_has( $raw, (string) $key ) ) {
				$extra[] = $key . '=' . rawurlencode( (string) $value );
			}
		}
		if ( array() === $extra ) {
			return $url;
		}
		$base = strtok( $url, '?' );
		$base = is_string( $base ) ? $base : $url;
		$add  = implode( '&', $extra );
		if ( '' === $raw ) {
			return $base . '?' . $add;
		}
		return $base . '?' . $raw . '&' . $add;
	}

	private function query_has( string $raw, string $key ): bool {
		if ( '' === $raw ) {
			return false;
		}
		foreach ( explode( '&', $raw ) as $pair ) {
			$name = rawurldecode( explode( '=', $pair, 2 )[0] );
			if ( $name === $key ) {
				return true;
			}
		}
		return false;
	}
}

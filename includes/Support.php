<?php
/**
 * Small helpers shared by the sync core.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild;

/**
 * Array, host, and id helpers with no WordPress dependency.
 */
final class Support {

	/**
	 * Read a dot path from a record.
	 *
	 * @param array<string,mixed> $record Record.
	 */
	public static function get_path( array $record, string $path ): mixed {
		if ( '' === $path ) {
			return null;
		}
		$cursor = $record;
		foreach ( explode( '.', $path ) as $part ) {
			if ( ! is_array( $cursor ) || ! array_key_exists( $part, $cursor ) ) {
				return null;
			}
			$cursor = $cursor[ $part ];
		}
		return $cursor;
	}

	/**
	 * Build https://host from a hostname or URL the user pasted.
	 */
	public static function origin( string $host ): string {
		$host = trim( $host );
		$host = (string) preg_replace( '#^https?://#i', '', $host );
		$host = rtrim( $host, '/' );
		$host = (string) preg_replace( '#/.*$#', '', $host );
		if ( ! preg_match( '#^[A-Za-z0-9.-]+(?::\d+)?$#', $host ) ) {
			return '';
		}
		return 'https://' . $host;
	}

	/**
	 * Normalize a List path to a leading-slash suffix with no /_api prefix.
	 */
	public static function path( string $path ): string {
		$path = trim( $path );
		if ( preg_match( '#^https?://[^/]+(?<p>/.*)$#i', $path, $m ) ) {
			$path = $m['p'];
		}
		$path = '/' . ltrim( $path, '/' );
		if ( str_starts_with( $path, '/_api/' ) ) {
			$path = substr( $path, 5 );
		} elseif ( '/_api' === $path ) {
			$path = '/';
		}
		$q = strpos( $path, '?' );
		if ( false !== $q ) {
			$path = substr( $path, 0, $q );
		}
		return rtrim( $path, '/' ) ?: '/';
	}

	public static function slug( string $text ): string {
		$text = strtolower( trim( $text ) );
		$text = preg_replace( '/[^a-z0-9]+/', '-', $text );
		return trim( is_string( $text ) ? $text : '', '-' );
	}

	public static function id(): string {
		return bin2hex( random_bytes( 6 ) );
	}

	public static function secret(): string {
		return bin2hex( random_bytes( 16 ) );
	}

	/**
	 * Numeric record id from the field the sync mapped to ID.
	 *
	 * @param array<string,mixed> $record One item from a List response.
	 */
	public static function record_id( array $record, string $key ): int {
		$value = self::get_path( $record, $key );
		if ( is_bool( $value ) || ! is_numeric( $value ) ) {
			return 0;
		}
		return (int) $value;
	}

	/**
	 * Guess a sample kind for the mapping screen.
	 */
	public static function kind( mixed $value ): string {
		if ( is_array( $value ) ) {
			return 'list';
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			return 'number';
		}
		if ( is_bool( $value ) ) {
			return 'text';
		}
		if ( ! is_string( $value ) ) {
			return 'text';
		}
		if ( preg_match( '#^https?://#i', $value ) ) {
			return 'url';
		}
		if ( preg_match( '#^\d{4}-\d{2}-\d{2}(?:[ T]\d{2}:\d{2}:\d{2})?$#', $value ) ) {
			return 'date';
		}
		if ( is_numeric( $value ) ) {
			return 'number';
		}
		return 'text';
	}

	/**
	 * Short display string for a sample value.
	 */
	public static function sample_text( mixed $value ): string {
		if ( is_array( $value ) ) {
			$encoded = json_encode( $value );
			$value   = is_string( $encoded ) ? $encoded : '';
		} elseif ( is_bool( $value ) ) {
			$value = $value ? 'true' : 'false';
		} elseif ( null === $value ) {
			$value = '';
		} else {
			$value = (string) $value;
		}
		if ( strlen( $value ) > 80 ) {
			return substr( $value, 0, 77 ) . '...';
		}
		return $value;
	}
}

<?php
/**
 * List endpoints from a Bobuild OpenAPI document.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild\Api;

use Bobuild\Support;

/**
 * Reads the paths and response fields a token is allowed to call.
 */
final class OpenApi {

	/**
	 * GET list endpoints, with the /_api prefix removed.
	 *
	 * @param array<string,mixed> $spec OpenAPI document.
	 * @return list<array{path:string,fields:list<array{name:string,type:string}>}>
	 */
	public static function lists( array $spec ): array {
		$paths = $spec['paths'] ?? null;
		if ( ! is_array( $paths ) ) {
			return array();
		}
		$lists = array();
		foreach ( $paths as $raw_path => $item ) {
			if ( ! is_string( $raw_path ) || ! is_array( $item ) || ! is_array( $item['get'] ?? null ) ) {
				continue;
			}
			$path = Support::path( $raw_path );
			if ( '' === $path || '/' === $path || str_contains( $path, '{' ) || str_contains( $path, 'openapi' ) ) {
				continue;
			}
			$fields = self::fields( $spec, $item['get'] );
			if ( array() === $fields ) {
				continue;
			}
			$lists[] = array(
				'path'   => $path,
				'fields' => $fields,
			);
		}
		return $lists;
	}

	/**
	 * One synthetic record so field discovery can suggest a target.
	 *
	 * @param list<array{name:string,type:string}> $fields Response fields.
	 * @return array<string,mixed>
	 */
	public static function example_record( array $fields ): array {
		$record = array();
		foreach ( $fields as $field ) {
			$name = (string) ( $field['name'] ?? '' );
			if ( '' === $name ) {
				continue;
			}
			$record[ $name ] = match ( (string) ( $field['type'] ?? '' ) ) {
				'number', 'integer' => 1,
				'boolean' => true,
				'array' => array( 'Item' ),
				'object' => array( 'id' => 1 ),
				default => 'text',
			};
		}
		return $record;
	}

	/**
	 * @param array<string,mixed> $spec OpenAPI document.
	 * @param array<string,mixed> $operation GET operation.
	 * @return list<array{name:string,type:string}>
	 */
	private static function fields( array $spec, array $operation ): array {
		$schema = $operation['responses']['200']['content']['application/json']['schema'] ?? null;
		if ( ! is_array( $schema ) ) {
			return array();
		}
		$schema = self::resolve( $spec, $schema );
		$items  = $schema['properties']['items'] ?? null;
		if ( ! is_array( $items ) ) {
			return array();
		}
		$items = self::resolve( $spec, $items );
		$item  = $items['items'] ?? null;
		if ( ! is_array( $item ) ) {
			return array();
		}
		$item  = self::resolve( $spec, $item );
		$props = $item['properties'] ?? null;
		if ( ! is_array( $props ) ) {
			return array();
		}
		$fields = array();
		foreach ( $props as $name => $prop ) {
			if ( ! is_string( $name ) || '' === $name ) {
				continue;
			}
			$type = 'string';
			if ( is_array( $prop ) ) {
				$raw = $prop['type'] ?? 'string';
				if ( is_array( $raw ) ) {
					$raw = $raw[0] ?? 'string';
				}
				$type = is_string( $raw ) && '' !== $raw ? $raw : 'string';
			}
			$fields[] = array(
				'name' => $name,
				'type' => $type,
			);
		}
		return $fields;
	}

	/**
	 * @param array<string,mixed> $spec OpenAPI document.
	 * @param array<string,mixed> $schema Schema or a local ref.
	 * @return array<string,mixed>
	 */
	private static function resolve( array $spec, array $schema ): array {
		$ref = $schema['$ref'] ?? null;
		if ( ! is_string( $ref ) || ! str_contains( $ref, '/' ) ) {
			return $schema;
		}
		$name  = rawurldecode( basename( $ref ) );
		$found = $spec['components']['schemas'][ $name ] ?? null;
		return is_array( $found ) ? $found : $schema;
	}
}

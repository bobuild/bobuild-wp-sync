<?php
/**
 * Field hashing and sample inspection.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild\Sync;

use Bobuild\Support;

/**
 * Builds a stable hash of the mapped payload.
 *
 * Signed file URLs rotate their query string. Those changes are ignored so a
 * run does not rewrite a post when the file itself is unchanged.
 */
final class Mapper {

	/**
	 * @param array<string,mixed>        $record   One List item.
	 * @param list<array<string,mixed>>  $mappings Field mappings.
	 */
	public function hash( array $record, array $mappings ): string {
		$payload = array();
		foreach ( $mappings as $mapping ) {
			$key = (string) ( $mapping['key'] ?? '' );
			if ( '' === $key ) {
				continue;
			}
			$payload[ $key ] = $this->normalize( Support::get_path( $record, $key ) );
			$alt             = (string) ( $mapping['alt_key'] ?? '' );
			if ( '' !== $alt ) {
				$payload[ $alt ] = $this->normalize( Support::get_path( $record, $alt ) );
			}
		}
		ksort( $payload );
		$json = json_encode( $payload );
		return hash( 'sha256', is_string( $json ) ? $json : '' );
	}

	public function normalize( mixed $value ): mixed {
		if ( is_array( $value ) ) {
			if ( array_is_list( $value ) ) {
				return array_map( array( $this, 'normalize' ), $value );
			}
			ksort( $value );
			$out = array();
			foreach ( $value as $key => $item ) {
				$out[ $key ] = $this->normalize( $item );
			}
			return $out;
		}
		if ( is_string( $value ) && preg_match( '#^https?://#i', $value ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- hashing runs in tests without WordPress loaded.
			$parts = parse_url( $value );
			if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
				return $value;
			}
			$scheme = isset( $parts['scheme'] ) ? (string) $parts['scheme'] : 'https';
			$path   = isset( $parts['path'] ) ? (string) $parts['path'] : '';
			return $scheme . '://' . $parts['host'] . $path;
		}
		return $value;
	}

	/**
	 * First non-empty value of each top-level key, for the mapping screen.
	 *
	 * @param list<array<string,mixed>> $items Records.
	 * @return array<string,array{value:string,kind:string}>
	 */
	public function samples( array $items ): array {
		$samples = array();
		foreach ( $items as $item ) {
			foreach ( $item as $key => $value ) {
				$key = (string) $key;
				if ( isset( $samples[ $key ] ) || null === $value || '' === $value || array() === $value ) {
					continue;
				}
				$samples[ $key ] = array(
					'value' => Support::sample_text( $value ),
					'kind'  => Support::kind( $value ),
				);
			}
		}
		return $samples;
	}

	/**
	 * One mapping row per field on the sample. A field named id or ID is suggested as the record ID.
	 *
	 * @param list<array<string,mixed>> $items Records.
	 * @return list<array<string,mixed>>
	 */
	public function discover( array $items ): array {
		$found    = $this->first_values( $items );
		$rows     = array();
		$used     = array();
		$id_key   = $this->suggested_id_key( $found );
		if ( null !== $id_key ) {
			$rows[ $id_key ] = $this->discovered_mapping( $id_key, 'record_id' );
			$used[ $id_key ] = true;
		}
		$single   = array(
			'post_title'   => array( 'title', 'name' ),
			'post_content' => array( 'content', 'description', 'body' ),
			'post_excerpt' => array( 'excerpt', 'summary' ),
			'post_name'    => array( 'slug' ),
			'post_status'  => array( 'status' ),
		);
		foreach ( $single as $target => $names ) {
			foreach ( $names as $name ) {
				foreach ( $found as $key => $value ) {
					if ( isset( $used[ $key ] ) || strtolower( $key ) !== $name || ! $this->is_plain( $value ) ) {
						continue;
					}
					$rows[ $key ] = $this->discovered_mapping( $key, $target );
					$used[ $key ] = true;
					continue 3;
				}
			}
		}
		$featured = '';
		foreach ( $found as $key => $value ) {
			if ( isset( $used[ $key ] ) || ! $this->is_url( $value ) || ! $this->looks_like_image( $key ) ) {
				continue;
			}
			$featured = $key;
			break;
		}
		foreach ( $found as $key => $value ) {
			if ( isset( $used[ $key ] ) ) {
				continue;
			}
			if ( $key === $featured ) {
				$rows[ $key ] = $this->discovered_mapping( $key, 'featured_image' );
				continue;
			}
			if ( $this->is_url( $value ) && ( $this->looks_like_image( $key ) || $this->looks_like_file( $key ) ) ) {
				$rows[ $key ] = $this->discovered_mapping( $key, 'file' );
				continue;
			}
			if ( $this->is_file_list( $key, $value ) ) {
				$rows[ $key ] = $this->discovered_mapping( $key, 'gallery' );
				continue;
			}
			if ( $this->is_relation( $value ) ) {
				$rows[ $key ] = $this->discovered_mapping( $key, 'relation' );
				continue;
			}
			if ( $this->is_term_list( $value ) ) {
				$rows[ $key ] = $this->discovered_mapping( $key, 'taxonomy' );
				continue;
			}
			$rows[ $key ] = $this->discovered_mapping( $key, 'meta' );
		}
		$ordered = array();
		foreach ( $found as $key => $value ) {
			$ordered[] = $rows[ $key ];
		}
		return $ordered;
	}

	/**
	 * Keep a mapping the user already chose. Add discovered fields they have not ignored.
	 *
	 * @param list<array<string,mixed>> $mappings   Current mappings.
	 * @param list<array<string,mixed>> $discovered Rows from discover().
	 * @param list<string>              $ignored    Keys the user chose not to import.
	 * @return list<array<string,mixed>>
	 */
	public function merge_discovered( array $mappings, array $discovered, array $ignored ): array {
		$skip = array();
		foreach ( $ignored as $key ) {
			$skip[ (string) $key ] = true;
		}
		$out  = array();
		$seen = array();
		foreach ( $mappings as $mapping ) {
			if ( ! is_array( $mapping ) ) {
				continue;
			}
			$key    = (string) ( $mapping['key'] ?? '' );
			$target = (string) ( $mapping['target'] ?? '' );
			if ( '' === $key || isset( $seen[ $key ] ) || isset( $skip[ $key ] ) || 'skip' === $target ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = $mapping;
		}
		foreach ( $discovered as $mapping ) {
			$key = (string) ( $mapping['key'] ?? '' );
			if ( '' === $key || isset( $seen[ $key ] ) || isset( $skip[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = $mapping;
		}
		return $out;
	}

	/**
	 * @param list<array<string,mixed>> $items Records.
	 * @return array<string,mixed>
	 */
	private function first_values( array $items ): array {
		$found = array();
		foreach ( $items as $item ) {
			foreach ( $item as $key => $value ) {
				$key = (string) $key;
				if ( isset( $found[ $key ] ) || null === $value || '' === $value || array() === $value ) {
					continue;
				}
				$found[ $key ] = $value;
			}
		}
		return $found;
	}

	/**
	 * @return array<string,mixed>
	 */
	private function discovered_mapping( string $key, string $target ): array {
		$machine = $this->machine_key( $key );
		return array(
			'key'           => $key,
			'target'        => $target,
			'meta_key'      => 'meta' === $target || 'relation' === $target ? $machine : '', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- mapping option, not a query.
			'taxonomy'      => 'taxonomy' === $target ? substr( $machine, 0, 32 ) : '',
			'field'         => '',
			'alt_key'       => '',
			'relation_sync' => '',
			'cast'          => '',
			'markdown'      => false,
			'status_map'    => array(),
		);
	}

	/**
	 * Prefer the JSON key id, then ID, when that value is numeric.
	 *
	 * @param array<string,mixed> $found First values.
	 */
	private function suggested_id_key( array $found ): ?string {
		foreach ( array( 'id', 'ID' ) as $key ) {
			if ( ! array_key_exists( $key, $found ) || is_bool( $found[ $key ] ) || ! is_numeric( $found[ $key ] ) ) {
				continue;
			}
			return $key;
		}
		return null;
	}

	private function machine_key( string $key ): string {
		$key = strtolower( $key );
		$key = preg_replace( '/[^a-z0-9_]+/', '_', $key );
		$key = trim( is_string( $key ) ? $key : '', '_' );
		if ( '' === $key ) {
			return 'field';
		}
		return strlen( $key ) > 64 ? substr( $key, 0, 64 ) : $key;
	}

	private function is_plain( mixed $value ): bool {
		return ( is_string( $value ) || is_numeric( $value ) ) && ! $this->is_url( $value );
	}

	private function is_url( mixed $value ): bool {
		return is_string( $value ) && str_starts_with( $value, 'https://' );
	}

	private function looks_like_image( string $key ): bool {
		return $this->key_mentions( $key, array( 'image', 'img', 'logo', 'photo', 'picture', 'avatar', 'thumb', 'cover', 'banner', 'icon' ) );
	}

	private function looks_like_file( string $key ): bool {
		return $this->key_mentions( $key, array( 'file', 'pdf', 'attachment', 'download', 'document', 'brochure', 'media', 'asset' ) );
	}

	/**
	 * @param list<string> $words
	 */
	private function key_mentions( string $key, array $words ): bool {
		$key = strtolower( $key );
		foreach ( $words as $word ) {
			if ( str_contains( $key, $word ) ) {
				return true;
			}
		}
		return false;
	}

	private function is_file_list( string $key, mixed $value ): bool {
		if ( ! is_array( $value ) || ! array_is_list( $value ) || array() === $value ) {
			return false;
		}
		if ( ! $this->looks_like_image( $key ) && ! $this->looks_like_file( $key ) ) {
			return false;
		}
		foreach ( $value as $item ) {
			if ( ! $this->is_url( $item ) ) {
				return false;
			}
		}
		return true;
	}

	private function is_relation( mixed $value ): bool {
		if ( ! is_array( $value ) ) {
			return false;
		}
		if ( ! array_is_list( $value ) ) {
			return isset( $value['id'] ) && is_numeric( $value['id'] );
		}
		if ( array() === $value ) {
			return false;
		}
		foreach ( $value as $item ) {
			$object = is_array( $item ) && isset( $item['id'] ) && is_numeric( $item['id'] );
			$number = is_numeric( $item );
			if ( ! $object && ! $number ) {
				return false;
			}
		}
		return true;
	}

	private function is_term_list( mixed $value ): bool {
		if ( ! is_array( $value ) || ! array_is_list( $value ) || array() === $value ) {
			return false;
		}
		foreach ( $value as $item ) {
			if ( is_array( $item ) || is_bool( $item ) || null === $item ) {
				return false;
			}
			$text = (string) $item;
			if ( '' === $text || strlen( $text ) > 80 || $this->is_url( $item ) ) {
				return false;
			}
		}
		return true;
	}
}

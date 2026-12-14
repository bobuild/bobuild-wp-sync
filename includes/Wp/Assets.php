<?php
/**
 * Media library downloads.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild\Wp;

use Bobuild\Sync\AssetStore;

/**
 * Stores HTTPS files from a List endpoint as attachments.
 *
 * A HEAD request compares length and ETag with the previous download. The file
 * is fetched only when those differ, and replaced only when the bytes differ.
 */
final class Assets implements AssetStore {

	public function attachments( int $post_id, array $urls, string $alt, string $slot ): array {
		if ( $post_id <= 0 ) {
			return array(
				'ids'        => array(),
				'downloaded' => 0,
			);
		}
		$sig        = get_post_meta( $post_id, '_bobuild_media_sig', true );
		$sig        = is_array( $sig ) ? $sig : array();
		$ids        = array();
		$downloaded = 0;
		$skipped    = 0;
		foreach ( array_values( $urls ) as $index => $url ) {
			$key    = $slot . ':' . $index;
			$result = $this->one( $post_id, $url, $alt, isset( $sig[ $key ] ) && is_array( $sig[ $key ] ) ? $sig[ $key ] : null );
			if ( ! empty( $result['skipped'] ) ) {
				++$skipped;
			}
			if ( $result['id'] > 0 ) {
				$ids[]       = $result['id'];
				$sig[ $key ] = $result['sig'];
				if ( $result['downloaded'] ) {
					++$downloaded;
				}
			}
		}
		update_post_meta( $post_id, '_bobuild_media_sig', $sig );
		return array(
			'ids'        => $ids,
			'downloaded' => $downloaded,
			'skipped'    => $skipped,
		);
	}

	/**
	 * @param array<string,mixed>|null $previous Previous signature.
	 * @return array{id:int,downloaded:bool,sig:array<string,mixed>}
	 */
	private function one( int $post_id, string $url, string $alt, ?array $previous ): array {
		$empty = array(
			'id'         => 0,
			'downloaded' => false,
			'skipped'    => false,
			'sig'        => $previous ?? array(),
		);
		if ( ! str_starts_with( $url, 'https://' ) ) {
			return $empty;
		}

		$head   = wp_safe_remote_head( $url, array( 'timeout' => 15, 'redirection' => 2 ) );
		$length = is_wp_error( $head ) ? '' : (string) wp_remote_retrieve_header( $head, 'content-length' );
		$etag   = is_wp_error( $head ) ? '' : trim( (string) wp_remote_retrieve_header( $head, 'etag' ), '"' );
		if ( $this->reusable( $previous, $length, $etag ) ) {
			$this->alt( (int) $previous['id'], $alt );
			return array(
				'id'         => (int) $previous['id'],
				'downloaded' => false,
				'sig'        => $previous,
			);
		}

		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			add_filter( 'image_memory_limit', array( self::class, 'image_memory_limit' ) );
			wp_raise_memory_limit( 'image' );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = download_url( $url, 30 );
		if ( is_wp_error( $tmp ) ) {
			return $empty;
		}
		$hash = md5_file( $tmp );
		$hash = is_string( $hash ) ? $hash : '';
		if ( is_array( $previous ) && $hash !== '' && $hash === (string) ( $previous['hash'] ?? '' ) && get_post( (int) ( $previous['id'] ?? 0 ) ) ) {
			wp_delete_file( $tmp );
			$previous['length'] = $length;
			$previous['etag']   = $etag;
			$this->alt( (int) $previous['id'], $alt );
			return array(
				'id'         => (int) $previous['id'],
				'downloaded' => false,
				'sig'        => $previous,
			);
		}

		if ( $this->too_large( $tmp ) ) {
			wp_delete_file( $tmp );
			$empty['skipped'] = true;
			return $empty;
		}

		$parts = wp_parse_url( $url );
		$name  = basename( is_array( $parts ) ? (string) ( $parts['path'] ?? '' ) : '' );
		if ( '' === $name ) {
			$name = 'file';
		}
		$attachment_id = media_handle_sideload(
			array(
				'name'     => sanitize_file_name( $name ),
				'tmp_name' => $tmp,
			),
			$post_id
		);
		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $tmp );
			return $empty;
		}
		update_post_meta( $attachment_id, '_bobuild_file', '1' );
		$this->alt( (int) $attachment_id, $alt );
		if ( is_array( $previous ) && ! empty( $previous['id'] ) && (int) $previous['id'] !== (int) $attachment_id ) {
			$old = get_post( (int) $previous['id'] );
			if ( $old instanceof \WP_Post && (int) $old->post_parent === $post_id ) {
				wp_delete_attachment( (int) $previous['id'], true );
			}
		}
		return array(
			'id'         => (int) $attachment_id,
			'downloaded' => true,
			'sig'        => array(
				'id'     => (int) $attachment_id,
				'length' => $length,
				'etag'   => $etag,
				'hash'   => $hash,
			),
		);
	}

	/**
	 * @param array<string,mixed>|null $previous Previous signature.
	 */
	private function reusable( ?array $previous, string $length, string $etag ): bool {
		if ( ! is_array( $previous ) || '' === $length || '' === $etag ) {
			return false;
		}
		if ( (string) ( $previous['length'] ?? '' ) !== $length || (string) ( $previous['etag'] ?? '' ) !== $etag ) {
			return false;
		}
		return (bool) get_post( (int) ( $previous['id'] ?? 0 ) );
	}

	/**
	 * Headroom for GD while it builds thumbnails.
	 */
	public static function image_memory_limit(): string {
		return '512M';
	}

	/**
	 * GD keeps several full-size bitmaps in memory while making thumbnails.
	 */
	private function too_large( string $tmp ): bool {
		$info = @getimagesize( $tmp );
		if ( ! is_array( $info ) ) {
			return false;
		}
		$width  = (int) ( $info[0] ?? 0 );
		$height = (int) ( $info[1] ?? 0 );
		if ( $width < 1 || $height < 1 ) {
			return false;
		}
		$limit = function_exists( 'wp_convert_hr_to_bytes' ) ? wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) ) : 0;
		if ( $limit <= 0 ) {
			return false;
		}
		// The decoded bitmap plus the copy GD allocates while resizing.
		$need      = ( $width * $height * 8 ) + ( 32 * 1024 * 1024 );
		$available = $limit - memory_get_usage( true );
		return $need > (int) ( $available * 0.85 );
	}

	private function alt( int $attachment_id, string $alt ): void {
		if ( $attachment_id > 0 && '' !== $alt ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
		}
	}
}

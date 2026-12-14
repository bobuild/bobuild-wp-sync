<?php
/**
 * WordPress posts written by a sync.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild\Wp;

use Bobuild\Sync\PostWriter;

/**
 * Inserts and updates posts, and trashes the ones a full run no longer sees.
 */
final class Posts implements PostWriter {

	public function is_paused( int $post_id ): bool {
		return '1' === (string) get_post_meta( $post_id, '_bobuild_paused', true );
	}

	public function upsert( ?int $existing_post_id, array $core ): int {
		$post = array(
			'post_type' => (string) ( $core['post_type'] ?? 'post' ),
		);
		if ( array_key_exists( 'title', $core ) ) {
			$post['post_title'] = (string) $core['title'];
		}
		if ( array_key_exists( 'content', $core ) ) {
			$post['post_content'] = (string) $core['content'];
		}
		if ( array_key_exists( 'excerpt', $core ) ) {
			$post['post_excerpt'] = (string) $core['excerpt'];
		}
		if ( array_key_exists( 'status', $core ) ) {
			$post['post_status'] = (string) $core['status'];
		}
		if ( array_key_exists( 'author', $core ) ) {
			$post['post_author'] = (int) $core['author'];
		}
		if ( ! empty( $core['set_slug'] ) && isset( $core['slug'] ) && '' !== $core['slug'] ) {
			$post['post_name'] = (string) $core['slug'];
		}

		$filter = static function (): int {
			return 0;
		};
		add_filter( 'wp_revisions_to_keep', $filter, 100 );
		if ( null === $existing_post_id ) {
			$post_id = wp_insert_post( $post, true );
		} else {
			$post['ID'] = $existing_post_id;
			$post_id    = wp_update_post( $post, true );
		}
		remove_filter( 'wp_revisions_to_keep', $filter, 100 );

		if ( is_wp_error( $post_id ) || ! is_int( $post_id ) || $post_id <= 0 ) {
			return 0;
		}

		update_post_meta( $post_id, '_bobuild_sync_id', (string) ( $core['sync_id'] ?? '' ) );
		update_post_meta( $post_id, '_bobuild_endpoint_id', (string) ( $core['endpoint_id'] ?? '' ) );
		update_post_meta( $post_id, '_bobuild_endpoint_key', (string) ( $core['endpoint_key'] ?? '' ) );
		update_post_meta( $post_id, '_bobuild_record_id', (int) ( $core['record_id'] ?? 0 ) );

		$taxonomy = (string) ( $core['taxonomy'] ?? '' );
		$key      = (string) ( $core['endpoint_key'] ?? '' );
		if ( '' !== $taxonomy && '' !== $key && taxonomy_exists( $taxonomy ) ) {
			wp_set_object_terms( $post_id, $key, $taxonomy, false );
		}
		return $post_id;
	}

	public function thumbnail( int $post_id, int $attachment_id ): void {
		if ( $attachment_id > 0 ) {
			set_post_thumbnail( $post_id, $attachment_id );
		}
	}

	public function trash( int $post_id ): void {
		$attachments = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_parent'    => $post_id,
				'post_status'    => 'any',
				'posts_per_page' => 50,
				'fields'         => 'ids',
				'meta_key'       => '_bobuild_file', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only attachments this plugin downloaded.
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- only attachments this plugin downloaded.
			)
		);
		foreach ( $attachments as $attachment_id ) {
			wp_delete_attachment( (int) $attachment_id, true );
		}
		wp_trash_post( $post_id );
	}
}

<?php
/**
 * Mapped values outside the post object.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild\Wp;

use Bobuild\Sync\FieldWriter;

/**
 * Writes custom fields, taxonomies, relations, and fields from other plugins.
 */
final class Fields implements FieldWriter {

	public function write( int $post_id, array $mapping, mixed $value ): void {
		$target = (string) ( $mapping['target'] ?? '' );
		if ( 'taxonomy' === $target ) {
			$this->terms( $post_id, (string) ( $mapping['taxonomy'] ?? '' ), $value );
			return;
		}
		if ( 'relation' === $target || 'relation' === (string) ( $mapping['cast'] ?? '' ) ) {
			$this->relation( $post_id, $mapping, $value );
			return;
		}
		if ( 'acf' === $target && function_exists( 'update_field' ) ) {
			update_field( (string) ( $mapping['field'] ?? '' ), $value, $post_id );
			return;
		}
		if ( 'metabox' === $target ) {
			$field = (string) ( $mapping['field'] ?? '' );
			if ( function_exists( 'rwmb_set_meta' ) ) {
				rwmb_set_meta( $post_id, $field, $value );
				return;
			}
			update_post_meta( $post_id, $field, $value );
			return;
		}
		if ( 'seo' === $target ) {
			$this->seo( $post_id, (string) ( $mapping['field'] ?? '' ), $value );
			return;
		}
		$key = (string) ( $mapping['meta_key'] ?? '' );
		if ( '' === $key ) {
			return;
		}
		if ( null === $value || '' === $value ) {
			delete_post_meta( $post_id, $key );
			return;
		}
		update_post_meta( $post_id, $key, $value );
	}

	private function terms( int $post_id, string $taxonomy, mixed $value ): void {
		if ( '' === $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
			return;
		}
		$names = is_array( $value ) ? $value : array( $value );
		$clean = array();
		foreach ( $names as $name ) {
			if ( is_scalar( $name ) && '' !== (string) $name ) {
				$clean[] = (string) $name;
			}
		}
		wp_set_object_terms( $post_id, $clean, $taxonomy, false );
	}

	/**
	 * @param array<string,mixed> $mapping Mapping row.
	 */
	private function relation( int $post_id, array $mapping, mixed $value ): void {
		$ids     = is_array( $value ) && isset( $value['ids'] ) && is_array( $value['ids'] ) ? $value['ids'] : array();
		$pending = is_array( $value ) && isset( $value['pending'] ) && is_array( $value['pending'] ) ? $value['pending'] : array();
		$target  = (string) ( $mapping['target'] ?? '' );
		$field   = (string) ( $mapping['field'] ?? '' );
		$meta    = (string) ( $mapping['meta_key'] ?? '' );
		if ( 'acf' === $target && function_exists( 'update_field' ) && '' !== $field ) {
			update_field( $field, $ids, $post_id );
		} elseif ( 'metabox' === $target && '' !== $field && function_exists( 'rwmb_set_meta' ) ) {
			rwmb_set_meta( $post_id, $field, $ids );
		} elseif ( '' !== $meta ) {
			update_post_meta( $post_id, $meta, $ids );
		}
		if ( '' !== $meta ) {
			update_post_meta( $post_id, '_bobuild_pending_' . $meta, $pending );
		} elseif ( '' !== $field ) {
			update_post_meta( $post_id, '_bobuild_pending_' . $field, $pending );
		}
	}

	private function seo( int $post_id, string $field, mixed $value ): void {
		$text = is_scalar( $value ) ? (string) $value : '';
		$meta = array(
			'yoast_title'    => '_yoast_wpseo_title',
			'yoast_desc'     => '_yoast_wpseo_metadesc',
			'yoast_focus'    => '_yoast_wpseo_focuskw',
			'rankmath_title' => 'rank_math_title',
			'rankmath_desc'  => 'rank_math_description',
			'rankmath_focus' => 'rank_math_focus_keyword',
			'seopress_title' => '_seopress_titles_title',
			'seopress_desc'  => '_seopress_titles_desc',
			'seopress_focus' => '_seopress_analysis_target_kw',
		);
		if ( isset( $meta[ $field ] ) ) {
			update_post_meta( $post_id, $meta[ $field ], $text );
		}
		if ( ! str_starts_with( $field, 'aioseo_' ) || ! class_exists( '\AIOSEO\Plugin\Common\Models\Post' ) ) {
			return;
		}
		$model = \AIOSEO\Plugin\Common\Models\Post::getPost( $post_id );
		if ( ! is_object( $model ) ) {
			return;
		}
		if ( 'aioseo_title' === $field && property_exists( $model, 'title' ) ) {
			$model->title = $text;
		}
		if ( 'aioseo_desc' === $field && property_exists( $model, 'description' ) ) {
			$model->description = $text;
		}
		if ( method_exists( $model, 'save' ) ) {
			$model->save();
		}
	}
}

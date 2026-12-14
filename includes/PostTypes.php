<?php
/**
 * Post types and taxonomies declared by syncs.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild;

/**
 * Registers a post type and taxonomies for each sync that asks for them.
 */
final class PostTypes {

	public static function hooks(): void {
		add_action( 'init', array( self::class, 'register' ), 5 );
	}

	public static function register(): void {
		foreach ( Repository::syncs() as $sync ) {
			if ( ! is_array( $sync ) ) {
				continue;
			}
			$post_type = (string) ( $sync['post_type'] ?? '' );
			if ( '' === $post_type ) {
				continue;
			}
			if ( 'create' === ( $sync['post_type_mode'] ?? '' ) && ! post_type_exists( $post_type ) ) {
				$singular = (string) ( $sync['singular'] ?? $post_type );
				$plural   = (string) ( $sync['plural'] ?? $singular );
				register_post_type(
					$post_type,
					array(
						'labels'       => array(
							'name'          => $plural,
							'singular_name' => $singular,
						),
						'public'       => true,
						'show_in_rest' => true,
						'has_archive'  => true,
						'rewrite'      => array( 'slug' => $post_type ),
						'supports'     => array( 'title', 'editor', 'excerpt', 'thumbnail', 'custom-fields' ),
						'show_ui'      => true,
					)
				);
			}
			self::taxonomy(
				(string) ( $sync['endpoint_taxonomy'] ?? '' ),
				(string) ( $sync['endpoint_taxonomy_label'] ?? '' ),
				$post_type
			);
			foreach ( (array) ( $sync['mappings'] ?? array() ) as $mapping ) {
				if ( ! is_array( $mapping ) || 'taxonomy' !== ( $mapping['target'] ?? '' ) ) {
					continue;
				}
				self::taxonomy( (string) ( $mapping['taxonomy'] ?? '' ), '', $post_type );
			}
		}
	}

	private static function taxonomy( string $slug, string $label, string $post_type ): void {
		$slug = sanitize_key( $slug );
		if ( '' === $slug || '' === $post_type ) {
			return;
		}
		if ( ! taxonomy_exists( $slug ) ) {
			$name = '' !== $label ? $label : $slug;
			register_taxonomy(
				$slug,
				$post_type,
				array(
					'label'        => $name,
					'public'       => true,
					'show_in_rest' => true,
					'rewrite'      => array( 'slug' => $slug ),
				)
			);
			return;
		}
		register_taxonomy_for_object_type( $slug, $post_type );
	}
}

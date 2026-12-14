<?php
/**
 * Removes plugin tables and options. Posts stay unless the site opted in.
 *
 * @package Bobuild
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

if ( '1' === get_option( 'bobuild_delete_posts' ) ) {
	$bobuild_rounds = 0;
	do {
		$bobuild_ids = get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private', 'trash' ),
				'posts_per_page' => 200,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- uninstall must find every synced post.
				'meta_key'       => '_bobuild_record_id',
			)
		);
		foreach ( $bobuild_ids as $post_id ) {
			wp_delete_post( (int) $post_id, true );
		}
		++$bobuild_rounds;
	} while ( array() !== $bobuild_ids && $bobuild_rounds < 500 );
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'bobuild_links' ) );
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'bobuild_runs' ) );

delete_option( 'bobuild_syncs' );
delete_option( 'bobuild_connections' );
delete_option( 'bobuild_watermarks' );
delete_option( 'bobuild_delete_posts' );
delete_option( 'bobuild_db_version' );

$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'bobuild_lock_' ) . '%' ) );
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

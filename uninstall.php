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
	$rounds = 0;
	do {
		$ids = get_posts(
			array(
				'post_type'        => 'any',
				'post_status'      => array( 'publish', 'future', 'draft', 'pending', 'private', 'trash' ),
				'posts_per_page'   => 200,
				'fields'           => 'ids',
				'meta_key'         => '_bobuild_record_id',
				'suppress_filters' => true,
			)
		);
		foreach ( $ids as $post_id ) {
			wp_delete_post( (int) $post_id, true );
		}
		++$rounds;
	} while ( array() !== $ids && $rounds < 500 );
}

$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bobuild_links" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bobuild_runs" );

delete_option( 'bobuild_syncs' );
delete_option( 'bobuild_connections' );
delete_option( 'bobuild_watermarks' );
delete_option( 'bobuild_delete_posts' );
delete_option( 'bobuild_db_version' );

$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'bobuild_lock_' ) . '%' ) );

<?php
/**
 * Editor box on a synced post.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild;

/**
 * Shows where a post came from, and lets an editor pause it.
 */
final class Metabox {

	public static function hooks(): void {
		add_action( 'add_meta_boxes', array( self::class, 'add' ) );
		add_action( 'save_post', array( self::class, 'save' ) );
		add_action( 'admin_post_bobuild_refresh_post', array( self::class, 'refresh' ) );
	}

	public static function add(): void {
		$screen = get_current_screen();
		$post   = get_post();
		if ( null === $screen || '' === $screen->post_type || ! $post instanceof \WP_Post ) {
			return;
		}
		if ( (int) get_post_meta( $post->ID, '_bobuild_record_id', true ) <= 0 ) {
			return;
		}
		add_meta_box( 'bobuild-sync', __( 'Bobuild', 'bobuild' ), array( self::class, 'render' ), $screen->post_type, 'side' );
	}

	/**
	 * @param \WP_Post $post Post.
	 */
	public static function render( $post ): void {
		$record = (int) get_post_meta( $post->ID, '_bobuild_record_id', true );
		if ( $record <= 0 ) {
			echo '<p>' . esc_html__( 'This post is not synced from Bobuild.', 'bobuild' ) . '</p>';
			return;
		}
		$sync_id = (string) get_post_meta( $post->ID, '_bobuild_sync_id', true );
		$sync    = Repository::sync( $sync_id );
		wp_nonce_field( 'bobuild_pause_' . $post->ID, 'bobuild_pause_nonce' );
		echo '<p><strong>' . esc_html__( 'Sync', 'bobuild' ) . '</strong><br>' . esc_html( (string) ( $sync['name'] ?? $sync_id ) ) . '</p>';
		echo '<p><strong>' . esc_html__( 'Endpoint key', 'bobuild' ) . '</strong><br>' . esc_html( (string) get_post_meta( $post->ID, '_bobuild_endpoint_key', true ) ) . '</p>';
		echo '<p><strong>' . esc_html__( 'Record id', 'bobuild' ) . '</strong><br>' . esc_html( (string) $record ) . '</p>';
		echo '<p><label><input type="checkbox" name="bobuild_paused" value="1" ' . checked( '1', (string) get_post_meta( $post->ID, '_bobuild_paused', true ), false ) . '> ' . esc_html__( 'Pause sync for this post', 'bobuild' ) . '</label></p>';
		if ( current_user_can( 'manage_options' ) ) {
			$url = wp_nonce_url(
				admin_url( 'admin-post.php?action=bobuild_refresh_post&post_id=' . $post->ID ),
				'bobuild_refresh_' . $post->ID
			);
			echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Update this post', 'bobuild' ) . '</a></p>';
		}
	}

	/**
	 * @param int $post_id Post id.
	 */
	public static function save( int $post_id ): void {
		if ( ! isset( $_POST['bobuild_pause_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bobuild_pause_nonce'] ) ), 'bobuild_pause_' . $post_id ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( (int) get_post_meta( $post_id, '_bobuild_record_id', true ) <= 0 ) {
			return;
		}
		if ( isset( $_POST['bobuild_paused'] ) ) {
			update_post_meta( $post_id, '_bobuild_paused', '1' );
			return;
		}
		delete_post_meta( $post_id, '_bobuild_paused' );
	}

	public static function refresh(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot update this post.', 'bobuild' ) );
		}
		$post_id = isset( $_GET['post_id'] ) ? (int) $_GET['post_id'] : 0;
		check_admin_referer( 'bobuild_refresh_' . $post_id );
		$ok   = Scheduler::refresh_post( $post_id );
		$link = get_edit_post_link( $post_id, 'raw' );
		if ( ! is_string( $link ) || '' === $link ) {
			$link = admin_url( 'edit.php' );
		}
		wp_safe_redirect( add_query_arg( 'bobuild_refreshed', $ok ? '1' : '0', $link ) );
		exit;
	}
}

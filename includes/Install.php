<?php
/**
 * Database tables and stored options.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild;

/**
 * Creates the link and run tables.
 */
final class Install {

	public const DB_VERSION = '2';

	public static function activate(): void {
		self::tables();
		add_option( Repository::SYNCS, array(), '', true );
		add_option( Repository::CONNECTIONS, array(), '', false );
		add_option( Repository::WATERMARKS, array(), '', false );
		add_option( 'bobuild_delete_posts', '0', '', false );
		flush_rewrite_rules();
	}

	public static function tables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$links   = $wpdb->prefix . 'bobuild_links';
		$runs    = $wpdb->prefix . 'bobuild_runs';

		dbDelta(
			"CREATE TABLE {$links} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				sync_id varchar(32) NOT NULL,
				endpoint_id varchar(32) NOT NULL,
				endpoint_key varchar(100) NOT NULL DEFAULT '',
				record_id bigint(20) unsigned NOT NULL,
				post_id bigint(20) unsigned NOT NULL,
				content_hash char(64) NOT NULL DEFAULT '',
				pending tinyint(1) NOT NULL DEFAULT 0,
				last_run_id bigint(20) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY sync_endpoint_record (sync_id, endpoint_id, record_id),
				KEY sync_key_record (sync_id, endpoint_key, record_id),
				KEY post_id (post_id),
				KEY sync_endpoint_run (sync_id, endpoint_id, last_run_id)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$runs} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				sync_id varchar(32) NOT NULL,
				mode varchar(16) NOT NULL,
				status varchar(16) NOT NULL,
				phase varchar(16) NOT NULL DEFAULT 'fetch',
				endpoint_index int(11) NOT NULL DEFAULT 0,
				cursor_url text NULL,
				modified_after varchar(32) NOT NULL DEFAULT '',
				stats longtext NULL,
				watermarks longtext NULL,
				started_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				finished_at datetime NULL,
				PRIMARY KEY  (id),
				KEY sync_status (sync_id, status)
			) {$charset};"
		);

		if ( self::table_exists( $links ) && self::table_exists( $runs ) ) {
			update_option( 'bobuild_db_version', self::DB_VERSION, false );
		}
	}

	private static function table_exists( string $table ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the schema version is recorded only after both plugin tables exist.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		return $found === $table;
	}
}

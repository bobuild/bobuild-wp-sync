<?php
/**
 * Connections, syncs, and watermarks stored in options.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild;

/**
 * Plugin configuration. Syncs autoload because post types are registered on every request.
 * Connections and watermarks do not.
 */
final class Repository {

	public const SYNCS       = 'bobuild_syncs';
	public const CONNECTIONS = 'bobuild_connections';
	public const WATERMARKS  = 'bobuild_watermarks';

	/**
	 * @return array<string,array<string,mixed>>
	 */
	public static function syncs(): array {
		$syncs = get_option( self::SYNCS, array() );
		return is_array( $syncs ) ? $syncs : array();
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function sync( string $id ): ?array {
		$sync = self::syncs()[ $id ] ?? null;
		return is_array( $sync ) ? $sync : null;
	}

	/**
	 * @param array<string,mixed> $sync Sync.
	 */
	public static function save_sync( array $sync ): void {
		$syncs                 = self::syncs();
		$syncs[ $sync['id'] ]  = $sync;
		update_option( self::SYNCS, $syncs, true );
	}

	public static function delete_sync( string $id ): void {
		$syncs = self::syncs();
		unset( $syncs[ $id ] );
		update_option( self::SYNCS, $syncs, true );
	}

	/**
	 * @return array<string,array<string,mixed>>
	 */
	public static function connections(): array {
		$connections = get_option( self::CONNECTIONS, array() );
		return is_array( $connections ) ? $connections : array();
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function connection( string $id ): ?array {
		$connection = self::connections()[ $id ] ?? null;
		return is_array( $connection ) ? $connection : null;
	}

	/**
	 * @param array<string,mixed> $connection Connection.
	 */
	public static function save_connection( array $connection ): void {
		$connections                        = self::connections();
		$connections[ $connection['id'] ]   = $connection;
		update_option( self::CONNECTIONS, $connections, false );
	}

	public static function delete_connection( string $id ): void {
		$connections = self::connections();
		unset( $connections[ $id ] );
		update_option( self::CONNECTIONS, $connections, false );
	}

	public static function watermark( string $sync_id, string $endpoint_id ): string {
		$all = get_option( self::WATERMARKS, array() );
		if ( ! is_array( $all ) ) {
			return '';
		}
		$value = $all[ $sync_id ][ $endpoint_id ] ?? '';
		return is_string( $value ) ? $value : '';
	}

	public static function set_watermark( string $sync_id, string $endpoint_id, string $value ): void {
		$all = get_option( self::WATERMARKS, array() );
		if ( ! is_array( $all ) ) {
			$all = array();
		}
		if ( ! isset( $all[ $sync_id ] ) || ! is_array( $all[ $sync_id ] ) ) {
			$all[ $sync_id ] = array();
		}
		$all[ $sync_id ][ $endpoint_id ] = $value;
		update_option( self::WATERMARKS, $all, false );
	}
}

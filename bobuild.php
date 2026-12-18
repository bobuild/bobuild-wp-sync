<?php
/**
 * Plugin Name: Bobuild
 * Description: Publish records from a Bobuild app as WordPress posts and keep them up to date.
 * Version: 0.1.1
 * Requires at least: 6.9
 * Requires PHP: 8.1
 * Author: Bobuild
 * Author URI: https://bobuild.com/
 * License: MIT
 * License URI: https://opensource.org/licenses/MIT
 * Text Domain: bobuild
 *
 * @package Bobuild
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BOBUILD_FILE', __FILE__ );
define( 'BOBUILD_VERSION', '0.1.1' );

// Bundled Action Scheduler. Its loader registers 4.2.0 and initializes only the newest copy on the site, so another plugin can bundle it too.
$bobuild_scheduler = __DIR__ . '/libraries/action-scheduler/action-scheduler.php';
if ( is_readable( $bobuild_scheduler ) ) {
	require_once $bobuild_scheduler;
}

spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'Bobuild\\';
		if ( ! str_starts_with( $class, $prefix ) ) {
			return;
		}
		$relative = str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) );
		$file     = __DIR__ . '/includes/' . $relative . '.php';
		if ( ! is_readable( $file ) ) {
			$file = __DIR__ . '/libraries/bobuild-client/' . $relative . '.php';
		}
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

register_activation_hook( __FILE__, array( \Bobuild\Install::class, 'activate' ) );

add_action(
	'plugins_loaded',
	static function (): void {
		if ( \Bobuild\Install::DB_VERSION !== (string) get_option( 'bobuild_db_version' ) ) {
			\Bobuild\Install::tables();
		}
		\Bobuild\PostTypes::hooks();
		\Bobuild\Scheduler::hooks();
		\Bobuild\Rest::hooks();
		\Bobuild\Cli::register();
		\Bobuild\Metabox::hooks();
		if ( is_admin() ) {
			\Bobuild\Admin::hooks();
		}
	}
);

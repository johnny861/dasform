<?php
/**
 * Plugin Name:       DasForm
 * Description:       Free, open-source form and email template builder made of native blocks.
 * Version:           0.1.0
 * Requires at least: 6.7
 * Requires PHP:      8.2
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dasform
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm;

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( string $class_name ): void {
		if ( ! str_starts_with( $class_name, __NAMESPACE__ . '\\' ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( __NAMESPACE__ ) + 1 );
		$file     = __DIR__ . '/src/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

// Bundled in releases. DasForm uses WP-Cron without it.
if ( is_readable( __DIR__ . '/vendor/woocommerce/action-scheduler/action-scheduler.php' ) ) {
	require_once __DIR__ . '/vendor/woocommerce/action-scheduler/action-scheduler.php';
}

// Companion plugins can load before this file, so wait until every plugin is loaded.
add_action( 'plugins_loaded', array( Plugin::class, 'boot' ) );

register_activation_hook( __FILE__, array( Database\Schema::class, 'migrate' ) );
register_deactivation_hook( __FILE__, array( Plugin::class, 'deactivate' ) );

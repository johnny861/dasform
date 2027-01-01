<?php
/**
 * Plugin Name:       DasForm for Mailchimp
 * Description:       Sends DasForm submissions to Mailchimp.
 * Version:           0.1.0
 * Requires at least: 6.7
 * Requires PHP:      8.2
 * Requires Plugins:  dasform
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dasform-mailchimp
 *
 * @package DasFormMailchimp
 */

declare( strict_types=1 );

namespace DasFormMailchimp;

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

add_action( 'dasform_loaded', array( Plugin::class, 'boot' ) );

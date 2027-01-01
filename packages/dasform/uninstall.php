<?php
/**
 * Removes DasForm data on uninstall, if the site owner asked for that.
 *
 * @package DasForm
 */

declare( strict_types=1 );

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/src/Capabilities.php';
require_once __DIR__ . '/src/Database/Schema.php';

/**
 * Deletes the current site's DasForm data.
 */
function dasform_uninstall_site(): void {
	if ( ! get_option( 'dasform_delete_data_on_uninstall' ) ) {
		return;
	}

	$dasform_posts = get_posts(
		array(
			'post_type'   => array( 'dasform_form', 'dasform_email' ),
			'post_status' => array_keys( get_post_stati() ),
			'numberposts' => -1,
			'fields'      => 'ids',
		)
	);

	foreach ( $dasform_posts as $dasform_post ) {
		wp_delete_post( $dasform_post, true );
	}

	DasForm\Database\Schema::drop();
	DasForm\Capabilities::revoke();
	delete_option( 'dasform_delete_data_on_uninstall' );
}

if ( is_multisite() ) {
	$dasform_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $dasform_sites as $dasform_site ) {
		switch_to_blog( $dasform_site );
		dasform_uninstall_site();
		restore_current_blog();
	}
} else {
	dasform_uninstall_site();
}

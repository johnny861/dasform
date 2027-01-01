<?php
/**
 * Capabilities.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm;

/**
 * Names the DasForm capabilities and grants them to administrators.
 */
final class Capabilities {

	public const MANAGE_FORMS       = 'dasform_manage_forms';
	public const VIEW_SUBMISSIONS   = 'dasform_view_submissions';
	public const MANAGE_SUBMISSIONS = 'dasform_manage_submissions';
	public const MANAGE_SETTINGS    = 'dasform_manage_settings';

	public const ALL = array(
		self::MANAGE_FORMS,
		self::VIEW_SUBMISSIONS,
		self::MANAGE_SUBMISSIONS,
		self::MANAGE_SETTINGS,
	);

	/**
	 * Grants every capability to administrators.
	 */
	public static function grant(): void {
		$role = get_role( 'administrator' );

		foreach ( self::ALL as $capability ) {
			$role?->add_cap( $capability );
		}
	}

	/**
	 * Removes every capability from every role.
	 */
	public static function revoke(): void {
		foreach ( wp_roles()->role_objects as $role ) {
			foreach ( self::ALL as $capability ) {
				$role->remove_cap( $capability );
			}
		}
	}
}

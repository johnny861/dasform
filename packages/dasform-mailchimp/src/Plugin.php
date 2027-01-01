<?php
/**
 * Plugin entry point.
 *
 * @package DasFormMailchimp
 */

declare( strict_types=1 );

namespace DasFormMailchimp;

/**
 * Boots the Mailchimp add-on.
 */
final class Plugin {

	public const VERSION = '0.1.0';

	/**
	 * Starts the add-on. Hooked to `dasform_loaded`, so it never runs without DasForm.
	 */
	public static function boot(): void {
		// The provider is registered here once the add-on SDK exists (Tasks.md, Phase 5).
	}
}

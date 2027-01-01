<?php
/**
 * WP-CLI commands.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Cli;

use DasForm\Submissions\Retention;
use WP_CLI;

/**
 * Manages DasForm.
 */
final class Commands {

	/**
	 * Creates the commands.
	 *
	 * @param Retention $retention Retention service.
	 */
	public function __construct( private readonly Retention $retention ) {}

	/**
	 * Deletes submissions, spam and email logs past their retention period.
	 *
	 * ## EXAMPLES
	 *
	 *     wp dasform purge
	 */
	public function purge(): void {
		WP_CLI::success( sprintf( 'Deleted %d submissions.', $this->retention->purge() ) );
	}
}

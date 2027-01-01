<?php
/**
 * Email log screen.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Admin;

use DasForm\Capabilities;
use DasForm\Email\EmailLog;
use DasForm\PostTypes;
use DasForm\Submissions\Submission;

/**
 * Shows delivery attempts on their own screen and below each submission.
 */
final class EmailLogPage {

	private const SLUG = 'dasform-email-log';

	/**
	 * Creates the page.
	 *
	 * @param EmailLog $log Delivery log.
	 */
	public function __construct( private readonly EmailLog $log ) {}

	/**
	 * Returns a link to this screen.
	 *
	 * @param string $status Status, or '' for all.
	 */
	public static function url( string $status = '' ): string {
		return add_query_arg(
			array_filter(
				array(
					'post_type' => PostTypes::FORM,
					'page'      => self::SLUG,
					'status'    => $status,
				)
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Adds the menu item. Hooked to `admin_menu`.
	 */
	public function register(): void {
		add_submenu_page(
			'edit.php?post_type=' . PostTypes::FORM,
			__( 'Email log', 'dasform' ),
			__( 'Email log', 'dasform' ),
			Capabilities::VIEW_SUBMISSIONS,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Prints the screen.
	 */
	public function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter.
		$status = sanitize_key( $_GET['status'] ?? '' );
		$table  = new EmailLogTable( $this->log, 0, in_array( $status, array( EmailLog::SENT, EmailLog::FAILED ), true ) ? $status : '' );
		$table->prepare_items();

		echo '<div class="wrap"><h1>' . esc_html__( 'Email log', 'dasform' ) . '</h1>';
		echo '<p>' . esc_html__( 'Sent means your mail server accepted the email. It does not confirm delivery. Failed emails are tried up to three times.', 'dasform' ) . '</p>';
		$table->views();
		$table->display();
		echo '</div>';
	}

	/**
	 * Prints the emails of one submission. Hooked to `dasform_submission_detail`.
	 *
	 * @param Submission $submission Submission.
	 */
	public function render_for_submission( Submission $submission ): void {
		$table = new EmailLogTable( $this->log, $submission->id );
		$table->prepare_items();

		echo '<h2>' . esc_html__( 'Emails', 'dasform' ) . '</h2>';
		$table->display();
	}
}

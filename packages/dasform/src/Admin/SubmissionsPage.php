<?php
/**
 * Submissions screen.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Admin;

use DasForm\Capabilities;
use DasForm\Forms\FormRepository;
use DasForm\PostTypes;
use DasForm\Submissions\Submission;
use DasForm\Submissions\SubmissionRepository;

/**
 * Lists submissions, shows one, and handles bulk actions.
 */
final class SubmissionsPage {

	public const SLUG = 'dasform-submissions';

	/**
	 * Creates the page.
	 *
	 * @param FormRepository       $forms       Forms.
	 * @param SubmissionRepository $submissions Submissions.
	 */
	public function __construct(
		private readonly FormRepository $forms,
		private readonly SubmissionRepository $submissions,
	) {}

	/**
	 * Returns a link to this screen.
	 *
	 * @param array<string, int|string> $args Query arguments. Empty ones are left out.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg(
			array_filter( $args ) + array(
				'post_type' => PostTypes::FORM,
				'page'      => self::SLUG,
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Adds the menu item. Hooked to `admin_menu`.
	 */
	public function register(): void {
		$hook = add_submenu_page(
			'edit.php?post_type=' . PostTypes::FORM,
			__( 'Submissions', 'dasform' ),
			__( 'Submissions', 'dasform' ),
			Capabilities::VIEW_SUBMISSIONS,
			self::SLUG,
			array( $this, 'render' )
		);

		if ( false !== $hook ) {
			add_action( 'load-' . $hook, array( $this, 'handle_bulk_action' ) );
		}
	}

	/**
	 * Runs a bulk action, then redirects so that paging links keep the filters but not the action.
	 */
	public function handle_bulk_action(): void {
		if ( ! isset( $_GET['_wpnonce'] ) ) {
			return;
		}

		check_admin_referer( 'bulk-submissions' );

		$ids    = array_map( 'absint', (array) ( $_GET['submission'] ?? array() ) );
		$action = sanitize_key( $_GET['action'] ?? '' );
		$action = in_array( $action, array( '', '-1' ), true ) ? sanitize_key( $_GET['action2'] ?? '' ) : $action;

		if ( array() !== $ids && ! isset( $_GET['filter_action'] ) && ! in_array( $action, array( '', '-1' ), true ) ) {
			if ( ! current_user_can( Capabilities::MANAGE_SUBMISSIONS ) ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to change submissions.', 'dasform' ), '', array( 'response' => 403 ) );
			}

			if ( 'delete' === $action ) {
				$this->submissions->delete( $ids );
			} else {
				$this->submissions->set_status( $ids, $action );
			}
		}

		wp_safe_redirect(
			self::url(
				array(
					'status'  => sanitize_key( $_GET['status'] ?? '' ),
					'form_id' => absint( $_GET['form_id'] ?? 0 ),
					's'       => rawurlencode( sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ) ),
				)
			)
		);
		exit;
	}

	/**
	 * Prints the screen.
	 */
	public function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification -- Read-only filters; the capability is checked by the menu.
		$submission_id = absint( $_GET['submission_id'] ?? 0 );
		$form_id       = absint( $_GET['form_id'] ?? 0 );
		$status        = sanitize_key( $_GET['status'] ?? '' );
		$search        = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
		// phpcs:enable

		$titles = array();
		foreach ( $this->forms->all() as $post ) {
			/* translators: %d: form ID. */
			$titles[ $post->ID ] = '' !== $post->post_title ? $post->post_title : sprintf( __( 'Form %d', 'dasform' ), $post->ID );
		}

		echo '<div class="wrap">';

		if ( $submission_id > 0 ) {
			$this->render_detail( $submission_id, $titles );
		} else {
			$this->render_list( $titles, $form_id, in_array( $status, Submission::STATUSES, true ) ? $status : '', $search );
		}

		echo '</div>';
	}

	/**
	 * Prints the list.
	 *
	 * @param array<int, string> $titles  Form titles keyed by ID.
	 * @param int                $form_id Selected form, or 0.
	 * @param string             $status  Selected status, or ''.
	 * @param string             $search  Search text.
	 */
	private function render_list( array $titles, int $form_id, string $status, string $search ): void {
		$table = new SubmissionsTable( $this->submissions, $titles, $form_id, $status, $search );
		$table->prepare_items();

		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Submissions', 'dasform' ) . '</h1><hr class="wp-header-end">';
		$table->views();

		echo '<form method="get" action="' . esc_url( admin_url( 'edit.php' ) ) . '">';
		echo '<input type="hidden" name="post_type" value="' . esc_attr( PostTypes::FORM ) . '">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '">';
		echo '<input type="hidden" name="status" value="' . esc_attr( $status ) . '">';
		$table->search_box( __( 'Search submissions', 'dasform' ), 'dasform-submission' );
		$table->display();
		echo '</form>';

		if ( $form_id > 0 && current_user_can( Capabilities::MANAGE_SUBMISSIONS ) ) {
			$this->render_export( $form_id );
		}
	}

	/**
	 * Prints the export form.
	 *
	 * @param int $form_id Form ID.
	 */
	private function render_export( int $form_id ): void {
		echo '<h2>' . esc_html__( 'Export', 'dasform' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( CsvExporter::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( CsvExporter::ACTION ) . '">';
		echo '<input type="hidden" name="form_id" value="' . esc_attr( (string) $form_id ) . '">';
		echo '<p><label><input type="checkbox" name="include_personal" value="1"> ' . esc_html__( 'Include fields marked as personal data', 'dasform' ) . '</label></p>';
		submit_button( __( 'Export CSV', 'dasform' ), 'secondary', 'dasform_export', false );
		echo '</form>';
	}

	/**
	 * Prints one submission and marks it as read.
	 *
	 * @param int                $id     Submission ID.
	 * @param array<int, string> $titles Form titles keyed by ID.
	 */
	private function render_detail( int $id, array $titles ): void {
		$submission = $this->submissions->find( $id );

		echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( '← All submissions', 'dasform' ) . '</a></p>';

		if ( null === $submission ) {
			echo '<h1>' . esc_html__( 'Submission not found', 'dasform' ) . '</h1>';
			return;
		}

		if ( Submission::UNREAD === $submission->status && current_user_can( Capabilities::MANAGE_SUBMISSIONS ) ) {
			$this->submissions->set_status( array( $id ), Submission::READ );
		}

		/* translators: %d: submission ID. */
		echo '<h1>' . esc_html( sprintf( __( 'Submission %d', 'dasform' ), $id ) ) . '</h1>';
		echo '<p>' . esc_html( ( $titles[ $submission->form_id ] ?? __( '(deleted form)', 'dasform' ) ) . ' · ' . $submission->local_date() ) . '</p>';

		if ( '' !== $submission->source_url ) {
			echo '<p><a href="' . esc_url( $submission->source_url ) . '">' . esc_html( $submission->source_url ) . '</a></p>';
		}

		echo '<table class="widefat striped"><tbody>';

		foreach ( $submission->values as $value ) {
			echo '<tr><th scope="row" style="width:25%">' . esc_html( $value->label );

			if ( $value->personal ) {
				echo '<br><small>' . esc_html__( 'Personal data', 'dasform' ) . '</small>';
			}

			echo '</th><td>' . nl2br( esc_html( $value->text() ) ) . '</td></tr>';
		}

		echo '</tbody></table>';

		/**
		 * Fires below the values of a submission in the admin.
		 *
		 * @since 0.1.0
		 *
		 * @param Submission $submission Submission.
		 */
		do_action( 'dasform_submission_detail', $submission );
	}
}

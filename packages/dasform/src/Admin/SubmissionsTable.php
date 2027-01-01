<?php
/**
 * Submissions list table.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Admin;

use DasForm\Capabilities;
use DasForm\Submissions\Submission;
use DasForm\Submissions\SubmissionQuery;
use DasForm\Submissions\SubmissionRepository;
use WP_List_Table;

/**
 * Lists submissions in the admin.
 */
final class SubmissionsTable extends WP_List_Table {

	private const PER_PAGE = 20;

	/**
	 * Creates the table.
	 *
	 * @param SubmissionRepository $submissions Submissions.
	 * @param array<int, string>   $form_titles Form titles keyed by ID.
	 * @param int                  $form_id     Selected form, or 0.
	 * @param string               $status      Selected status, or ''.
	 * @param string               $search      Search text.
	 */
	public function __construct(
		private readonly SubmissionRepository $submissions,
		private readonly array $form_titles,
		private readonly int $form_id,
		private readonly string $status,
		private readonly string $search,
	) {
		parent::__construct(
			array(
				'singular' => 'submission',
				'plural'   => 'submissions',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Returns the columns.
	 *
	 * @return array<string, string>
	 */
	public function get_columns(): array {
		return array(
			'cb'      => '<input type="checkbox" />',
			'summary' => __( 'Submission', 'dasform' ),
			'form'    => __( 'Form', 'dasform' ),
			'date'    => __( 'Date', 'dasform' ),
		);
	}

	/**
	 * Returns the bulk actions.
	 *
	 * @return array<string, string>
	 */
	protected function get_bulk_actions(): array {
		if ( ! current_user_can( Capabilities::MANAGE_SUBMISSIONS ) ) {
			return array();
		}

		$actions = array(
			'read'   => __( 'Mark as read', 'dasform' ),
			'unread' => __( 'Mark as unread', 'dasform' ),
			'spam'   => __( 'Mark as spam', 'dasform' ),
			'trash'  => __( 'Move to Trash', 'dasform' ),
			'delete' => __( 'Delete permanently', 'dasform' ),
		);

		if ( Submission::TRASH !== $this->status ) {
			unset( $actions['delete'] );
		} else {
			unset( $actions['trash'] );
		}

		return $actions;
	}

	/**
	 * Returns the status links.
	 *
	 * @return array<string, string>
	 */
	protected function get_views(): array {
		$labels = array(
			''                 => __( 'All', 'dasform' ),
			Submission::UNREAD => __( 'Unread', 'dasform' ),
			Submission::SPAM   => __( 'Spam', 'dasform' ),
			Submission::TRASH  => __( 'Trash', 'dasform' ),
		);
		$views  = array();

		foreach ( $labels as $status => $label ) {
			$views[ '' === $status ? 'all' : $status ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
				esc_url(
					SubmissionsPage::url(
						array(
							'status'  => $status,
							'form_id' => $this->form_id,
						)
					)
				),
				$status === $this->status ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( $this->submissions->count( new SubmissionQuery( form_id: $this->form_id, status: $status ) ) ) )
			);
		}

		return $views;
	}

	/**
	 * Loads the current page of rows.
	 */
	public function prepare_items(): void {
		$query = new SubmissionQuery(
			form_id: $this->form_id,
			status: $this->status,
			search: $this->search,
			page: $this->get_pagenum(),
			per_page: self::PER_PAGE,
		);

		$this->_column_headers = array( $this->get_columns(), array(), array(), 'summary' );
		$this->items           = $this->submissions->query( $query );
		$this->set_pagination_args(
			array(
				'total_items' => $this->submissions->count( $query ),
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	/**
	 * Prints the form filter.
	 *
	 * @param string $which Position: top or bottom.
	 */
	protected function extra_tablenav( $which ): void {
		if ( 'top' !== $which ) {
			return;
		}

		echo '<div class="alignleft actions"><label class="screen-reader-text" for="dasform-form-filter">' . esc_html__( 'Filter by form', 'dasform' ) . '</label>';
		echo '<select name="form_id" id="dasform-form-filter"><option value="0">' . esc_html__( 'All forms', 'dasform' ) . '</option>';

		foreach ( $this->form_titles as $id => $title ) {
			printf( '<option value="%d"%s>%s</option>', (int) $id, selected( $this->form_id, $id, false ), esc_html( $title ) );
		}

		echo '</select>';
		submit_button( __( 'Filter', 'dasform' ), '', 'filter_action', false );
		echo '</div>';
	}

	/**
	 * Returns the checkbox cell.
	 *
	 * @param Submission $item Submission.
	 */
	protected function column_cb( $item ): string {
		return sprintf(
			'<label class="screen-reader-text" for="dasform-submission-%1$d">%2$s</label><input type="checkbox" name="submission[]" id="dasform-submission-%1$d" value="%1$d" />',
			$item->id,
			/* translators: %d: submission ID. */
			esc_html( sprintf( __( 'Select submission %d', 'dasform' ), $item->id ) )
		);
	}

	/**
	 * Returns the summary cell: the first few values.
	 *
	 * @param Submission $item Submission.
	 */
	protected function column_summary( Submission $item ): string {
		$parts = array();

		foreach ( $item->values as $value ) {
			if ( 'hidden' !== $value->type && '' !== $value->text() ) {
				$parts[] = $value->text();
			}
		}

		$text = wp_html_excerpt( implode( ' · ', array_slice( $parts, 0, 3 ) ), 120, '…' );
		$link = sprintf(
			'<a class="row-title" href="%s">%s</a>',
			esc_url( SubmissionsPage::url( array( 'submission_id' => $item->id ) ) ),
			/* translators: %d: submission ID. */
			esc_html( '' !== $text ? $text : sprintf( __( 'Submission %d', 'dasform' ), $item->id ) )
		);

		return Submission::UNREAD === $item->status
			? '<strong>' . $link . '</strong> <span class="post-state">' . esc_html__( 'Unread', 'dasform' ) . '</span>'
			: $link;
	}

	/**
	 * Returns the form cell.
	 *
	 * @param Submission $item Submission.
	 */
	protected function column_form( Submission $item ): string {
		return esc_html( $this->form_titles[ $item->form_id ] ?? __( '(deleted form)', 'dasform' ) );
	}

	/**
	 * Returns the date cell.
	 *
	 * @param Submission $item Submission.
	 */
	protected function column_date( Submission $item ): string {
		return esc_html( $item->local_date() );
	}

	/**
	 * Prints the empty state.
	 */
	public function no_items(): void {
		esc_html_e( 'No submissions found.', 'dasform' );
	}
}

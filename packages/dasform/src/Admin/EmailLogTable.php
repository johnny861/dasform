<?php
/**
 * Email log table.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Admin;

use DasForm\Email\EmailLog;
use WP_List_Table;

/**
 * Lists delivery attempts.
 */
final class EmailLogTable extends WP_List_Table {

	private const PER_PAGE = 50;

	/**
	 * Creates the table.
	 *
	 * @param EmailLog $log           Delivery log.
	 * @param int      $submission_id Submission ID, or 0 for all.
	 * @param string   $status        Status, or '' for all.
	 */
	public function __construct(
		private readonly EmailLog $log,
		private readonly int $submission_id = 0,
		private readonly string $status = '',
	) {
		parent::__construct(
			array(
				'singular' => 'email',
				'plural'   => 'emails',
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
			'notification' => __( 'Email', 'dasform' ),
			'recipient'    => __( 'Recipient', 'dasform' ),
			'status'       => __( 'Result', 'dasform' ),
			'created_at'   => __( 'Date', 'dasform' ),
		) + ( 0 === $this->submission_id ? array( 'submission_id' => __( 'Submission', 'dasform' ) ) : array() );
	}

	/**
	 * Returns the status links.
	 *
	 * @return array<string, string>
	 */
	protected function get_views(): array {
		$views = array();

		foreach (
			array(
				''               => __( 'All', 'dasform' ),
				EmailLog::SENT   => __( 'Sent', 'dasform' ),
				EmailLog::FAILED => __( 'Failed', 'dasform' ),
			) as $status => $label
		) {
			$views[ '' === $status ? 'all' : $status ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
				esc_url( EmailLogPage::url( $status ) ),
				$status === $this->status ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( $this->log->count( $status ) ) )
			);
		}

		return $views;
	}

	/**
	 * Loads the current page of rows.
	 */
	public function prepare_items(): void {
		$this->_column_headers = array( $this->get_columns(), array(), array(), 'notification' );
		$this->items           = $this->log->query( $this->submission_id, $this->status, self::PER_PAGE, $this->get_pagenum() );

		if ( 0 === $this->submission_id ) {
			$this->set_pagination_args(
				array(
					'total_items' => $this->log->count( $this->status ),
					'per_page'    => self::PER_PAGE,
				)
			);
		}
	}

	/**
	 * Returns a cell.
	 *
	 * @param array<string, string> $item        Row.
	 * @param string                $column_name Column.
	 */
	protected function column_default( $item, $column_name ): string {
		return match ( $column_name ) {
			'status'        => EmailLog::SENT === $item['status']
				? esc_html__( 'Sent', 'dasform' )
				/* translators: %d: attempt number. */
				: '<strong>' . esc_html( sprintf( __( 'Failed (attempt %d)', 'dasform' ), (int) $item['attempt'] ) ) . '</strong><br>' . esc_html( $item['error'] ),
			'created_at'    => esc_html( get_date_from_gmt( $item['created_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ),
			'submission_id' => (int) $item['submission_id'] > 0
				? '<a href="' . esc_url( SubmissionsPage::url( array( 'submission_id' => (int) $item['submission_id'] ) ) ) . '">' . (int) $item['submission_id'] . '</a>'
				: esc_html__( 'Not stored', 'dasform' ),
			default         => esc_html( $item[ $column_name ] ?? '' ),
		};
	}

	/**
	 * Prints the empty state.
	 */
	public function no_items(): void {
		esc_html_e( 'No emails yet.', 'dasform' );
	}
}

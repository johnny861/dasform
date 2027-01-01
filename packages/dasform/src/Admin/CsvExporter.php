<?php
/**
 * CSV export.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Admin;

use DasForm\Capabilities;
use DasForm\Forms\FormRepository;
use DasForm\Submissions\SubmissionQuery;
use DasForm\Submissions\SubmissionRepository;

/**
 * Streams a form's submissions as CSV.
 */
final class CsvExporter {

	public const ACTION = 'dasform_export';

	private const BATCH = 500;

	/**
	 * Creates the exporter.
	 *
	 * @param FormRepository       $forms       Forms.
	 * @param SubmissionRepository $submissions Submissions.
	 */
	public function __construct(
		private readonly FormRepository $forms,
		private readonly SubmissionRepository $submissions,
	) {}

	/**
	 * Sends the file. Hooked to `admin_post_dasform_export`.
	 */
	public function send(): never {
		check_admin_referer( self::ACTION );

		$form_id = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0;

		if ( ! current_user_can( Capabilities::MANAGE_SUBMISSIONS ) || null === $this->forms->find( $form_id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to export these submissions.', 'dasform' ), '', array( 'response' => 403 ) );
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="dasform-' . $form_id . '-' . gmdate( 'Y-m-d' ) . '.csv"' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Output stream, not a file.
		$stream = fopen( 'php://output', 'w' );

		if ( false !== $stream ) {
			$this->write( $stream, $form_id, ! empty( $_POST['include_personal'] ) );
		}

		exit;
	}

	/**
	 * Writes the rows.
	 *
	 * @param resource $stream           Open stream.
	 * @param int      $form_id          Form ID.
	 * @param bool     $include_personal Whether to include fields marked as personal data.
	 */
	public function write( $stream, int $form_id, bool $include_personal ): void {
		$columns = $this->columns( $form_id, $include_personal );

		$this->row( $stream, array( __( 'ID', 'dasform' ), __( 'Submitted (UTC)', 'dasform' ), __( 'Page', 'dasform' ), ...array_values( $columns ) ) );

		$after = 0;

		do {
			$batch = $this->submissions->query( new SubmissionQuery( form_id: $form_id, per_page: self::BATCH, ascending: true, after_id: $after ) );

			foreach ( $batch as $submission ) {
				$row = array( (string) $submission->id, $submission->created_at, $submission->source_url );

				foreach ( array_keys( $columns ) as $name ) {
					$value = $submission->values[ $name ] ?? null;
					$row[] = null === $value || ( $value->personal && ! $include_personal ) ? '' : $value->text();
				}

				$this->row( $stream, $row );
				$after = $submission->id;
			}

			$count = count( $batch );
		} while ( self::BATCH === $count );
	}

	/**
	 * Returns column labels keyed by field name: current fields first, then removed ones that still have data.
	 *
	 * @param int  $form_id          Form ID.
	 * @param bool $include_personal Whether to include fields marked as personal data.
	 * @return array<string, string>
	 */
	private function columns( int $form_id, bool $include_personal ): array {
		$columns = array();
		$hidden  = array();

		foreach ( $this->forms->find( $form_id )->fields ?? array() as $field ) {
			if ( $field->personal && ! $include_personal ) {
				$hidden[ $field->name ] = true;
			} else {
				$columns[ $field->name ] = $field->label;
			}
		}

		foreach ( $this->submissions->stored_fields( $form_id, $include_personal ) as $name => $label ) {
			if ( ! isset( $hidden[ $name ] ) ) {
				$columns[ $name ] ??= $label;
			}
		}

		return $columns;
	}

	/**
	 * Writes one row, stopping spreadsheets from running values as formulas.
	 *
	 * @param resource     $stream Open stream.
	 * @param list<string> $cells  Cells.
	 */
	private function row( $stream, array $cells ): void {
		$safe = array_map(
			static fn ( string $cell ): string => 1 === preg_match( '/^[=+\-@\t\r]/', $cell ) && ! is_numeric( $cell ) ? "'" . $cell : $cell,
			$cells
		);

		fputcsv( $stream, $safe, ',', '"', '' );
	}
}

<?php
/**
 * WordPress privacy tools.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Privacy;

use DasForm\Submissions\Submission;
use DasForm\Submissions\SubmissionRepository;

/**
 * Adds submissions to the personal data exporter and eraser. A person is found by any email field.
 */
final class PersonalData {

	private const PER_PAGE = 100;

	/**
	 * Creates the service.
	 *
	 * @param SubmissionRepository $submissions Submissions.
	 */
	public function __construct( private readonly SubmissionRepository $submissions ) {}

	/**
	 * Adds the hooks.
	 */
	public function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'add_eraser' ) );
	}

	/**
	 * Registers the exporter.
	 *
	 * @param array<string, mixed> $exporters Exporters.
	 * @return array<string, mixed>
	 */
	public function add_exporter( array $exporters ): array {
		$exporters['dasform'] = array(
			'exporter_friendly_name' => __( 'DasForm submissions', 'dasform' ),
			'callback'               => array( $this, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Registers the eraser.
	 *
	 * @param array<string, mixed> $erasers Erasers.
	 * @return array<string, mixed>
	 */
	public function add_eraser( array $erasers ): array {
		$erasers['dasform'] = array(
			'eraser_friendly_name' => __( 'DasForm submissions', 'dasform' ),
			'callback'             => array( $this, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Exports a person's submissions.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page number.
	 * @return array{data: list<array<string, mixed>>, done: bool}
	 */
	public function export( string $email, int $page = 1 ): array {
		$submissions = $this->submissions->find_by_email( $email, self::PER_PAGE, $page );
		$items       = array();

		foreach ( $submissions as $submission ) {
			$data = array(
				array(
					'name'  => __( 'Submitted', 'dasform' ),
					'value' => $submission->local_date(),
				),
			);

			foreach ( $submission->values as $value ) {
				$data[] = array(
					'name'  => $value->label,
					'value' => esc_html( $value->text() ),
				);
			}

			$items[] = array(
				'group_id'    => 'dasform',
				'group_label' => __( 'Form submissions', 'dasform' ),
				'item_id'     => 'dasform-' . $submission->id,
				'data'        => $data,
			);
		}

		return array(
			'data' => $items,
			'done' => count( $submissions ) < self::PER_PAGE,
		);
	}

	/**
	 * Deletes a person's submissions.
	 *
	 * @param string $email Email address.
	 * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
	 */
	public function erase( string $email ): array {
		// Always read the first page, because each pass deletes what it found.
		$submissions = $this->submissions->find_by_email( $email, self::PER_PAGE );

		$this->submissions->delete( array_map( static fn ( Submission $submission ): int => $submission->id, $submissions ) );

		return array(
			'items_removed'  => array() !== $submissions,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $submissions ) < self::PER_PAGE,
		);
	}
}

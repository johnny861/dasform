<?php
/**
 * Submission storage.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Submissions;

use DasForm\Database\Schema;
use DasForm\Fields\FieldTypes;

/**
 * Reads and writes submissions.
 */
final class SubmissionRepository {

	private const BATCH = 500;

	/**
	 * Saves a submission with its values.
	 *
	 * @param Submission $submission Submission.
	 * @return int Row ID, or 0 when saving failed.
	 */
	public function insert( Submission $submission ): int {
		global $wpdb;

		$saved = $wpdb->insert(
			Schema::table( Schema::SUBMISSIONS ),
			array(
				'form_id'    => $submission->form_id,
				'status'     => $submission->status,
				'source_url' => $submission->source_url,
				'created_at' => $submission->created_at,
			),
			array( '%d', '%s', '%s', '%s' )
		);

		if ( false === $saved ) {
			return 0;
		}

		$id = (int) $wpdb->insert_id;

		foreach ( $submission->values as $value ) {
			$saved = $wpdb->insert(
				Schema::table( Schema::SUBMISSION_META ),
				array(
					'submission_id' => $id,
					'field_name'    => $value->name,
					'field_label'   => mb_substr( $value->label, 0, 255 ),
					'field_type'    => $value->type,
					'is_personal'   => $value->personal ? 1 : 0,
					'field_value'   => is_array( $value->value ) ? (string) wp_json_encode( $value->value ) : $value->value,
				),
				array( '%d', '%s', '%s', '%s', '%d', '%s' )
			);

			if ( false === $saved ) {
				// A half-saved submission would look complete, so remove it and report the failure.
				$this->delete( array( $id ) );
				return 0;
			}
		}

		return $id;
	}

	/**
	 * Loads one submission.
	 *
	 * @param int $id Row ID.
	 */
	public function find( int $id ): ?Submission {
		return $this->load( array( $id ) )[0] ?? null;
	}

	/**
	 * Lists submissions.
	 *
	 * @param SubmissionQuery $query Filters and paging.
	 * @return list<Submission>
	 */
	public function query( SubmissionQuery $query ): array {
		global $wpdb;

		$per_page = max( 1, $query->per_page );
		$order    = $query->ascending ? 'ASC' : 'DESC';

		// phpcs:disable WordPress.DB.PreparedSQL -- where() returns prepared SQL and $order is one of two literals.
		$ids = $wpdb->get_col(
			$wpdb->prepare( 'SELECT s.id FROM %i s', Schema::table( Schema::SUBMISSIONS ) )
			. $this->where( $query )
			. $wpdb->prepare( " ORDER BY s.id $order LIMIT %d OFFSET %d", $per_page, ( max( 1, $query->page ) - 1 ) * $per_page )
		);
		// phpcs:enable

		return $this->load( array_map( 'intval', $ids ) );
	}

	/**
	 * Counts the submissions a query matches, ignoring paging.
	 *
	 * @param SubmissionQuery $query Filters.
	 */
	public function count( SubmissionQuery $query ): int {
		global $wpdb;

		// phpcs:disable WordPress.DB.PreparedSQL -- where() returns prepared SQL.
		return (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i s', Schema::table( Schema::SUBMISSIONS ) ) . $this->where( $query )
		);
		// phpcs:enable
	}

	/**
	 * Finds submissions holding an email address in an email field.
	 *
	 * @param string $email    Email address.
	 * @param int    $per_page Page size.
	 * @param int    $page     Page number, from 1.
	 * @return list<Submission>
	 */
	public function find_by_email( string $email, int $per_page, int $page = 1 ): array {
		global $wpdb;

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT submission_id FROM %i WHERE field_type = 'email' AND field_value = %s ORDER BY submission_id LIMIT %d OFFSET %d",
				Schema::table( Schema::SUBMISSION_META ),
				$email,
				$per_page,
				( $page - 1 ) * $per_page
			)
		);

		return $this->load( array_map( 'intval', $ids ) );
	}

	/**
	 * Returns the fields a form's submissions hold, including fields removed from the form.
	 *
	 * @param int  $form_id          Form ID.
	 * @param bool $include_personal Whether to include fields marked as personal data.
	 * @return array<string, string> Labels keyed by field name.
	 */
	public function stored_fields( int $form_id, bool $include_personal ): array {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT m.field_name, MAX(m.field_label) AS label FROM %i m INNER JOIN %i s ON s.id = m.submission_id
				WHERE s.form_id = %d AND m.is_personal <= %d GROUP BY m.field_name ORDER BY MIN(m.id)',
				Schema::table( Schema::SUBMISSION_META ),
				Schema::table( Schema::SUBMISSIONS ),
				$form_id,
				$include_personal ? 1 : 0
			),
			ARRAY_A
		);

		return array_column( (array) $rows, 'label', 'field_name' );
	}

	/**
	 * Changes the status of submissions.
	 *
	 * @param array<int> $ids   Row IDs.
	 * @param string     $status One of the status constants.
	 */
	public function set_status( array $ids, string $status ): void {
		global $wpdb;

		if ( array() === $ids || ! in_array( $status, Submission::STATUSES, true ) ) {
			return;
		}

		$wpdb->query(
			$wpdb->prepare( 'UPDATE %i SET status = %s WHERE id IN (', Schema::table( Schema::SUBMISSIONS ), $status )
			. $this->id_list( $ids ) . ')' // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Integers only.
		);
	}

	/**
	 * Deletes submissions with their values and email logs.
	 *
	 * @param array<int> $ids Row IDs.
	 */
	public function delete( array $ids ): void {
		global $wpdb;

		if ( array() === $ids ) {
			return;
		}

		$list = $this->id_list( $ids );

		// phpcs:disable WordPress.DB.PreparedSQL -- $list holds integers only.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE submission_id IN (', Schema::table( Schema::SUBMISSION_META ) ) . $list . ')' );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE submission_id IN (', Schema::table( Schema::EMAIL_LOGS ) ) . $list . ')' );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id IN (', Schema::table( Schema::SUBMISSIONS ) ) . $list . ')' );
		// phpcs:enable
	}

	/**
	 * Deletes everything that belongs to a form.
	 *
	 * @param int $form_id Form ID.
	 */
	public function delete_form_data( int $form_id ): void {
		global $wpdb;

		$this->delete_matching( $wpdb->prepare( 'form_id = %d', $form_id ) );
		$wpdb->delete( Schema::table( Schema::EMAIL_LOGS ), array( 'form_id' => $form_id ), array( '%d' ) );
		$wpdb->delete( Schema::table( Schema::FEEDS ), array( 'form_id' => $form_id ), array( '%d' ) );
	}

	/**
	 * Deletes a form's submissions created before a date.
	 *
	 * @param int    $form_id Form ID.
	 * @param string $before  UTC date.
	 * @return int Number deleted.
	 */
	public function delete_form_older_than( int $form_id, string $before ): int {
		global $wpdb;

		return $this->delete_matching( $wpdb->prepare( 'form_id = %d AND created_at < %s', $form_id, $before ) );
	}

	/**
	 * Deletes submissions with a status created before a date.
	 *
	 * @param string $status Status.
	 * @param string $before UTC date.
	 * @return int Number deleted.
	 */
	public function delete_status_older_than( string $status, string $before ): int {
		global $wpdb;

		return $this->delete_matching( $wpdb->prepare( 'status = %s AND created_at < %s', $status, $before ) );
	}

	/**
	 * Deletes matching submissions in batches.
	 *
	 * @param string $where Prepared SQL condition.
	 * @return int Number deleted.
	 */
	private function delete_matching( string $where ): int {
		global $wpdb;

		$deleted = 0;

		do {
			// phpcs:ignore WordPress.DB.PreparedSQL -- Callers pass prepared SQL.
			$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE ', Schema::table( Schema::SUBMISSIONS ) ) . $where . ' ORDER BY id LIMIT ' . self::BATCH );
			$ids = array_map( 'intval', $ids );
			$this->delete( $ids );
			$count    = count( $ids );
			$deleted += $count;
		} while ( self::BATCH === $count && '' === $wpdb->last_error );

		return $deleted;
	}

	/**
	 * Builds the prepared WHERE clause of a query.
	 *
	 * @param SubmissionQuery $query Filters.
	 */
	private function where( SubmissionQuery $query ): string {
		global $wpdb;

		$where = '' === $query->status
			? array( "s.status IN ('unread','read')" )
			: array( $wpdb->prepare( 's.status = %s', $query->status ) );

		if ( $query->form_id > 0 ) {
			$where[] = $wpdb->prepare( 's.form_id = %d', $query->form_id );
		}

		if ( $query->after_id > 0 ) {
			$where[] = $wpdb->prepare( 's.id > %d', $query->after_id );
		}

		if ( '' !== $query->search ) {
			$where[] = $wpdb->prepare(
				'EXISTS (SELECT 1 FROM %i m WHERE m.submission_id = s.id AND m.field_value LIKE %s)',
				Schema::table( Schema::SUBMISSION_META ),
				'%' . $wpdb->esc_like( $query->search ) . '%'
			);
		}

		return ' WHERE ' . implode( ' AND ', $where );
	}

	/**
	 * Loads submissions in the order given.
	 *
	 * @param array<int> $ids Row IDs.
	 * @return list<Submission>
	 */
	private function load( array $ids ): array {
		global $wpdb;

		if ( array() === $ids ) {
			return array();
		}

		$list = $this->id_list( $ids );

		// phpcs:disable WordPress.DB.PreparedSQL -- $list holds integers only.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE id IN (', Schema::table( Schema::SUBMISSIONS ) ) . $list . ')', ARRAY_A );
		$meta = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE submission_id IN (', Schema::table( Schema::SUBMISSION_META ) ) . $list . ') ORDER BY id', ARRAY_A );
		// phpcs:enable

		$values = array();
		foreach ( (array) $meta as $row ) {
			$value = (string) $row['field_value'];

			if ( FieldTypes::get( $row['field_type'] )->is_structured() ) {
				$decoded = json_decode( $value, true );
				$value   = is_array( $decoded ) ? array_map( 'strval', $decoded ) : array();
			}

			$values[ (int) $row['submission_id'] ][ $row['field_name'] ] = new SubmissionValue(
				$row['field_name'],
				$row['field_label'],
				$row['field_type'],
				'1' === (string) $row['is_personal'],
				$value
			);
		}

		$found = array();
		foreach ( (array) $rows as $row ) {
			$id           = (int) $row['id'];
			$found[ $id ] = new Submission(
				$id,
				(int) $row['form_id'],
				$row['status'],
				$row['source_url'],
				$row['created_at'],
				$values[ $id ] ?? array()
			);
		}

		return array_values( array_filter( array_map( static fn ( int $id ): ?Submission => $found[ $id ] ?? null, $ids ) ) );
	}

	/**
	 * Joins IDs for an IN clause.
	 *
	 * @param array<int> $ids Row IDs.
	 */
	private function id_list( array $ids ): string {
		return implode( ',', array_map( 'intval', $ids ) );
	}
}

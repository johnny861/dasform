<?php
/**
 * A submission.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Submissions;

/**
 * One completed form.
 */
final class Submission {

	public const UNREAD = 'unread';
	public const READ   = 'read';
	public const SPAM   = 'spam';
	public const TRASH  = 'trash';

	public const STATUSES = array( self::UNREAD, self::READ, self::SPAM, self::TRASH );

	/**
	 * Creates a submission.
	 *
	 * @param int                            $id         Row ID, or 0 when it is not stored.
	 * @param int                            $form_id    Form ID.
	 * @param string                         $status     One of the status constants.
	 * @param string                         $source_url Page the form was on.
	 * @param string                         $created_at UTC date, as Y-m-d H:i:s.
	 * @param array<string, SubmissionValue> $values     Values keyed by field name.
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $form_id,
		public readonly string $status,
		public readonly string $source_url,
		public readonly string $created_at,
		public readonly array $values,
	) {}

	/**
	 * Returns a copy with an ID.
	 *
	 * @param int $id Row ID.
	 */
	public function with_id( int $id ): self {
		return new self( $id, $this->form_id, $this->status, $this->source_url, $this->created_at, $this->values );
	}

	/**
	 * Returns the date in the site's time zone and format.
	 */
	public function local_date(): string {
		$timestamp = strtotime( $this->created_at . ' UTC' );
		$format    = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

		return (string) wp_date( $format, false === $timestamp ? null : $timestamp );
	}
}

<?php
/**
 * Email delivery log.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Email;

use DasForm\Database\Schema;

/**
 * Records every attempt to send an email. Addresses are masked before they are saved.
 */
final class EmailLog {

	public const SENT   = 'sent';
	public const FAILED = 'failed';

	/**
	 * Saves an attempt.
	 *
	 * @param int          $form_id       Form ID.
	 * @param int          $submission_id Submission ID, or 0 when it is not stored.
	 * @param string       $notification  Notification name.
	 * @param list<string> $recipients    Email addresses.
	 * @param int          $attempt       Attempt number.
	 * @param string       $error         Error, or '' when the email was sent.
	 */
	public function add( int $form_id, int $submission_id, string $notification, array $recipients, int $attempt, string $error ): void {
		global $wpdb;

		$wpdb->insert(
			Schema::table( Schema::EMAIL_LOGS ),
			array(
				'form_id'       => $form_id,
				'submission_id' => $submission_id,
				'notification'  => mb_substr( $notification, 0, 191 ),
				'recipient'     => mb_substr( self::mask( implode( ', ', $recipients ) ), 0, 191 ),
				'status'        => '' === $error ? self::SENT : self::FAILED,
				'attempt'       => $attempt,
				'error'         => self::mask( $error ),
				'created_at'    => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s' )
		);
	}

	/**
	 * Lists attempts, newest first.
	 *
	 * @param int    $submission_id Submission ID, or 0 for all.
	 * @param string $status        Status, or '' for all.
	 * @param int    $per_page      Page size.
	 * @param int    $page          Page number, from 1.
	 * @return list<array<string, string>>
	 */
	public function query( int $submission_id = 0, string $status = '', int $per_page = 50, int $page = 1 ): array {
		global $wpdb;

		return array_values(
			(array) $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM %i WHERE (0 = %d OR submission_id = %d) AND ('' = %s OR status = %s) ORDER BY id DESC LIMIT %d OFFSET %d",
					Schema::table( Schema::EMAIL_LOGS ),
					$submission_id,
					$submission_id,
					$status,
					$status,
					$per_page,
					( max( 1, $page ) - 1 ) * $per_page
				),
				ARRAY_A
			)
		);
	}

	/**
	 * Counts attempts.
	 *
	 * @param string $status Status, or '' for all.
	 */
	public function count( string $status = '' ): int {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE '' = %s OR status = %s", Schema::table( Schema::EMAIL_LOGS ), $status, $status )
		);
	}

	/**
	 * Masks every email address in a text, such as j***@example.com.
	 *
	 * @param string $text Text.
	 */
	public static function mask( string $text ): string {
		return (string) preg_replace( '/([^\s@<>(),;:"])[^\s@<>(),;:"]*@([^\s@<>(),;:"]+)/', '$1***@$2', $text );
	}
}

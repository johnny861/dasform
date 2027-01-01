<?php
/**
 * Data retention.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Submissions;

use DasForm\Database\Schema;
use DasForm\Forms\FormRepository;

/**
 * Deletes data that has passed its retention period.
 */
final class Retention {

	public const HOOK = 'dasform_daily_cleanup';

	private const SPAM_DAYS = 30;
	private const LOG_DAYS  = 90;

	/**
	 * Creates the service.
	 *
	 * @param FormRepository       $forms       Forms.
	 * @param SubmissionRepository $submissions Submissions.
	 */
	public function __construct(
		private readonly FormRepository $forms,
		private readonly SubmissionRepository $submissions,
	) {}

	/**
	 * Schedules the daily job. Hooked to `init`.
	 */
	public static function schedule(): void {
		if ( false === wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * Deletes expired submissions, spam and email logs.
	 *
	 * @return int Number of submissions deleted.
	 */
	public function purge(): int {
		global $wpdb;

		$deleted = 0;

		foreach ( $this->forms->all() as $post ) {
			$days = $this->forms->from_post( $post )?->retention_days() ?? 0;

			if ( $days > 0 ) {
				$deleted += $this->submissions->delete_form_older_than( $post->ID, $this->days_ago( $days ) );
			}
		}

		$deleted += $this->submissions->delete_status_older_than( Submission::SPAM, $this->days_ago( self::SPAM_DAYS ) );

		$wpdb->query(
			$wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', Schema::table( Schema::EMAIL_LOGS ), $this->days_ago( self::LOG_DAYS ) )
		);

		return $deleted;
	}

	/**
	 * Returns a UTC date in the past.
	 *
	 * @param int $days Number of days.
	 */
	private function days_ago( int $days ): string {
		return gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
	}
}

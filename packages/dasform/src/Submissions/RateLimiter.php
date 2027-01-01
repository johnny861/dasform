<?php
/**
 * Submission rate limit.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Submissions;

/**
 * Limits how often one visitor can submit one form. The IP address is only kept as a keyed hash.
 */
final class RateLimiter {

	private const WINDOW = 10 * MINUTE_IN_SECONDS;

	/**
	 * Counts an attempt.
	 *
	 * @param int $form_id Form ID.
	 * @return bool False when the visitor is over the limit.
	 */
	public function allow( int $form_id ): bool {
		/**
		 * Filters how many attempts a visitor has per form in ten minutes. 0 turns the limit off.
		 *
		 * @since 0.1.0
		 *
		 * @param int $limit   Number of attempts.
		 * @param int $form_id Form ID.
		 */
		$limit = (int) apply_filters( 'dasform_rate_limit', 30, $form_id );

		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Filters the visitor's IP address, for sites behind a proxy that hides it.
		 *
		 * @since 0.1.0
		 *
		 * @param string $ip IP address. An empty string skips the limit.
		 */
		$ip = (string) apply_filters( 'dasform_client_ip', $remote );

		if ( $limit <= 0 || '' === $ip ) {
			return true;
		}

		// The window is part of the key, so later attempts do not extend it.
		$key   = 'dasform_rate_' . substr( wp_hash( $form_id . '|' . $ip . '|' . intdiv( time(), self::WINDOW ) ), 0, 32 );
		$count = (int) get_transient( $key );

		if ( $count >= $limit ) {
			return false;
		}

		set_transient( $key, $count + 1, self::WINDOW );

		return true;
	}
}

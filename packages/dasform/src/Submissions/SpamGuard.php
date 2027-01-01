<?php
/**
 * Spam protection.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Submissions;

use DasForm\Forms\Form;

/**
 * Checks submissions with a honeypot and a time trap, and lets CAPTCHA providers add their own check.
 */
final class SpamGuard {

	public const HONEYPOT = 'dasform_website';
	public const TOKEN    = 'dasform_token';

	/**
	 * Creates a token that records when the form was shown. It has no expiry, because pages may be cached.
	 *
	 * @param int      $form_id Form ID.
	 * @param int|null $time    Timestamp. Defaults to now.
	 */
	public static function token( int $form_id, ?int $time = null ): string {
		$time ??= time();

		return $time . '.' . wp_hash( 'dasform|' . $form_id . '|' . $time );
	}

	/**
	 * Checks a submission.
	 *
	 * @param Form         $form  Form.
	 * @param array<mixed> $extra Request parameters other than field values.
	 * @return bool|string True for spam, false for none, or a message asking the visitor to try again.
	 */
	public function check( Form $form, array $extra ): bool|string {
		$honeypot = $extra[ self::HONEYPOT ] ?? '';

		if ( '' !== $honeypot ) {
			return true;
		}

		$token = is_string( $extra[ self::TOKEN ] ?? null ) ? $extra[ self::TOKEN ] : '';
		// Casting the whole token would read a hash such as 5e12 as an exponent.
		$time = (int) strtok( $token, '.' );

		/**
		 * Filters how many seconds must pass before a form can be sent. 0 turns the check off.
		 *
		 * @since 0.1.0
		 *
		 * @param int  $seconds Seconds.
		 * @param Form $form    Form.
		 */
		$minimum = (int) apply_filters( 'dasform_minimum_seconds', 2, $form );

		// A person can be this quick, so ask them to try again instead of dropping the submission.
		if ( $minimum > 0 && ( ! hash_equals( self::token( $form->id, $time ), $token ) || time() - $time < $minimum ) ) {
			return __( 'Your submission could not be checked. Wait a moment and send it again.', 'dasform' );
		}

		/**
		 * Filters the spam check. CAPTCHA providers verify their response here and print their widget on `dasform_before_submit`.
		 *
		 * @since 0.1.0
		 *
		 * @param bool|string  $result False to accept, true to treat as spam, or a message to show the visitor.
		 * @param Form         $form   Form.
		 * @param array<mixed> $extra  Request parameters other than field values.
		 */
		$result = apply_filters( 'dasform_spam_check', false, $form, $extra );

		return is_string( $result ) && '' !== $result ? $result : true === $result;
	}
}

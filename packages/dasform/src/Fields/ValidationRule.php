<?php
/**
 * Validation rule.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Fields;

/**
 * A pattern that an answer has to match, from a preset or written by the form's author.
 *
 * The browser runs the same pattern, so patterns use JavaScript syntax. See blocks/logic/rule.mjs.
 */
final class ValidationRule {

	public const CUSTOM = 'custom';

	/**
	 * Patterns of the presets, keyed by ID. The editor lists the same IDs.
	 */
	public const PRESETS = array(
		'email'               => '(?=.{1,254}$)[A-Za-z0-9!#$%&\'*+\/=?^_`{|}~.\-]+@(?:[A-Za-z0-9](?:[A-Za-z0-9\-]{0,61}[A-Za-z0-9])?\.)+[A-Za-z0-9](?:[A-Za-z0-9\-]{0,61}[A-Za-z0-9])?',
		'phone'               => '[0-9+()\-.\/ xX#*]{5,30}',
		'phone_us'            => '(?:\+?1[\-. ]?)?(?:\([2-9][0-9]{2}\) ?|[2-9][0-9]{2}[\-. ]?)[2-9][0-9]{2}[\-. ]?[0-9]{4}',
		'phone_international' => '\+[1-9](?:[\-. ()]{0,2}[0-9]){6,14}',
	);

	/**
	 * Creates a rule.
	 *
	 * @param string $pattern Regular expression, without delimiters.
	 * @param string $message Message for an answer that does not match.
	 */
	private function __construct(
		public readonly string $pattern,
		public readonly string $message,
	) {}

	/**
	 * Reads the rule of a field.
	 *
	 * @param Field $field Field.
	 * @return self|null Null when the field has no rule.
	 */
	public static function for_field( Field $field ): ?self {
		$settings = $field->attributes['validation'] ?? null;
		$settings = is_array( $settings ) ? array_filter( $settings, 'is_string' ) : array();
		$type     = $settings['type'] ?? '';
		$pattern  = self::CUSTOM === $type ? ( $settings['pattern'] ?? '' ) : ( self::PRESETS[ $type ] ?? '' );
		$message  = trim( $settings['message'] ?? '' );

		return '' === $pattern ? null : new self( $pattern, '' !== $message ? $message : self::default_message( $type ) );
	}

	/**
	 * Whether the whole value matches a pattern.
	 *
	 * @param string $pattern Regular expression, without delimiters.
	 * @param string $value   Value.
	 * @return bool True as well when the pattern itself is broken, so that a typing error does not close the form.
	 */
	public static function matches( string $pattern, string $value ): bool {
		// PHP writes \u0041 and \u{41} as \x{41}. Escaped backslashes are matched first, to skip them.
		$pattern = (string) preg_replace_callback(
			'/\\\\(?:u\{([0-9a-f]+)\}|u([0-9a-f]{4})|.)/is',
			static fn ( array $found ): string => isset( $found[1] ) ? '\x{' . $found[1] . ( $found[2] ?? '' ) . '}' : $found[0],
			str_replace( "\x01", '', $pattern )
		);

		// A control character as delimiter needs no escaping. (*UTF) keeps \d and \w to ASCII, as in JavaScript;
		// the u modifier would not.
		$start = "\x01(*UTF)";
		$regex = $start . '^(?:' . $pattern . ")$\x01D";

		// phpcs:disable WordPress.PHP.NoSilencedErrors -- The only way to find out whether a pattern is valid.
		// Tried alone first, so that "a)|(b" cannot close the group around it.
		if ( false === @preg_match( $start . $pattern . "\x01", '' ) || false === @preg_match( $regex, '' ) ) {
			return true;
		}

		// False here means that the value took too many steps to check.
		return 1 === @preg_match( $regex, $value );
		// phpcs:enable
	}

	/**
	 * Returns the message of a rule without its own.
	 *
	 * @param string $type Preset ID, or self::CUSTOM.
	 */
	private static function default_message( string $type ): string {
		return match ( $type ) {
			'email'               => __( 'Enter an email address, such as name@example.com.', 'dasform' ),
			'phone'               => __( 'Enter a phone number.', 'dasform' ),
			'phone_us'            => __( 'Enter a 10-digit US or Canadian phone number, such as (212) 555-0123.', 'dasform' ),
			'phone_international' => __( 'Enter a phone number with its country code, such as +44 20 7946 0958.', 'dasform' ),
			default               => __( 'This answer is not in the expected format.', 'dasform' ),
		};
	}
}

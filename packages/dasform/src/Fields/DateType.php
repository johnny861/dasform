<?php
/**
 * Date, as YYYY-MM-DD.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Fields;

/**
 * Date, as YYYY-MM-DD.
 */
final class DateType extends FieldType {

	/**
	 * Checks a clean value that is not empty.
	 *
	 * @param string|array<string> $value Clean value.
	 * @param Field                $field Field.
	 */
	public function validate( string|array $value, Field $field ): ?string {
		$parts = is_string( $value ) && 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches ) ? $matches : null;

		if ( null === $parts || ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
			return __( 'Enter a date.', 'dasform' );
		}

		$min = $field->attribute( 'min' );
		$max = $field->attribute( 'max' );

		if ( '' !== $min && $value < $min ) {
			/* translators: %s: date. */
			return sprintf( __( 'Enter a date on or after %s.', 'dasform' ), $min );
		}

		/* translators: %s: date. */
		return '' !== $max && $value > $max ? sprintf( __( 'Enter a date on or before %s.', 'dasform' ), $max ) : null;
	}
}

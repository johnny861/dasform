<?php
/**
 * Number.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Fields;

/**
 * Number.
 */
final class NumberType extends FieldType {

	/**
	 * Checks a clean value that is not empty.
	 *
	 * @param string|array<string> $value Clean value.
	 * @param Field                $field Field.
	 */
	public function validate( string|array $value, Field $field ): ?string {
		if ( ! is_string( $value ) || ! is_numeric( $value ) || ! is_finite( (float) $value ) ) {
			return __( 'Enter a number.', 'dasform' );
		}

		$min = $field->attribute( 'min' );
		$max = $field->attribute( 'max' );

		if ( is_numeric( $min ) && (float) $value < (float) $min ) {
			/* translators: %s: smallest number allowed. */
			return sprintf( __( 'Enter %s or more.', 'dasform' ), $min );
		}

		if ( is_numeric( $max ) && (float) $value > (float) $max ) {
			/* translators: %s: largest number allowed. */
			return sprintf( __( 'Enter %s or less.', 'dasform' ), $max );
		}

		return null;
	}
}

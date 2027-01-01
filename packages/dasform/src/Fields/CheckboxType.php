<?php
/**
 * Any number of choices from a list.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Fields;

/**
 * Any number of choices from a list.
 */
final class CheckboxType extends FieldType {

	/**
	 * Whether values are arrays, stored as JSON.
	 */
	public function is_structured(): bool {
		return true;
	}

	/**
	 * Turns raw input into a clean value.
	 *
	 * @param mixed $raw   Raw, unslashed input.
	 * @param Field $field Field.
	 * @return string|array<string>
	 */
	public function sanitize( mixed $raw, Field $field ): string|array {
		$clean = array();

		foreach ( is_array( $raw ) ? $raw : array( $raw ) as $part ) {
			$part = parent::sanitize( $part, $field );

			if ( is_string( $part ) && '' !== $part ) {
				$clean[] = $part;
			}
		}

		return array_values( array_unique( $clean ) );
	}

	/**
	 * Checks a clean value that is not empty.
	 *
	 * @param string|array<string> $value Clean value.
	 * @param Field                $field Field.
	 */
	public function validate( string|array $value, Field $field ): ?string {
		return array() === array_diff( (array) $value, array_column( $field->options, 'value' ) )
			? null
			: __( 'Choose from the options.', 'dasform' );
	}
}

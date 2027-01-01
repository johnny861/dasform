<?php
/**
 * Postal address.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Fields;

/**
 * Postal address.
 */
final class AddressType extends FieldType {

	public const PARTS = array( 'line1', 'line2', 'city', 'region', 'postcode', 'country' );

	public const REQUIRED_PARTS = array( 'line1', 'city', 'postcode' );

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

		foreach ( self::PARTS as $part ) {
			$value          = parent::sanitize( is_array( $raw ) ? ( $raw[ $part ] ?? '' ) : '', $field );
			$clean[ $part ] = is_string( $value ) ? $value : '';
		}

		return $clean;
	}

	/**
	 * Checks that the street, city and postal code are filled in.
	 *
	 * @param string|array<string> $value Clean value.
	 * @param Field                $field Field.
	 */
	public function validate_required( string|array $value, Field $field ): ?string {
		foreach ( self::REQUIRED_PARTS as $part ) {
			if ( ! is_array( $value ) || '' === ( $value[ $part ] ?? '' ) ) {
				/* translators: %s: field label. */
				return sprintf( __( '%s needs a street, city and postal code.', 'dasform' ), $field->label );
			}
		}

		return null;
	}

	/**
	 * Checks a clean value that is not empty.
	 *
	 * @param string|array<string> $value Clean value.
	 * @param Field                $field Field.
	 */
	public function validate( string|array $value, Field $field ): ?string {
		unset( $field );

		foreach ( (array) $value as $part ) {
			if ( mb_strlen( $part ) > 200 ) {
				return __( 'Enter no more than 200 characters on each line.', 'dasform' );
			}
		}

		return null;
	}
}

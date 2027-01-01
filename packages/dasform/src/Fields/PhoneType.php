<?php
/**
 * Phone number.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Fields;

/**
 * Phone number.
 */
final class PhoneType extends FieldType {

	/**
	 * Checks a clean value that is not empty.
	 *
	 * @param string|array<string> $value Clean value.
	 * @param Field                $field Field.
	 */
	public function validate( string|array $value, Field $field ): ?string {
		return is_string( $value ) && 1 === preg_match( '/^[0-9+()\-.\/ x#*]{5,30}$/i', $value )
			? null
			: __( 'Enter a phone number.', 'dasform' );
	}
}

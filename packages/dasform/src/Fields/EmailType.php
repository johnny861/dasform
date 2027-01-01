<?php
/**
 * Email address.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Fields;

/**
 * Email address.
 */
final class EmailType extends FieldType {

	/**
	 * Checks a clean value that is not empty.
	 *
	 * @param string|array<string> $value Clean value.
	 * @param Field                $field Field.
	 */
	public function validate( string|array $value, Field $field ): ?string {
		return is_string( $value ) && strlen( $value ) <= 254 && is_email( $value )
			? null
			: __( 'Enter an email address, such as name@example.com.', 'dasform' );
	}
}

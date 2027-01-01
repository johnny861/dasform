<?php
/**
 * One choice from a list.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Fields;

/**
 * One choice from a list.
 */
final class ChoiceType extends FieldType {

	/**
	 * Checks a clean value that is not empty.
	 *
	 * @param string|array<string> $value Clean value.
	 * @param Field                $field Field.
	 */
	public function validate( string|array $value, Field $field ): ?string {
		return in_array( $value, array_column( $field->options, 'value' ), true )
			? null
			: __( 'Choose one of the options.', 'dasform' );
	}
}

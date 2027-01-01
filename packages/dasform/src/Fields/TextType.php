<?php
/**
 * Text, on one line or several.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Fields;

/**
 * Text, on one line or several.
 */
final class TextType extends FieldType {

	/**
	 * Creates the type.
	 *
	 * @param int  $max_length Longest value accepted when the field sets no limit.
	 * @param bool $multiline  Whether line breaks are kept.
	 */
	public function __construct( private readonly int $max_length = 1000, private readonly bool $multiline = false ) {}

	/**
	 * Turns raw input into a clean value.
	 *
	 * @param mixed $raw   Raw, unslashed input.
	 * @param Field $field Field.
	 * @return string|array<string>
	 */
	public function sanitize( mixed $raw, Field $field ): string|array {
		return $this->multiline && is_scalar( $raw )
			? sanitize_textarea_field( (string) $raw )
			: parent::sanitize( $raw, $field );
	}

	/**
	 * Checks a clean value that is not empty.
	 *
	 * @param string|array<string> $value Clean value.
	 * @param Field                $field Field.
	 */
	public function validate( string|array $value, Field $field ): ?string {
		$length = mb_strlen( is_array( $value ) ? '' : $value );
		$min    = (int) $field->attribute( 'minLength' );
		$max    = (int) $field->attribute( 'maxLength' );
		$max    = $max > 0 ? $max : $this->max_length;

		if ( $length < $min ) {
			/* translators: %d: number of characters. */
			return sprintf( __( 'Enter at least %d characters.', 'dasform' ), $min );
		}

		/* translators: %d: number of characters. */
		return $length > $max ? sprintf( __( 'Enter no more than %d characters.', 'dasform' ), $max ) : null;
	}
}

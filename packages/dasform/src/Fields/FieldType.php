<?php
/**
 * Field type base class.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Fields;

/**
 * Cleans, validates and formats the values of one kind of field.
 *
 * Values are a string, or an array of strings for structured types.
 */
abstract class FieldType {

	/**
	 * Whether values are arrays, stored as JSON.
	 */
	public function is_structured(): bool {
		return false;
	}

	/**
	 * Turns raw input into a clean value.
	 *
	 * @param mixed $raw   Raw, unslashed input.
	 * @param Field $field Field.
	 * @return string|array<string>
	 */
	public function sanitize( mixed $raw, Field $field ): string|array {
		unset( $field );

		return is_scalar( $raw ) ? sanitize_text_field( (string) $raw ) : '';
	}

	/**
	 * Checks a clean value that is not empty.
	 *
	 * @param string|array<string> $value Clean value.
	 * @param Field                $field Field.
	 * @return string|null Error message, or null when valid.
	 */
	public function validate( string|array $value, Field $field ): ?string {
		unset( $value, $field );

		return null;
	}

	/**
	 * Checks that a required field is complete.
	 *
	 * @param string|array<string> $value Clean value.
	 * @param Field                $field Field.
	 * @return string|null Error message, or null when complete.
	 */
	public function validate_required( string|array $value, Field $field ): ?string {
		return $this->is_empty( $value )
			/* translators: %s: field label. */
			? sprintf( __( '%s is required.', 'dasform' ), $field->label )
			: null;
	}

	/**
	 * Whether a value counts as not filled in.
	 *
	 * @param string|array<string> $value Clean value.
	 */
	public function is_empty( string|array $value ): bool {
		return is_array( $value )
			? array() === array_filter( $value, static fn ( string $part ): bool => '' !== $part )
			: '' === $value;
	}

	/**
	 * Formats a value as plain text.
	 *
	 * @param string|array<string> $value Clean value.
	 */
	public function format( string|array $value ): string {
		return is_array( $value ) ? implode( ', ', array_filter( $value, static fn ( string $part ): bool => '' !== $part ) ) : $value;
	}
}

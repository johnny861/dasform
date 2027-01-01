<?php
/**
 * Form state.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Logic;

/**
 * Works out what is visible and what calculations give. Mirrors blocks/logic/form-state.mjs.
 */
final class FormState {

	/**
	 * Creates a state.
	 *
	 * @param array<string, bool>                 $visible Whether each field is visible, keyed by name.
	 * @param list<bool>                          $steps   Whether each step is visible.
	 * @param array<string, string|array<string>> $values Values, with calculations filled in and hidden fields empty.
	 */
	private function __construct(
		public readonly array $visible,
		public readonly array $steps,
		public readonly array $values,
	) {}

	/**
	 * Computes the state. Rules can depend on each other, so passes repeat until nothing changes, up to a limit.
	 *
	 * @param array{fields: list<array<string, mixed>>, steps: list<array<string, mixed>>} $schema Form logic, from Form::logic().
	 * @param array<string, string|array<string>>                                          $input Values keyed by field name.
	 */
	public static function compute( array $schema, array $input ): self {
		$visible = array();
		foreach ( $schema['fields'] as $field ) {
			$visible[ (string) $field['name'] ] = true;
		}

		$steps  = array_fill( 0, count( $schema['steps'] ), true );
		$passes = count( $visible ) + count( $steps ) + 2;
		$values = array();

		while ( $passes-- > 0 ) {
			$before = array( $visible, $steps, $values );
			$values = self::values( $schema['fields'], $input, $visible, $values );

			foreach ( $schema['steps'] as $index => $step ) {
				$steps[ $index ] = Conditions::visible( (array) ( $step['conditions'] ?? array() ), $values );
			}

			foreach ( $schema['fields'] as $field ) {
				$visible[ (string) $field['name'] ] = ( $steps[ $field['step'] ?? -1 ] ?? true )
					&& Conditions::visible( (array) ( $field['conditions'] ?? array() ), $values );
			}

			if ( array( $visible, $steps, $values ) === $before ) {
				break;
			}
		}

		return new self( $visible, array_values( $steps ), self::values( $schema['fields'], $input, $visible, $values ) );
	}

	/**
	 * Empties hidden fields and runs calculations in document order.
	 *
	 * @param list<array<string, mixed>>          $fields   Field logic.
	 * @param array<string, string|array<string>> $input  Submitted values.
	 * @param array<string, bool>                 $visible  Visibility from the last pass.
	 * @param array<string, string|array<string>> $previous Values from the last pass, for calculations that refer to later ones.
	 * @return array<string, string|array<string>>
	 */
	private static function values( array $fields, array $input, array $visible, array $previous ): array {
		$values = array();

		foreach ( $fields as $field ) {
			$name            = (string) $field['name'];
			$source          = 'calculation' === $field['type'] ? $previous : $input;
			$values[ $name ] = $visible[ $name ] ? ( $source[ $name ] ?? '' ) : '';
		}

		foreach ( $fields as $field ) {
			$name = (string) $field['name'];

			if ( 'calculation' === $field['type'] && $visible[ $name ] ) {
				$values[ $name ] = Formula::evaluate( (string) ( $field['formula'] ?? '' ), $values, (int) ( $field['decimals'] ?? 2 ) );
			}
		}

		return $values;
	}
}

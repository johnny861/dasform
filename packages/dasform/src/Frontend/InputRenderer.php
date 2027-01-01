<?php
/**
 * Input output.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Frontend;

use DasForm\Fields\AddressType;
use DasForm\Fields\Field;

/**
 * Prints the inputs of one field.
 */
final class InputRenderer {

	private const EVENTS = ' data-wp-on--input="actions.input" data-wp-on--focusout="actions.check"';

	/**
	 * Creates the renderer.
	 *
	 * @param Field                $field       Field.
	 * @param string               $id          ID the label points to.
	 * @param string|array<string> $value       Current value.
	 * @param bool                 $invalid     Whether the value has an error.
	 * @param bool                 $conditional Whether conditions can hide the field.
	 */
	public function __construct(
		private readonly Field $field,
		private readonly string $id,
		private readonly string|array $value,
		private readonly bool $invalid,
		private readonly bool $conditional,
	) {}

	/**
	 * Whether the field has several inputs, and so needs a fieldset.
	 */
	public function is_group(): bool {
		return in_array( $this->field->type, array( 'radio', 'checkbox', 'address' ), true );
	}

	/**
	 * Renders the inputs.
	 */
	public function render(): string {
		$field = $this->field;

		return match ( $field->type ) {
			'email'       => $this->input( 'email', array( 'autocomplete' => 'email' ) ),
			'phone'       => $this->input( 'tel', array( 'autocomplete' => 'tel' ) ),
			'number'      => $this->input(
				'number',
				array(
					'min'       => $field->attribute( 'min' ),
					'max'       => $field->attribute( 'max' ),
					'step'      => '' !== $field->attribute( 'step' ) ? $field->attribute( 'step' ) : 'any',
					'inputmode' => 'decimal',
				)
			),
			'date'        => $this->input(
				'date',
				array(
					'min' => $field->attribute( 'min' ),
					'max' => $field->attribute( 'max' ),
				)
			),
			'time'        => $this->input( 'time' ),
			'textarea'    => $this->textarea(),
			'select'      => $this->select(),
			'radio'       => $this->choices( 'radio', '' ),
			'checkbox'    => $this->choices( 'checkbox', '[]' ),
			'address'     => $this->address(),
			'calculation' => sprintf( '<output id="%s" class="dasform-output" data-wp-text="state.calculation">%s</output>', esc_attr( $this->id ), esc_html( $this->text() ) ),
			default       => $this->input( 'text', $this->lengths() ),
		};
	}

	/**
	 * Renders a single input.
	 *
	 * @param string                $type  Input type.
	 * @param array<string, string> $extra More attributes.
	 */
	private function input( string $type, array $extra = array() ): string {
		return '<input' . $this->attributes(
			array(
				'type'  => $type,
				'id'    => $this->id,
				'name'  => $this->name(),
				'value' => $this->text(),
			) + $extra + $this->shared()
		) . self::EVENTS . '>';
	}

	/**
	 * Renders a textarea.
	 */
	private function textarea(): string {
		$rows = $this->field->attribute( 'rows' );

		return '<textarea' . $this->attributes(
			array(
				'id'   => $this->id,
				'name' => $this->name(),
				'rows' => '' !== $rows ? $rows : '5',
			) + $this->lengths() + $this->shared()
		) . self::EVENTS . '>' . esc_textarea( $this->text() ) . '</textarea>';
	}

	/**
	 * Renders a dropdown.
	 */
	private function select(): string {
		$placeholder = $this->field->attribute( 'placeholder' );
		$html        = '<option value="">' . esc_html( '' !== $placeholder ? $placeholder : __( 'Choose…', 'dasform' ) ) . '</option>';

		foreach ( $this->field->options as $option ) {
			$html .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( $option['value'] ), selected( $this->value, $option['value'], false ), esc_html( $option['label'] ) );
		}

		return '<select' . $this->attributes(
			array(
				'id'   => $this->id,
				'name' => $this->name(),
			) + $this->shared()
		) . self::EVENTS . '>' . $html . '</select>';
	}

	/**
	 * Renders radio buttons or checkboxes.
	 *
	 * @param string $type   Input type.
	 * @param string $suffix End of the input name.
	 */
	private function choices( string $type, string $suffix ): string {
		$html = '';

		foreach ( $this->field->options as $index => $option ) {
			$shared = $this->shared();

			// On a checkbox, `required` would mean that every box must be ticked.
			if ( 'checkbox' === $type ) {
				unset( $shared['required'] );
			}

			$html .= '<label class="dasform-choice"><input' . $this->attributes(
				array(
					'type'  => $type,
					'id'    => $this->id . '-' . $index,
					'name'  => $this->name() . $suffix,
					'value' => $option['value'],
				) + $shared
			) . checked( in_array( $option['value'], (array) $this->value, true ), true, false ) . self::EVENTS . '> <span>' . esc_html( $option['label'] ) . '</span></label>';
		}

		return $html;
	}

	/**
	 * Renders the address lines.
	 */
	private function address(): string {
		$parts = array(
			'line1'    => array( __( 'Street address', 'dasform' ), 'address-line1' ),
			'line2'    => array( __( 'Apartment, suite or unit (optional)', 'dasform' ), 'address-line2' ),
			'city'     => array( __( 'City', 'dasform' ), 'address-level2' ),
			'region'   => array( __( 'State or region', 'dasform' ), 'address-level1' ),
			'postcode' => array( __( 'Postal code', 'dasform' ), 'postal-code' ),
			'country'  => array( __( 'Country', 'dasform' ), 'country-name' ),
		);
		$html  = '';

		foreach ( $parts as $part => list( $label, $autocomplete ) ) {
			$shared = $this->shared();

			if ( ! in_array( $part, AddressType::REQUIRED_PARTS, true ) ) {
				unset( $shared['required'] );
			}

			$html .= sprintf(
				'<div class="dasform-address__%s"><label for="%s">%s</label><input%s></div>',
				esc_attr( $part ),
				esc_attr( $this->id . '-' . $part ),
				esc_html( $label ),
				$this->attributes(
					array(
						'type'         => 'text',
						'id'           => $this->id . '-' . $part,
						'name'         => $this->name() . '[' . $part . ']',
						'value'        => is_array( $this->value ) ? ( $this->value[ $part ] ?? '' ) : '',
						'autocomplete' => $autocomplete,
						'maxlength'    => '200',
					) + $shared
				) . self::EVENTS
			);
		}

		return '<div class="dasform-address">' . $html . '</div>';
	}

	/**
	 * Returns the attributes every input shares.
	 *
	 * @return array<string, string>
	 */
	private function shared(): array {
		return array(
			'placeholder'      => 'select' === $this->field->type ? '' : $this->field->attribute( 'placeholder' ),
			'required'         => $this->field->required && ! $this->conditional ? 'required' : '',
			'aria-describedby' => ( '' !== $this->field->attribute( 'help' ) ? $this->id . '-help ' : '' ) . $this->id . '-error',
			'aria-invalid'     => $this->invalid ? 'true' : '',
		);
	}

	/**
	 * Returns the length limits of a text field.
	 *
	 * @return array<string, string>
	 */
	private function lengths(): array {
		return array(
			'minlength' => $this->field->attribute( 'minLength' ),
			'maxlength' => $this->field->attribute( 'maxLength' ),
		);
	}

	/**
	 * Returns the input name.
	 */
	private function name(): string {
		return 'dasform[' . $this->field->name . ']';
	}

	/**
	 * Returns the value when it is text.
	 */
	private function text(): string {
		return is_string( $this->value ) ? $this->value : '';
	}

	/**
	 * Prints attributes, leaving out empty ones other than `value`.
	 *
	 * @param array<string, string> $attributes Attributes.
	 */
	private function attributes( array $attributes ): string {
		$html = '';

		foreach ( $attributes as $name => $value ) {
			if ( '' !== $value || 'value' === $name ) {
				$html .= ' ' . $name . '="' . esc_attr( $value ) . '"';
			}
		}

		return $html;
	}
}

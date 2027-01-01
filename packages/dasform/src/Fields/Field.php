<?php
/**
 * Field definition.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Fields;

/**
 * One field of a form, read from its block attributes.
 */
final class Field {

	/**
	 * Creates a field.
	 *
	 * @param string                                    $name       Unique key.
	 * @param string                                    $type       Field type ID.
	 * @param string                                    $label      Label.
	 * @param bool                                      $required   Whether a value is needed.
	 * @param bool                                      $personal   Whether the value is personal data.
	 * @param string                                    $default_value Starting value.
	 * @param string                                    $prefill    Query parameter for the starting value.
	 * @param list<array{label: string, value: string}> $options    Choices.
	 * @param array<string, mixed>                      $conditions Conditional logic.
	 * @param int|null                                  $step       Index of the step holding the field.
	 * @param array<string, mixed>                      $attributes All block attributes.
	 */
	public function __construct(
		public readonly string $name,
		public readonly string $type,
		public readonly string $label = '',
		public readonly bool $required = false,
		public readonly bool $personal = false,
		public readonly string $default_value = '',
		public readonly string $prefill = '',
		public readonly array $options = array(),
		public readonly array $conditions = array(),
		public readonly ?int $step = null,
		public readonly array $attributes = array(),
	) {}

	/**
	 * Creates a field from block attributes.
	 *
	 * @param string               $type       Field type ID.
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param int|null             $step       Step index.
	 */
	public static function from_attributes( string $type, array $attributes, ?int $step = null ): self {
		$name    = self::text( $attributes, 'name' );
		$label   = wp_strip_all_tags( self::text( $attributes, 'label' ) );
		$options = array();

		foreach ( is_array( $attributes['options'] ?? null ) ? $attributes['options'] : array() as $option ) {
			$option_label = is_array( $option ) ? self::text( $option, 'label' ) : '';
			$option_value = is_array( $option ) ? self::text( $option, 'value' ) : '';

			if ( '' !== $option_label || '' !== $option_value ) {
				$options[] = array(
					'label' => '' !== $option_label ? $option_label : $option_value,
					'value' => '' !== $option_value ? $option_value : $option_label,
				);
			}
		}

		return new self(
			name: $name,
			type: $type,
			label: '' !== $label ? $label : $name,
			required: ! empty( $attributes['required'] ),
			personal: ! empty( $attributes['isPersonal'] ),
			default_value: self::text( $attributes, 'defaultValue' ),
			prefill: self::text( $attributes, 'prefillParam' ),
			options: $options,
			conditions: is_array( $attributes['conditions'] ?? null ) ? $attributes['conditions'] : array(),
			step: $step,
			attributes: $attributes,
		);
	}

	/**
	 * Reads a text attribute of this field.
	 *
	 * @param string $key Attribute name.
	 */
	public function attribute( string $key ): string {
		return self::text( $this->attributes, $key );
	}

	/**
	 * Returns the label of a choice, or the value when there is no such choice.
	 *
	 * @param string $value Choice value.
	 */
	public function option_label( string $value ): string {
		foreach ( $this->options as $option ) {
			if ( $option['value'] === $value ) {
				return $option['label'];
			}
		}

		return $value;
	}

	/**
	 * Reads a scalar as trimmed text.
	 *
	 * @param array<mixed> $attributes Attributes.
	 * @param string       $key        Attribute name.
	 */
	private static function text( array $attributes, string $key ): string {
		$value = $attributes[ $key ] ?? '';

		return is_scalar( $value ) && ! is_bool( $value ) ? trim( (string) $value ) : '';
	}
}

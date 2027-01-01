<?php
/**
 * Field type registry.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Fields;

/**
 * Looks up field types by ID.
 */
final class FieldTypes {

	/**
	 * Returns every field type, keyed by ID.
	 *
	 * @return array<string, FieldType>
	 */
	public static function all(): array {
		static $builtin = null;

		$builtin ??= array(
			'text'        => new TextType(),
			'email'       => new EmailType(),
			'phone'       => new PhoneType(),
			'number'      => new NumberType(),
			'textarea'    => new TextType( 20000, true ),
			'hidden'      => new TextType( 2000 ),
			'select'      => new ChoiceType(),
			'radio'       => new ChoiceType(),
			'checkbox'    => new CheckboxType(),
			'date'        => new DateType(),
			'time'        => new TimeType(),
			'address'     => new AddressType(),
			'calculation' => new TextType(),
		);

		/**
		 * Filters the field types.
		 *
		 * @since 0.1.0
		 *
		 * @param array<string, FieldType> $types Field types keyed by ID. The block is `dasform/field-<id>`.
		 */
		$types = apply_filters( 'dasform_field_types', $builtin );

		return array_filter( (array) $types, static fn ( mixed $type ): bool => $type instanceof FieldType );
	}

	/**
	 * Returns a field type. Unknown types are treated as text.
	 *
	 * @param string $id Field type ID.
	 */
	public static function get( string $id ): FieldType {
		$types = self::all();

		return $types[ $id ] ?? $types['text'] ?? new TextType();
	}

	/**
	 * Whether a field type exists.
	 *
	 * @param string $id Field type ID.
	 */
	public static function has( string $id ): bool {
		return isset( self::all()[ $id ] );
	}
}

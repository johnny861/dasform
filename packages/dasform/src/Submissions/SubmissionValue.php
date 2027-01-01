<?php
/**
 * One submitted value.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Submissions;

use DasForm\Fields\FieldTypes;

/**
 * A value with a copy of its field's label and type, so it stays readable after the form changes.
 */
final class SubmissionValue {

	/**
	 * Creates a value.
	 *
	 * @param string               $name     Field name.
	 * @param string               $label    Field label when submitted.
	 * @param string               $type     Field type ID.
	 * @param bool                 $personal Whether it is personal data.
	 * @param string|array<string> $value    Clean value.
	 */
	public function __construct(
		public readonly string $name,
		public readonly string $label,
		public readonly string $type,
		public readonly bool $personal,
		public readonly string|array $value,
	) {}

	/**
	 * Formats the value as plain text.
	 */
	public function text(): string {
		return FieldTypes::get( $this->type )->format( $this->value );
	}
}

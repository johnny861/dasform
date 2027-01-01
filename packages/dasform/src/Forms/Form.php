<?php
/**
 * Form definition.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Forms;

use DasForm\Fields\Field;
use DasForm\Fields\ValidationRule;

/**
 * A form as saved by the editor. This is the only schema the server trusts.
 */
final class Form {

	/**
	 * Creates a form.
	 *
	 * @param int                                                  $id     Post ID.
	 * @param string                                               $title  Title.
	 * @param array<string, Field>                                 $fields Fields keyed by name, in document order.
	 * @param list<array{title: string, conditions: array<mixed>}> $steps Steps.
	 * @param array<string, mixed>                                 $block  Root block, with unique field names.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $title,
		public readonly array $fields,
		public readonly array $steps,
		public readonly array $block,
	) {}

	/**
	 * Whether submissions are kept in the database.
	 */
	public function stores_submissions(): bool {
		return false !== ( $this->settings()['storeSubmissions'] ?? true );
	}

	/**
	 * Days to keep submissions. 0 keeps them.
	 */
	public function retention_days(): int {
		$days = $this->settings()['retentionDays'] ?? 0;

		return is_numeric( $days ) ? max( 0, (int) $days ) : 0;
	}

	/**
	 * Returns what form logic needs, in the shape both the PHP and JavaScript engines take.
	 *
	 * @return array{fields: list<array<string, mixed>>, steps: list<array<string, mixed>>}
	 */
	public function logic(): array {
		$fields = array();

		foreach ( $this->fields as $field ) {
			$rule     = ValidationRule::for_field( $field );
			$decimals = $field->attribute( 'decimals' );
			$fields[] = array(
				'name'       => $field->name,
				'type'       => $field->type,
				'required'   => $field->required,
				'conditions' => $field->conditions,
				'step'       => $field->step,
			) + ( 'calculation' === $field->type ? array(
				'formula'  => $field->attribute( 'formula' ),
				'decimals' => is_numeric( $decimals ) ? (int) $decimals : 2,
			) : array() ) + ( null !== $rule ? array(
				'rule' => array(
					'pattern' => $rule->pattern,
					'message' => $rule->message,
				),
			) : array() );
		}

		return array(
			'fields' => $fields,
			'steps'  => array_map( static fn ( array $step ): array => array( 'conditions' => $step['conditions'] ), $this->steps ),
		);
	}

	/**
	 * Returns the settings saved on the root block.
	 *
	 * @return array<string, mixed>
	 */
	public function settings(): array {
		return is_array( $this->block['attrs'] ?? null ) ? $this->block['attrs'] : array();
	}
}

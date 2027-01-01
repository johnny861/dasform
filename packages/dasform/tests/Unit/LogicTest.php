<?php
/**
 * Form logic tests.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Tests\Unit;

use DasForm\Fields\ValidationRule;
use DasForm\Logic\Conditions;
use DasForm\Logic\Formula;
use DasForm\Logic\FormState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs the fixtures that tests/js/logic.test.mjs also runs.
 */
final class LogicTest extends TestCase {

	/**
	 * Reads the shared fixtures.
	 *
	 * @return array<string, mixed>
	 */
	private static function fixtures(): array {
		return json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/logic.json' ), true, 512, JSON_THROW_ON_ERROR );
	}

	/**
	 * Lists the condition cases.
	 *
	 * @return iterable<string, array{array<string, mixed>}>
	 */
	public static function conditions(): iterable {
		foreach ( self::fixtures()['conditions'] as $case ) {
			yield $case['name'] => array( $case );
		}
	}

	/**
	 * Lists the formula cases.
	 *
	 * @return iterable<string, array{array<string, mixed>}>
	 */
	public static function formulas(): iterable {
		$formulas = self::fixtures()['formulas'];

		foreach ( $formulas['cases'] as $case ) {
			yield 'formula ' . $case['formula'] => array( $case + array( 'values' => $formulas['values'] ) );
		}
	}

	/**
	 * Lists the state cases.
	 *
	 * @return iterable<string, array{array<string, mixed>}>
	 */
	public static function states(): iterable {
		foreach ( self::fixtures()['states'] as $case ) {
			yield $case['name'] => array( $case );
		}
	}

	/**
	 * Conditions.
	 *
	 * @param array<string, mixed> $fixture Case.
	 */
	#[DataProvider( 'conditions' )]
	public function test_conditions( array $fixture ): void {
		self::assertSame( $fixture['visible'], Conditions::visible( $fixture['conditions'], $fixture['values'] ) );
	}

	/**
	 * Formulas.
	 *
	 * @param array<string, mixed> $fixture Case.
	 */
	#[DataProvider( 'formulas' )]
	public function test_formulas( array $fixture ): void {
		self::assertSame( $fixture['result'], Formula::evaluate( $fixture['formula'], $fixture['values'], $fixture['decimals'] ) );
	}

	/**
	 * Whole forms.
	 *
	 * @param array<string, mixed> $fixture Case.
	 */
	#[DataProvider( 'states' )]
	public function test_states( array $fixture ): void {
		$state = FormState::compute( $fixture['schema'], $fixture['input'] );

		self::assertCount( count( $fixture['schema']['fields'] ), $state->visible );

		if ( null !== $fixture['visible'] ) {
			self::assertSame( $fixture['visible'], $state->visible );
			self::assertSame( $fixture['steps'], $state->steps );
			self::assertSame( $fixture['values'], $state->values );
		}
	}

	/**
	 * Custom patterns.
	 */
	public function test_patterns(): void {
		foreach ( self::fixtures()['patterns']['custom'] as $case ) {
			self::assertSame( $case['matches'], ValidationRule::matches( $case['pattern'], $case['value'] ), $case['pattern'] . ' on ' . $case['value'] );
		}
	}

	/**
	 * Preset patterns.
	 */
	public function test_pattern_presets(): void {
		$presets = self::fixtures()['patterns']['presets'];
		self::assertSame( array_keys( ValidationRule::PRESETS ), array_keys( $presets ) );

		foreach ( $presets as $id => $samples ) {
			foreach ( array( 'valid', 'invalid' ) as $kind ) {
				foreach ( $samples[ $kind ] as $value ) {
					self::assertSame( 'valid' === $kind, ValidationRule::matches( ValidationRule::PRESETS[ $id ], $value ), "$id: $value" );
				}
			}
		}
	}

	/**
	 * A value that takes too many steps to check is refused.
	 */
	public function test_slow_pattern(): void {
		self::assertFalse( ValidationRule::matches( '(a+)+', str_repeat( 'a', 1000 ) . '!' ) );
	}
}

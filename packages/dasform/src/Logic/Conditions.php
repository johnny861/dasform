<?php
/**
 * Conditional logic.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Logic;

/**
 * Decides whether conditions show or hide something. Mirrors blocks/logic/conditions.mjs.
 */
final class Conditions {

	/**
	 * Whether the item is visible.
	 *
	 * @param array<mixed>         $conditions Conditions, as saved by the editor.
	 * @param array<string, mixed> $values     Values of every field, keyed by name.
	 */
	public static function visible( array $conditions, array $values ): bool {
		$results = array();

		foreach ( is_array( $conditions['rules'] ?? null ) ? $conditions['rules'] : array() as $rule ) {
			$result = is_array( $rule ) && array_key_exists( (string) ( $rule['field'] ?? '' ), $values )
				? self::test( (string) ( $rule['operator'] ?? '' ), Values::parts( $values[ (string) $rule['field'] ] ), trim( (string) ( $rule['value'] ?? '' ) ) )
				: null;

			if ( null !== $result ) {
				$results[] = $result;
			}
		}

		if ( array() === $results ) {
			return true;
		}

		$matched = 'any' === ( $conditions['match'] ?? 'all' ) ? in_array( true, $results, true ) : ! in_array( false, $results, true );

		return 'hide' === ( $conditions['action'] ?? 'show' ) ? ! $matched : $matched;
	}

	/**
	 * Tests one rule.
	 *
	 * @param string       $operator Operator.
	 * @param list<string> $parts    Filled-in parts of the field's value.
	 * @param string       $expected Value to compare with.
	 * @return bool|null Null for an unknown operator.
	 */
	private static function test( string $operator, array $parts, string $expected ): ?bool {
		$expected = mb_strtolower( $expected );
		$parts    = array_map( 'mb_strtolower', $parts );
		$some     = static fn ( callable $check ): bool => array() !== array_filter( $parts, $check );

		return match ( $operator ) {
			'is'           => array() === $parts ? '' === $expected : in_array( $expected, $parts, true ),
			'is_not'       => array() === $parts ? '' !== $expected : ! in_array( $expected, $parts, true ),
			'contains'     => '' !== $expected && $some( static fn ( string $part ): bool => str_contains( $part, $expected ) ),
			'not_contains' => '' === $expected || ! $some( static fn ( string $part ): bool => str_contains( $part, $expected ) ),
			'starts_with'  => '' !== $expected && $some( static fn ( string $part ): bool => str_starts_with( $part, $expected ) ),
			'ends_with'    => '' !== $expected && $some( static fn ( string $part ): bool => str_ends_with( $part, $expected ) ),
			'gt'           => self::compare( $parts, $expected, static fn ( float $a, float $b ): bool => $a > $b ),
			'gte'          => self::compare( $parts, $expected, static fn ( float $a, float $b ): bool => $a >= $b ),
			'lt'           => self::compare( $parts, $expected, static fn ( float $a, float $b ): bool => $a < $b ),
			'lte'          => self::compare( $parts, $expected, static fn ( float $a, float $b ): bool => $a <= $b ),
			'empty'        => array() === $parts,
			'not_empty'    => array() !== $parts,
			default        => null,
		};
	}

	/**
	 * Compares the first part with a number.
	 *
	 * @param list<string>                 $parts    Filled-in parts.
	 * @param string                       $expected Value to compare with.
	 * @param callable(float, float): bool $check    Comparison.
	 */
	private static function compare( array $parts, string $expected, callable $check ): bool {
		$actual = Values::number( $parts[0] ?? '' );
		$limit  = Values::number( $expected );

		return null !== $actual && null !== $limit && $check( $actual, $limit );
	}
}

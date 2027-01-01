<?php
/**
 * Value helpers for form logic.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Logic;

/**
 * Reads submitted values as lists and numbers. Mirrors blocks/logic/values.mjs.
 */
final class Values {

	/**
	 * Returns the parts of a value that are filled in.
	 *
	 * @param mixed $value Value.
	 * @return list<string>
	 */
	public static function parts( mixed $value ): array {
		$parts = array_map( static fn ( mixed $part ): string => is_scalar( $part ) ? trim( (string) $part ) : '', array_values( (array) $value ) );

		return array_values( array_filter( $parts, static fn ( string $part ): bool => '' !== $part ) );
	}

	/**
	 * Reads text as a number.
	 *
	 * @param string $text Text.
	 */
	public static function number( string $text ): ?float {
		return 1 === preg_match( '/^[+-]?(\d+\.?\d*|\.\d+)(e[+-]?\d+)?$/iD', $text ) && is_finite( (float) $text ) ? (float) $text : null;
	}

	/**
	 * Rounds half away from zero, the same way in PHP and JavaScript.
	 * The nudge makes 1.005, stored as 1.00499…, round to 1.01.
	 *
	 * @param float $number   Number.
	 * @param int   $decimals Decimal places.
	 */
	public static function round( float $number, int $decimals ): float {
		$scale = 10 ** max( 0, min( 6, $decimals ) );

		return ( $number < 0 ? -1 : 1 ) * floor( abs( $number ) * $scale * ( 1 + 1e-15 ) + 0.5 ) / $scale;
	}
}

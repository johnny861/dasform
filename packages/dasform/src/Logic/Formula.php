<?php
/**
 * Calculation formulas.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Logic;

use DivisionByZeroError;
use InvalidArgumentException;

/**
 * Parses and evaluates a formula. Nothing is run as code. Mirrors blocks/logic/formula.mjs.
 *
 * Grammar: sum = product (("+" | "-") product)*; product = unary (("*" | "/") unary)*; unary = "-" unary | primary;
 * primary = number | "{" field "}" | name "(" sum ("," sum)* ")" | "(" sum ")".
 */
final class Formula {

	private const MAX_LENGTH = 1000;
	private const MAX_RESULT = 1e15;

	/**
	 * Tokens.
	 *
	 * @var list<string>
	 */
	private array $tokens = array();

	/**
	 * Index of the next token.
	 *
	 * @var int
	 */
	private int $position = 0;

	/**
	 * Creates a parser.
	 *
	 * @param string               $formula Formula.
	 * @param array<string, mixed> $values  Values keyed by field name.
	 * @throws InvalidArgumentException When the formula has characters that are not allowed.
	 */
	private function __construct( string $formula, private readonly array $values ) {
		$found = preg_match_all( '/\s*(\{[a-z0-9_]+\}|\d+\.?\d*|\.\d+|[a-z]+|[-+*\/(),])\s*/', $formula, $matches );

		if ( ! $found || strlen( $formula ) > self::MAX_LENGTH || implode( '', $matches[0] ) !== $formula ) {
			throw new InvalidArgumentException( 'Invalid formula.' );
		}

		$this->tokens = $matches[1];
	}

	/**
	 * Evaluates a formula.
	 *
	 * @param string               $formula  Formula.
	 * @param array<string, mixed> $values   Values keyed by field name.
	 * @param int                  $decimals Decimal places of the result.
	 * @return string Result, or '' when there is none.
	 */
	public static function evaluate( string $formula, array $values, int $decimals ): string {
		try {
			$parser = new self( $formula, $values );
			$result = $parser->sum();

			if ( count( $parser->tokens ) !== $parser->position ) {
				return '';
			}
		} catch ( InvalidArgumentException | DivisionByZeroError ) {
			return '';
		}

		$decimals = max( 0, min( 6, $decimals ) );

		if ( ! is_finite( $result ) || abs( $result ) >= self::MAX_RESULT ) {
			return '';
		}

		$rounded = Values::round( $result, $decimals );

		return number_format( 0.0 === abs( $rounded ) ? 0.0 : $rounded, $decimals, '.', '' );
	}

	/**
	 * Reads the next token when it is one of those given.
	 *
	 * @param string ...$options Tokens to accept.
	 */
	private function accept( string ...$options ): ?string {
		$token = $this->tokens[ $this->position ] ?? null;

		if ( null === $token || ! in_array( $token, $options, true ) ) {
			return null;
		}

		++$this->position;

		return $token;
	}

	/**
	 * Requires a token.
	 *
	 * @param string $token Token.
	 * @throws InvalidArgumentException When something else comes next.
	 */
	private function expect( string $token ): void {
		if ( null === $this->accept( $token ) ) {
			throw new InvalidArgumentException( 'Unexpected token.' );
		}
	}

	/**
	 * Parses additions and subtractions.
	 */
	private function sum(): float {
		$result   = $this->product();
		$operator = $this->accept( '+', '-' );

		while ( null !== $operator ) {
			$right    = $this->product();
			$result   = '+' === $operator ? $result + $right : $result - $right;
			$operator = $this->accept( '+', '-' );
		}

		return $result;
	}

	/**
	 * Parses multiplications and divisions.
	 */
	private function product(): float {
		$result   = $this->unary();
		$operator = $this->accept( '*', '/' );

		while ( null !== $operator ) {
			$right    = $this->unary();
			$result   = '*' === $operator ? $result * $right : $result / $right;
			$operator = $this->accept( '*', '/' );
		}

		return $result;
	}

	/**
	 * Parses a sign.
	 */
	private function unary(): float {
		return null === $this->accept( '-' ) ? $this->primary() : -$this->unary();
	}

	/**
	 * Parses a number, field, function or group.
	 *
	 * @throws InvalidArgumentException When nothing valid comes next.
	 */
	private function primary(): float {
		if ( null !== $this->accept( '(' ) ) {
			$result = $this->sum();
			$this->expect( ')' );

			return $result;
		}

		$token = $this->tokens[ $this->position ] ?? '';
		++$this->position;

		if ( '{' === ( $token[0] ?? '' ) ) {
			return $this->field( substr( $token, 1, -1 ) );
		}

		if ( 1 === preg_match( '/^[a-z]/', $token ) ) {
			return $this->call( $token );
		}

		if ( 1 !== preg_match( '/^[\d.]/', $token ) ) {
			throw new InvalidArgumentException( 'Unexpected token.' );
		}

		return (float) $token;
	}

	/**
	 * Adds up the numeric parts of a field.
	 *
	 * @param string $name Field name.
	 * @throws InvalidArgumentException When there is no such field.
	 */
	private function field( string $name ): float {
		if ( ! array_key_exists( $name, $this->values ) ) {
			throw new InvalidArgumentException( 'Unknown field.' );
		}

		$total = 0.0;
		foreach ( Values::parts( $this->values[ $name ] ) as $part ) {
			$total += Values::number( $part ) ?? 0.0;
		}

		return $total;
	}

	/**
	 * Parses a function's arguments and calls it.
	 *
	 * @param string $name Function name.
	 * @throws InvalidArgumentException When the function or its arguments are wrong.
	 */
	private function call( string $name ): float {
		$this->expect( '(' );
		$arguments = array( $this->sum() );

		while ( null !== $this->accept( ',' ) ) {
			$arguments[] = $this->sum();
		}

		$this->expect( ')' );
		$count = count( $arguments );

		return match ( true ) {
			'min' === $name                 => min( $arguments ),
			'max' === $name                 => max( $arguments ),
			'abs' === $name && 1 === $count => abs( $arguments[0] ),
			'round' === $name && $count < 3 => Values::round( $arguments[0], (int) ( $arguments[1] ?? 0 ) ),
			default                         => throw new InvalidArgumentException( 'Unknown function.' ),
		};
	}
}

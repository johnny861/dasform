import { parts, round, toNumber } from './values.mjs';

const TOKEN = /\s*(\{[a-z0-9_]+\}|\d+\.?\d*|\.\d+|[a-z]+|[-+*/(),])\s*/y;
const MAX_LENGTH = 1000;
const MAX_RESULT = 1e15;

const functions = {
	min: ( ...args ) => Math.min( ...args ),
	max: ( ...args ) => Math.max( ...args ),
	abs: ( ...args ) => ( args.length === 1 ? Math.abs( args[ 0 ] ) : NaN ),
	round: ( ...args ) =>
		args.length < 3 ? round( args[ 0 ], args[ 1 ] ?? 0 ) : NaN,
};

function tokenize( formula ) {
	const tokens = [];
	TOKEN.lastIndex = 0;
	while ( TOKEN.lastIndex < formula.length ) {
		const match = TOKEN.exec( formula );
		if ( ! match ) {
			throw new SyntaxError( 'Invalid formula.' );
		}
		tokens.push( match[ 1 ] );
	}
	return tokens;
}

function parse( tokens, values ) {
	let position = 0;

	const accept = ( ...options ) =>
		options.includes( tokens[ position ] )
			? tokens[ position++ ]
			: undefined;
	const expect = ( token ) => {
		if ( ! accept( token ) ) {
			throw new SyntaxError( 'Unexpected token.' );
		}
	};

	function sum() {
		let result = product();
		let operator;
		while ( ( operator = accept( '+', '-' ) ) ) {
			const right = product();
			result = operator === '+' ? result + right : result - right;
		}
		return result;
	}

	function product() {
		let result = unary();
		let operator;
		while ( ( operator = accept( '*', '/' ) ) ) {
			const right = unary();
			if ( operator === '/' && right === 0 ) {
				throw new RangeError( 'Division by zero.' );
			}
			result = operator === '*' ? result * right : result / right;
		}
		return result;
	}

	function unary() {
		return accept( '-' ) ? -unary() : primary();
	}

	function primary() {
		if ( accept( '(' ) ) {
			const result = sum();
			expect( ')' );
			return result;
		}

		const token = tokens[ position++ ] ?? '';

		if ( token.startsWith( '{' ) ) {
			const name = token.slice( 1, -1 );
			if ( ! Object.hasOwn( values, name ) ) {
				throw new SyntaxError( 'Unknown field.' );
			}
			return parts( values[ name ] ).reduce(
				( total, part ) => total + ( toNumber( part ) ?? 0 ),
				0
			);
		}

		if ( Object.hasOwn( functions, token ) ) {
			expect( '(' );
			const args = [ sum() ];
			while ( accept( ',' ) ) {
				args.push( sum() );
			}
			expect( ')' );
			return functions[ token ]( ...args );
		}

		if ( ! /^[\d.]/.test( token ) ) {
			throw new SyntaxError( 'Unexpected token.' );
		}
		return Number( token );
	}

	const result = sum();
	if ( position !== tokens.length ) {
		throw new SyntaxError( 'Unexpected token.' );
	}
	return result;
}

/**
 * Evaluates a formula. Nothing is run as code. Mirrors src/Logic/Formula.php.
 *
 * @param {string} formula  Formula.
 * @param {Object} values   Values keyed by field name.
 * @param {number} decimals Decimal places of the result.
 * @return {string} Result, or '' when there is none.
 */
export function evaluate( formula, values, decimals ) {
	let result;
	try {
		result =
			formula.length > MAX_LENGTH
				? NaN
				: parse( tokenize( formula ), values );
	} catch {
		return '';
	}

	if ( ! Number.isFinite( result ) || Math.abs( result ) >= MAX_RESULT ) {
		return '';
	}

	const places = Math.max( 0, Math.min( 6, Math.trunc( decimals ) ) );
	// Adding 0 turns -0 into 0.
	return ( round( result, places ) + 0 ).toFixed( places );
}

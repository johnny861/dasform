/**
 * Returns the parts of a value that are filled in.
 *
 * @param {string|string[]|Object|undefined} value Value.
 * @return {string[]} Parts.
 */
export function parts( value ) {
	const list =
		value !== null && typeof value === 'object'
			? Object.values( value )
			: [ value ?? '' ];
	return list
		.map( ( part ) => String( part ).trim() )
		.filter( ( part ) => part !== '' );
}

/**
 * Reads text as a number.
 *
 * @param {string} text Text.
 * @return {number|null} Number.
 */
export function toNumber( text ) {
	const number = Number( text );
	return /^[+-]?(\d+\.?\d*|\.\d+)(e[+-]?\d+)?$/i.test( text ) &&
		Number.isFinite( number )
		? number
		: null;
}

/**
 * Rounds half away from zero, the same way in PHP and JavaScript.
 * The nudge makes 1.005, stored as 1.00499…, round to 1.01.
 *
 * @param {number} number   Number.
 * @param {number} decimals Decimal places.
 * @return {number} Rounded number.
 */
export function round( number, decimals ) {
	const scale = 10 ** Math.max( 0, Math.min( 6, Math.trunc( decimals ) ) );
	return (
		( ( number < 0 ? -1 : 1 ) *
			Math.floor( Math.abs( number ) * scale * ( 1 + 1e-15 ) + 0.5 ) ) /
		scale
	);
}

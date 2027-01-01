import { parts as toParts, toNumber } from './values.mjs';

const compare = ( check ) => ( parts, expected ) => {
	const actual = toNumber( parts[ 0 ] ?? '' );
	const limit = toNumber( expected );
	return actual !== null && limit !== null && check( actual, limit );
};

const is = ( parts, expected ) =>
	parts.length ? parts.includes( expected ) : expected === '';
const contains = ( parts, expected ) =>
	expected !== '' && parts.some( ( part ) => part.includes( expected ) );

const operators = {
	is,
	is_not: ( ...args ) => ! is( ...args ),
	contains,
	not_contains: ( ...args ) => ! contains( ...args ),
	starts_with: ( parts, expected ) =>
		expected !== '' &&
		parts.some( ( part ) => part.startsWith( expected ) ),
	ends_with: ( parts, expected ) =>
		expected !== '' && parts.some( ( part ) => part.endsWith( expected ) ),
	gt: compare( ( a, b ) => a > b ),
	gte: compare( ( a, b ) => a >= b ),
	lt: compare( ( a, b ) => a < b ),
	lte: compare( ( a, b ) => a <= b ),
	empty: ( parts ) => parts.length === 0,
	not_empty: ( parts ) => parts.length > 0,
};

/**
 * Whether conditions leave an item visible. Mirrors src/Logic/Conditions.php.
 *
 * @param {Object} conditions Conditions, as saved by the editor.
 * @param {Object} values     Values of every field, keyed by name.
 * @return {boolean} Visible.
 */
export function isVisible( conditions, values ) {
	const rules = Array.isArray( conditions?.rules ) ? conditions.rules : [];
	const results = rules
		.filter(
			( rule ) =>
				Object.hasOwn( values, rule?.field ?? '' ) &&
				Object.hasOwn( operators, rule.operator ?? '' )
		)
		.map( ( rule ) =>
			operators[ rule.operator ](
				toParts( values[ rule.field ] ).map( ( part ) =>
					part.toLowerCase()
				),
				String( rule.value ?? '' )
					.trim()
					.toLowerCase()
			)
		);

	if ( ! results.length ) {
		return true;
	}

	const matched =
		conditions.match === 'any'
			? results.includes( true )
			: ! results.includes( false );
	return conditions.action === 'hide' ? ! matched : matched;
}

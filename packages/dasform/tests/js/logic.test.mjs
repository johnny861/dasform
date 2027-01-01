import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { isVisible } from '../../blocks/logic/conditions.mjs';
import { computeState } from '../../blocks/logic/form-state.mjs';
import { evaluate } from '../../blocks/logic/formula.mjs';
import { compile, matches } from '../../blocks/logic/rule.mjs';

const fixtures = JSON.parse(
	readFileSync( new URL( '../fixtures/logic.json', import.meta.url ), 'utf8' )
);

for ( const { name, conditions, values, visible } of fixtures.conditions ) {
	test( `condition: ${ name }`, () =>
		assert.equal( isVisible( conditions, values ), visible ) );
}

for ( const { formula, decimals, result } of fixtures.formulas.cases ) {
	test( `formula: ${ formula }`, () =>
		assert.equal(
			evaluate( formula, fixtures.formulas.values, decimals ),
			result
		) );
}

for ( const { name, schema, input, ...expected } of fixtures.states ) {
	test( `state: ${ name }`, () => {
		const state = computeState( schema, input );
		if ( expected.visible ) {
			assert.deepEqual( state, expected );
		}
	} );
}

for ( const { pattern, value, matches: expected } of fixtures.patterns
	.custom ) {
	test( `pattern: ${ pattern } on ${ value }`, () =>
		assert.equal( matches( pattern, value ), expected ) );
}

// The presets are defined in PHP only, so read them from there.
const source = readFileSync(
	new URL( '../../src/Fields/ValidationRule.php', import.meta.url ),
	'utf8'
);

for ( const [ id, { valid, invalid } ] of Object.entries(
	fixtures.patterns.presets
) ) {
	test( `preset: ${ id }`, () => {
		const pattern = source
			.match( new RegExp( `'${ id }' +=> '((?:\\\\.|[^'])+)',` ) )[ 1 ]
			.replaceAll( "\\'", "'" );
		assert.ok( compile( pattern ) );
		valid.forEach( ( value ) =>
			assert.ok( matches( pattern, value ), value )
		);
		invalid.forEach( ( value ) =>
			assert.ok( ! matches( pattern, value ), value )
		);
	} );
}

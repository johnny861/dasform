import { isVisible } from './conditions.mjs';
import { evaluate } from './formula.mjs';

function computeValues( fields, input, visible, previous ) {
	const values = {};

	for ( const { name, type } of fields ) {
		const source = type === 'calculation' ? previous : input;
		values[ name ] = visible[ name ] ? ( source[ name ] ?? '' ) : '';
	}

	for ( const { name, type, formula, decimals } of fields ) {
		if ( type === 'calculation' && visible[ name ] ) {
			values[ name ] = evaluate( formula ?? '', values, decimals ?? 2 );
		}
	}

	return values;
}

/**
 * Works out what is visible and what calculations give. Mirrors src/Logic/FormState.php.
 *
 * @param {{fields: Object[], steps: Object[]}} schema Form logic.
 * @param {Object}                              input  Values keyed by field name.
 * @return {{visible: Object, steps: boolean[], values: Object}} State.
 */
export function computeState( { fields, steps: stepList }, input ) {
	let visible = Object.fromEntries(
		fields.map( ( { name } ) => [ name, true ] )
	);
	let steps = stepList.map( () => true );
	let values = {};
	let passes = fields.length + steps.length + 2;

	while ( passes-- > 0 ) {
		const before = JSON.stringify( [ visible, steps, values ] );
		values = computeValues( fields, input, visible, values );
		const current = values;
		steps = stepList.map( ( step ) =>
			isVisible( step.conditions, current )
		);
		const shown = steps;
		visible = Object.fromEntries(
			fields.map( ( { name, step, conditions } ) => [
				name,
				( shown[ step ] ?? true ) && isVisible( conditions, current ),
			] )
		);

		if ( JSON.stringify( [ visible, steps, values ] ) === before ) {
			break;
		}
	}

	return {
		visible,
		steps,
		values: computeValues( fields, input, visible, values ),
	};
}

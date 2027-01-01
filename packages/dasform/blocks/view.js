import * as interactivity from '@wordpress/interactivity';
import { computeState } from './logic/form-state.mjs';
import { matches } from './logic/rule.mjs';
import { parts } from './logic/values.mjs';

const { store, getContext, getElement } = interactivity;

// WordPress 6.8 added withSyncEvent and expects it on handlers that call preventDefault().
// Reflect.get stops webpack from turning this into a named import, which fails on 6.7.
const syncEvent =
	Reflect.get( interactivity, 'withSyncEvent' ) ?? ( ( handler ) => handler );

const REQUIRED_ADDRESS_PARTS = [ 'line1', 'city', 'postcode' ];

// All shared state lives in one object. On WordPress 6.7, assigning to an inherited context
// property from inside a step changes a local copy instead.
const getForm = () => getContext().form;

const formOf = ( element ) => element.closest( '.dasform-form' );
const fieldElement = ( form, name ) =>
	form.querySelector( `[data-field="${ name }"]` );

/**
 * Reads every value from the page.
 *
 * @param {HTMLFormElement} form   Form element.
 * @param {Object[]}        fields Field logic.
 * @return {Object} Values keyed by field name.
 */
function readValues( form, fields ) {
	const data = new FormData( form );
	const values = {};

	for ( const { name, type } of fields ) {
		const key = `dasform[${ name }]`;

		if ( type === 'checkbox' ) {
			values[ name ] = data.getAll( `${ key }[]` );
		} else if ( type === 'address' ) {
			values[ name ] = Object.fromEntries(
				[ ...data.keys() ]
					.filter( ( entry ) => entry.startsWith( `${ key }[` ) )
					.map( ( entry ) => [
						entry.slice( key.length + 1, -1 ),
						data.get( entry ),
					] )
			);
		} else {
			values[ name ] = data.get( key ) ?? '';
		}
	}

	return values;
}

function refresh( context, form ) {
	const { schema } = context;
	const state = computeState( schema, readValues( form, schema.fields ) );
	context.values = state.values;
	context.visible = state.visible;
	context.steps = state.steps;
}

/**
 * Checks one field. The server checks everything again.
 *
 * @param {Object}          context Form context.
 * @param {HTMLFormElement} form    Form element.
 * @param {Object}          field   Field logic.
 * @return {string} Message, or '' when valid.
 */
function validate( context, form, field ) {
	const element = fieldElement( form, field.name );

	if ( ! element || ! context.visible[ field.name ] ) {
		return '';
	}

	const value = context.values[ field.name ];

	if ( field.required && field.type === 'address' ) {
		if (
			REQUIRED_ADDRESS_PARTS.some(
				( part ) => ! String( value?.[ part ] ?? '' ).trim()
			)
		) {
			return context.strings.address;
		}
	} else if ( field.required && ! parts( value ).length ) {
		// A browser reports text it cannot read, such as a half-typed date, as an empty value.
		const unreadable = element.querySelector( ':invalid' );
		return unreadable?.validity.badInput
			? unreadable.validationMessage
			: context.strings.required;
	}

	const invalid = element.querySelector( ':invalid' );
	if ( invalid ) {
		return invalid.validationMessage;
	}

	const text = typeof value === 'string' ? value.trim() : '';
	return field.rule && text && ! matches( field.rule.pattern, text )
		? field.rule.message
		: '';
}

/**
 * Checks fields and shows their messages.
 *
 * @param {Object}          context Form context.
 * @param {HTMLFormElement} form    Form element.
 * @param {Object[]}        fields  Fields to check.
 * @return {boolean} Whether all are valid.
 */
function validateAll( context, form, fields ) {
	const errors = {};
	for ( const field of fields ) {
		const message = validate( context, form, field );
		if ( message ) {
			errors[ field.name ] = message;
		}
	}
	showErrors( context, form, errors );
	return ! Object.keys( errors ).length;
}

function showErrors( context, form, errors ) {
	context.errors = errors;
	const first = context.schema.fields.find( ( { name } ) => errors[ name ] );

	if ( ! first ) {
		return;
	}
	if ( first.step !== null ) {
		context.step = first.step;
	}
	// Wait until the step is visible, because hidden inputs cannot take focus.
	setTimeout( () =>
		fieldElement( form, first.name )
			?.querySelector( 'input, select, textarea' )
			?.focus()
	);
}

function move( context, form, direction ) {
	let index = context.step + direction;
	while ( index in context.steps && ! context.steps[ index ] ) {
		index += direction;
	}
	if ( index in context.steps ) {
		context.step = index;
		context.message = '';
		setTimeout( () =>
			form.querySelector( '.dasform-step:not([hidden])' )?.focus()
		);
	}
}

const isLast = ( { steps, step } ) =>
	! steps.slice( step + 1 ).includes( true );

function goNext( context, form ) {
	refresh( context, form );
	const fields = context.schema.fields.filter(
		( { step } ) => step === context.step || step === null
	);
	if ( validateAll( context, form, fields ) ) {
		move( context, form, 1 );
	}
}

store( 'dasform', {
	state: {
		get isFieldHidden() {
			const { form, field } = getContext();
			return form.visible[ field ] === false;
		},
		get fieldError() {
			const { form, field } = getContext();
			return form.errors[ field ] ?? '';
		},
		get calculation() {
			const { form, field } = getContext();
			return form.values[ field ] ?? '';
		},
		get isStepHidden() {
			const { form, stepIndex } = getContext();
			return form.step !== stepIndex;
		},
		get isFirstStep() {
			const { steps, step } = getForm();
			return ! steps.slice( 0, step ).includes( true );
		},
		get isLastStep() {
			return isLast( getForm() );
		},
		get progress() {
			const { steps, step, strings } = getForm();
			const count = ( list ) => list.filter( Boolean ).length;
			return strings.progress
				.replace( '%1$d', count( steps.slice( 0, step + 1 ) ) )
				.replace( '%2$d', count( steps ) );
		},
	},
	actions: {
		input() {
			const { form: context, field: fieldName } = getContext();
			const form = formOf( getElement().ref );
			refresh( context, form );

			// Clear an error as soon as it is fixed, but do not add one while someone is typing.
			if ( context.errors[ fieldName ] ) {
				const field = context.schema.fields.find(
					( { name } ) => name === fieldName
				);
				context.errors = {
					...context.errors,
					[ fieldName ]: validate( context, form, field ),
				};
			}
		},
		check( event ) {
			const { ref } = getElement();
			const wrapper = ref.closest( '.dasform-field' );

			// Moving between the inputs of one field is not leaving it.
			if ( wrapper.contains( event.relatedTarget ) ) {
				return;
			}

			const { form: context, field: fieldName } = getContext();
			const form = formOf( ref );
			const field = context.schema.fields.find(
				( { name } ) => name === fieldName
			);
			const empty = ! parts( readValues( form, [ field ] )[ field.name ] )
				.length;
			refresh( context, form );

			// Tabbing past an empty field is not a mistake yet.
			if ( ! empty || context.errors[ fieldName ] ) {
				context.errors = {
					...context.errors,
					[ fieldName ]: validate( context, form, field ),
				};
			}
		},
		next() {
			goNext( getForm(), formOf( getElement().ref ) );
		},
		back() {
			move( getForm(), formOf( getElement().ref ), -1 );
		},
		submit: syncEvent( function* ( event ) {
			event.preventDefault();
			const context = getForm();

			if ( context.busy ) {
				return;
			}

			const { ref: form } = getElement();

			if ( ! isLast( context ) ) {
				goNext( context, form );
				return;
			}

			refresh( context, form );
			if ( ! validateAll( context, form, context.schema.fields ) ) {
				context.message = context.strings.invalid;
				return;
			}

			context.busy = true;
			context.message = '';

			try {
				const body = new FormData( form );
				body.append( 'source_url', window.location.href );
				const response = yield fetch( context.endpoint, {
					method: 'POST',
					body,
				} );
				const result = yield response.json();

				if ( ! response.ok ) {
					context.message = result.message || context.strings.network;
					showErrors( context, form, result.data?.errors ?? {} );
					form.dispatchEvent(
						new CustomEvent( 'dasform:refused', { bubbles: true } )
					);
				} else if ( result.redirect ) {
					window.location.assign( result.redirect );
				} else {
					const confirmation = form.parentElement.querySelector(
						'.dasform-confirmation'
					);
					// The server returns this HTML already sanitized.
					confirmation.innerHTML = result.message;
					context.done = true;
					setTimeout( () => confirmation.focus() );
				}
			} catch {
				context.message = context.strings.network;
			} finally {
				context.busy = false;
			}
		} ),
	},
	callbacks: {
		init() {
			const { ref: form } = getElement();
			// Messages are shown next to each field instead of in browser bubbles.
			form.noValidate = true;
			refresh( getForm(), form );
		},
		markInvalid() {
			const { form, field } = getContext();
			const invalid = Boolean( form.errors[ field ] );
			getElement()
				.ref.querySelectorAll( 'input, select, textarea' )
				.forEach( ( input ) =>
					input.setAttribute( 'aria-invalid', String( invalid ) )
				);
		},
	},
} );

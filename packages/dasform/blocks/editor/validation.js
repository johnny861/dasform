import {
	PanelBody,
	SelectControl,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { compile } from '../logic/rule.mjs';

const US_PHONE = {
	value: 'phone_us',
	label: __( 'Phone number, US or Canada', 'dasform' ),
};
const INTERNATIONAL_PHONE = {
	value: 'phone_international',
	label: __( 'Phone number with country code', 'dasform' ),
};
const CUSTOM = {
	value: 'custom',
	label: __( 'Regular expression (advanced)', 'dasform' ),
};

// The patterns are in src/Fields/ValidationRule.php.
const RULES = {
	text: [
		{ value: '', label: __( 'None', 'dasform' ) },
		{ value: 'email', label: __( 'Email address', 'dasform' ) },
		{ value: 'phone', label: __( 'Phone number, any format', 'dasform' ) },
		US_PHONE,
		INTERNATIONAL_PHONE,
		CUSTOM,
	],
	email: [
		{ value: '', label: __( 'Any email address', 'dasform' ) },
		CUSTOM,
	],
	phone: [
		{ value: '', label: __( 'Any format', 'dasform' ) },
		US_PHONE,
		INTERNATIONAL_PHONE,
		CUSTOM,
	],
};

function PatternControls( { pattern, onChange } ) {
	const [ sample, setSample ] = useState( '' );
	const expression = compile( pattern );
	let result = '';

	if ( ! expression ) {
		result = __(
			'This expression has an error, so the form accepts every answer.',
			'dasform'
		);
	} else if ( pattern && sample ) {
		result = expression.test( sample )
			? __( 'The sample is accepted.', 'dasform' )
			: __( 'The sample is refused.', 'dasform' );
	}

	return (
		<>
			<TextareaControl
				className="dasform-pattern"
				label={ __( 'Regular expression', 'dasform' ) }
				help={ sprintf(
					/* translators: 1: regular expression. 2: answer it accepts. */
					__(
						'JavaScript syntax, without slashes around it. The whole answer has to match. For example, %1$s accepts %2$s.',
						'dasform'
					),
					'[A-Z]{2}[0-9]{4}',
					'AB1234'
				) }
				rows={ 2 }
				spellCheck={ false }
				value={ pattern }
				// A line break would become part of the expression.
				onChange={ ( value ) =>
					onChange( value.replace( /[\r\n]/g, '' ) )
				}
			/>
			<TextControl
				label={ __( 'Try a sample answer', 'dasform' ) }
				value={ sample }
				onChange={ setSample }
			/>
			<p role="status">{ result }</p>
		</>
	);
}

/**
 * Settings panel for the format of an answer.
 *
 * @param {Object}                       props
 * @param {string}                       props.type       Field type ID.
 * @param {Object}                       props.validation Rule.
 * @param {(validation: Object) => void} props.onChange   Receives the new rule.
 */
export function ValidationPanel( { type, validation, onChange } ) {
	const update = ( changes ) => onChange( { ...validation, ...changes } );

	return (
		<PanelBody
			title={ __( 'Validation', 'dasform' ) }
			initialOpen={ Boolean( validation.type ) }
		>
			<SelectControl
				label={ __( 'Expected format', 'dasform' ) }
				value={ validation.type ?? '' }
				options={ RULES[ type ] ?? RULES.text }
				onChange={ ( value ) => update( { type: value } ) }
			/>
			{ validation.type === 'custom' && (
				<PatternControls
					pattern={ validation.pattern ?? '' }
					onChange={ ( pattern ) => update( { pattern } ) }
				/>
			) }
			{ validation.type && (
				<TextControl
					label={ __( 'Error message', 'dasform' ) }
					help={ __(
						'Leave empty for the standard message.',
						'dasform'
					) }
					value={ validation.message ?? '' }
					onChange={ ( message ) => update( { message } ) }
				/>
			) }
		</PanelBody>
	);
}

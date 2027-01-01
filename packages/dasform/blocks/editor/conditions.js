import {
	Button,
	PanelBody,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { useFormFields } from './use-form';

const OPERATORS = [
	{ value: 'is', label: __( 'is', 'dasform' ) },
	{ value: 'is_not', label: __( 'is not', 'dasform' ) },
	{ value: 'contains', label: __( 'contains', 'dasform' ) },
	{ value: 'not_contains', label: __( 'does not contain', 'dasform' ) },
	{ value: 'starts_with', label: __( 'starts with', 'dasform' ) },
	{ value: 'ends_with', label: __( 'ends with', 'dasform' ) },
	{ value: 'gt', label: __( 'is more than', 'dasform' ) },
	{ value: 'gte', label: __( 'is at least', 'dasform' ) },
	{ value: 'lt', label: __( 'is less than', 'dasform' ) },
	{ value: 'lte', label: __( 'is at most', 'dasform' ) },
	{ value: 'empty', label: __( 'is empty', 'dasform' ) },
	{ value: 'not_empty', label: __( 'is filled in', 'dasform' ) },
];

function RuleValue( { field, rule, onChange } ) {
	if ( [ 'empty', 'not_empty' ].includes( rule.operator ) ) {
		return null;
	}

	const props = {
		label: __( 'Value', 'dasform' ),
		value: rule.value,
		onChange: ( value ) => onChange( { ...rule, value } ),
	};

	return field?.options.length &&
		[ 'is', 'is_not' ].includes( rule.operator ) ? (
		<SelectControl
			{ ...props }
			options={ [
				{ value: '', label: __( 'Choose…', 'dasform' ) },
				...field.options.map( ( { label, value } ) => ( {
					label: label || value,
					value: value || label,
				} ) ),
			] }
		/>
	) : (
		<TextControl { ...props } />
	);
}

/**
 * Settings for showing or hiding something based on answers.
 *
 * @param {Object}                       props
 * @param {string[]}                     props.actions    Labels for the two actions.
 * @param {Object}                       props.conditions Conditions.
 * @param {string}                       props.exclude    Name of the field being edited, which cannot depend on itself.
 * @param {string}                       props.label      Label of the toggle.
 * @param {(conditions: Object) => void} props.onChange   Receives the new conditions.
 */
export function ConditionsControls( {
	actions = [ __( 'Show', 'dasform' ), __( 'Hide', 'dasform' ) ],
	conditions,
	exclude,
	label,
	onChange,
} ) {
	const fields = useFormFields().filter( ( { name } ) => name !== exclude );
	const rules = conditions.rules ?? [];
	const enabled = rules.length > 0;
	const setRules = ( next ) =>
		onChange(
			next.length
				? { action: 'show', match: 'all', ...conditions, rules: next }
				: {}
		);
	const newRule = () => ( {
		field: fields[ 0 ]?.name ?? '',
		operator: 'is',
		value: '',
	} );

	return (
		<>
			<ToggleControl
				label={
					label ?? __( 'Show or hide based on answers', 'dasform' )
				}
				checked={ enabled }
				disabled={ ! enabled && ! fields.length }
				onChange={ ( on ) => setRules( on ? [ newRule() ] : [] ) }
			/>
			{ enabled && (
				<>
					<SelectControl
						label={ __( 'Action', 'dasform' ) }
						value={ conditions.action }
						options={ [
							{ value: 'show', label: actions[ 0 ] },
							{ value: 'hide', label: actions[ 1 ] },
						] }
						onChange={ ( action ) =>
							onChange( { ...conditions, action } )
						}
					/>
					<SelectControl
						label={ __( 'When', 'dasform' ) }
						value={ conditions.match }
						options={ [
							{
								value: 'all',
								label: __( 'All rules match', 'dasform' ),
							},
							{
								value: 'any',
								label: __( 'Any rule matches', 'dasform' ),
							},
						] }
						onChange={ ( match ) =>
							onChange( { ...conditions, match } )
						}
					/>
					{ rules.map( ( rule, index ) => {
						const update = ( next ) =>
							setRules( rules.with( index, next ) );
						const known = fields.some(
							( { name } ) => name === rule.field
						);

						return (
							<fieldset key={ index } className="dasform-rule">
								<SelectControl
									label={ __( 'Field', 'dasform' ) }
									value={ rule.field }
									options={ [
										...( known
											? []
											: [
													{
														value: rule.field,
														label: __(
															'(missing field)',
															'dasform'
														),
													},
												] ),
										...fields.map( ( field ) => ( {
											value: field.name,
											label: field.label,
										} ) ),
									] }
									onChange={ ( field ) =>
										update( { ...rule, field, value: '' } )
									}
								/>
								<SelectControl
									label={ __( 'Test', 'dasform' ) }
									value={ rule.operator }
									options={ OPERATORS }
									onChange={ ( operator ) =>
										update( { ...rule, operator } )
									}
								/>
								<RuleValue
									field={ fields.find(
										( { name } ) => name === rule.field
									) }
									rule={ rule }
									onChange={ update }
								/>
								<Button
									variant="link"
									isDestructive
									onClick={ () =>
										setRules( rules.toSpliced( index, 1 ) )
									}
								>
									{ __( 'Remove rule', 'dasform' ) }
								</Button>
							</fieldset>
						);
					} ) }
					<Button
						variant="secondary"
						onClick={ () => setRules( [ ...rules, newRule() ] ) }
					>
						{ __( 'Add rule', 'dasform' ) }
					</Button>
				</>
			) }
		</>
	);
}

/**
 * The same settings in their own panel.
 *
 * @param {Object} props Props of ConditionsControls.
 */
export function ConditionsPanel( props ) {
	return (
		<PanelBody
			title={ __( 'Conditions', 'dasform' ) }
			initialOpen={ props.conditions.rules?.length > 0 }
		>
			<ConditionsControls { ...props } />
		</PanelBody>
	);
}

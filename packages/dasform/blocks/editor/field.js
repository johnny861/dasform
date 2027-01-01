import {
	InspectorControls,
	RichText,
	store as blockEditorStore,
	useBlockProps,
} from '@wordpress/block-editor';
import {
	Button,
	PanelBody,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { useEffect } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { ConditionsPanel } from './conditions';
import { toName, toUnique } from './names';
import { useFormFields } from './use-form';
import { ValidationPanel } from './validation';

// Settings shown when the block has the attribute.
const TEXT_SETTINGS = [
	[ 'help', __( 'Help text', 'dasform' ) ],
	[ 'placeholder', __( 'Placeholder', 'dasform' ) ],
	[ 'defaultValue', __( 'Default value', 'dasform' ) ],
];
const NUMBER_SETTINGS = [
	[ 'minLength', __( 'Shortest length', 'dasform' ) ],
	[ 'maxLength', __( 'Longest length', 'dasform' ) ],
	[ 'min', __( 'Smallest value', 'dasform' ) ],
	[ 'max', __( 'Largest value', 'dasform' ) ],
	[ 'step', __( 'Step', 'dasform' ) ],
	[ 'rows', __( 'Rows', 'dasform' ) ],
	[ 'decimals', __( 'Decimal places', 'dasform' ) ],
];

/**
 * Keeps the field name filled in and unique. Until the form is published the name follows the label.
 * After that it stays the same, because stored submissions and merge tags refer to it.
 *
 * @param {Object}                    props               Block props.
 * @param {Object}                    props.attributes    Attributes.
 * @param {string}                    props.clientId      Block ID.
 * @param {(changes: Object) => void} props.setAttributes Attribute setter.
 * @param {string}                    type                Field type ID.
 * @return {(label: string) => void} Label setter.
 */
function useFieldName( { attributes, clientId, setAttributes }, type ) {
	const fields = useFormFields();
	const { __unstableMarkNextChangeAsNotPersistent: skipUndo } =
		useDispatch( blockEditorStore );
	const isPublished = useSelect(
		( select ) => select( editorStore )?.isCurrentPostPublished() ?? true,
		[]
	);
	const { name, label } = attributes;
	const index = fields.findIndex( ( field ) => field.clientId === clientId );
	const isDuplicate = fields
		.slice( 0, Math.max( 0, index ) )
		.some( ( field ) => field.name === name );

	useEffect( () => {
		if ( index >= 0 && ( ! name || isDuplicate ) ) {
			const others = fields
				.filter( ( field ) => field.clientId !== clientId )
				.map( ( field ) => field.name );
			skipUndo();
			setAttributes( {
				name: toUnique( name || toName( label, type ), others ),
			} );
		}
	}, [
		clientId,
		fields,
		index,
		isDuplicate,
		label,
		name,
		setAttributes,
		skipUndo,
		type,
	] );

	return ( nextLabel ) => {
		const follows =
			! isPublished &&
			name.replace( /_\d+$/, '' ) ===
				toName( label, type ).replace( /_\d+$/, '' );
		const others = fields
			.filter( ( field ) => field.clientId !== clientId )
			.map( ( field ) => field.name );
		setAttributes( {
			label: nextLabel,
			...( follows && {
				name: toUnique( toName( nextLabel, type ), others ),
			} ),
		} );
	};
}

function OptionsEditor( { options, onChange } ) {
	return (
		<PanelBody title={ __( 'Choices', 'dasform' ) }>
			{ options.map( ( option, index ) => (
				<fieldset key={ index } className="dasform-rule">
					<TextControl
						label={ sprintf(
							/* translators: %d: position of the choice. */
							__( 'Choice %d', 'dasform' ),
							index + 1
						) }
						value={ option.label }
						onChange={ ( label ) =>
							onChange(
								options.with( index, { ...option, label } )
							)
						}
					/>
					<TextControl
						label={ __( 'Stored value (optional)', 'dasform' ) }
						value={ option.value }
						placeholder={ option.label }
						onChange={ ( value ) =>
							onChange(
								options.with( index, { ...option, value } )
							)
						}
					/>
					<Button
						variant="link"
						isDestructive
						onClick={ () =>
							onChange( options.toSpliced( index, 1 ) )
						}
					>
						{ __( 'Remove choice', 'dasform' ) }
					</Button>
				</fieldset>
			) ) }
			<Button
				variant="secondary"
				onClick={ () =>
					onChange( [ ...options, { label: '', value: '' } ] )
				}
			>
				{ __( 'Add choice', 'dasform' ) }
			</Button>
		</PanelBody>
	);
}

function Preview( { type, attributes } ) {
	const { options = [], placeholder, defaultValue, formula } = attributes;
	const common = { disabled: true, tabIndex: -1 };

	switch ( type ) {
		case 'textarea':
			return (
				<textarea
					{ ...common }
					rows={ attributes.rows }
					placeholder={ placeholder }
					value={ defaultValue }
					readOnly
				/>
			);
		case 'select':
			return (
				<select { ...common }>
					<option>
						{ placeholder || __( 'Choose…', 'dasform' ) }
					</option>
				</select>
			);
		case 'radio':
		case 'checkbox':
			return options.length ? (
				options.map( ( option, index ) => (
					<span key={ index } className="dasform-choice">
						<input { ...common } type={ type } />
						<span>{ option.label || option.value }</span>
					</span>
				) )
			) : (
				<p className="dasform-help">
					{ __( 'Add choices in the block settings.', 'dasform' ) }
				</p>
			);
		case 'address':
			return (
				<div className="dasform-address">
					{ [
						__( 'Street address', 'dasform' ),
						__( 'City', 'dasform' ),
						__( 'Postal code', 'dasform' ),
					].map( ( line ) => (
						<input
							{ ...common }
							key={ line }
							type="text"
							placeholder={ line }
						/>
					) ) }
				</div>
			);
		case 'calculation':
			return (
				<code>
					{ formula ||
						__(
							'Add a formula in the block settings.',
							'dasform'
						) }
				</code>
			);
		case 'hidden':
			return <code>{ defaultValue || '—' }</code>;
		default:
			return (
				<input
					{ ...common }
					type={ type === 'phone' ? 'tel' : type }
					placeholder={ placeholder }
					value={ defaultValue }
					readOnly
				/>
			);
	}
}

function Edit( props ) {
	const { attributes, name: blockName, setAttributes } = props;
	const type = blockName.replace( 'dasform/field-', '' );
	const has = ( key ) => key in attributes;
	const setLabel = useFieldName( props, type );
	const fields = useFormFields();
	const blockProps = useBlockProps( {
		className: `dasform-field dasform-field--${ type }`,
	} );
	const nameTaken = fields.some(
		( field ) =>
			field.clientId !== props.clientId && field.name === attributes.name
	);

	return (
		<div { ...blockProps }>
			<InspectorControls>
				<PanelBody title={ __( 'Field', 'dasform' ) }>
					{ has( 'required' ) && (
						<ToggleControl
							label={ __( 'Required', 'dasform' ) }
							checked={ attributes.required }
							onChange={ ( required ) =>
								setAttributes( { required } )
							}
						/>
					) }
					{ TEXT_SETTINGS.filter( ( [ key ] ) => has( key ) ).map(
						( [ key, label ] ) => (
							<TextControl
								key={ key }
								label={ label }
								value={ attributes[ key ] }
								onChange={ ( value ) =>
									setAttributes( { [ key ]: value } )
								}
							/>
						)
					) }
					{ type === 'calculation' && (
						<TextControl
							label={ __( 'Formula', 'dasform' ) }
							help={ sprintf(
								/* translators: %s: list of field names. */
								__(
									'Use + - * / ( ), min, max, round and abs, with these fields: %s',
									'dasform'
								),
								fields
									.filter(
										( field ) =>
											field.name !== attributes.name
									)
									.map( ( field ) => `{${ field.name }}` )
									.join( ' ' )
							) }
							value={ attributes.formula }
							onChange={ ( formula ) =>
								setAttributes( { formula } )
							}
						/>
					) }
					{ NUMBER_SETTINGS.filter( ( [ key ] ) =>
						isSetting( type, key )
					).map( ( [ key, label ] ) => (
						<TextControl
							key={ key }
							type={ type === 'date' ? 'date' : 'number' }
							label={ label }
							value={ attributes[ key ] ?? '' }
							onChange={ ( value ) =>
								setAttributes( {
									[ key ]: toSetting( type, value ),
								} )
							}
						/>
					) ) }
				</PanelBody>
				{ has( 'options' ) && (
					<OptionsEditor
						options={ attributes.options }
						onChange={ ( options ) => setAttributes( { options } ) }
					/>
				) }
				{ has( 'validation' ) && (
					<ValidationPanel
						type={ type }
						validation={ attributes.validation }
						onChange={ ( validation ) =>
							setAttributes( { validation } )
						}
					/>
				) }
				{ has( 'conditions' ) && (
					<ConditionsPanel
						conditions={ attributes.conditions }
						exclude={ attributes.name }
						onChange={ ( conditions ) =>
							setAttributes( { conditions } )
						}
					/>
				) }
				<PanelBody
					title={ __( 'Data', 'dasform' ) }
					initialOpen={ false }
				>
					<TextControl
						label={ __( 'Field name', 'dasform' ) }
						help={
							nameTaken
								? __(
										'Another field uses this name.',
										'dasform'
									)
								: sprintf(
										/* translators: %s: merge tag. */
										__(
											'Used in emails as %s and in stored submissions. Changing it on a published form separates new answers from old ones.',
											'dasform'
										),
										`{field:${ attributes.name }}`
									)
						}
						value={ attributes.name }
						onChange={ ( value ) =>
							setAttributes( {
								name: value
									.toLowerCase()
									.replace( /[^a-z0-9_]+/g, '_' ),
							} )
						}
					/>
					<ToggleControl
						label={ __( 'Personal data', 'dasform' ) }
						help={ __(
							'Left out of exports and the all-fields email table unless you ask for it.',
							'dasform'
						) }
						checked={ attributes.isPersonal }
						onChange={ ( isPersonal ) =>
							setAttributes( { isPersonal } )
						}
					/>
					{ has( 'prefillParam' ) && (
						<TextControl
							label={ __(
								'Fill in from URL parameter',
								'dasform'
							) }
							help={ __(
								'For example, “source” reads the value from ?source=newsletter.',
								'dasform'
							) }
							value={ attributes.prefillParam }
							onChange={ ( prefillParam ) =>
								setAttributes( { prefillParam } )
							}
						/>
					) }
				</PanelBody>
			</InspectorControls>
			<div className="dasform-label">
				<RichText
					tagName="span"
					allowedFormats={ [] }
					value={ attributes.label }
					placeholder={ __( 'Label', 'dasform' ) }
					onChange={ setLabel }
				/>
				{ attributes.required && (
					<span className="dasform-required"> *</span>
				) }
				{ type === 'hidden' && (
					<em> { __( '(hidden)', 'dasform' ) }</em>
				) }
			</div>
			<Preview type={ type } attributes={ attributes } />
			{ attributes.help && (
				<p className="dasform-help">{ attributes.help }</p>
			) }
		</div>
	);
}

const SETTINGS_BY_TYPE = {
	text: [ 'minLength', 'maxLength' ],
	textarea: [ 'minLength', 'maxLength', 'rows' ],
	number: [ 'min', 'max', 'step' ],
	date: [ 'min', 'max' ],
	calculation: [ 'decimals' ],
};

// Unset number attributes are missing from `attributes`, so these are listed by type.
function isSetting( type, key ) {
	return SETTINGS_BY_TYPE[ type ]?.includes( key ) ?? false;
}

function toSetting( type, value ) {
	if ( type === 'date' ) {
		return value;
	}
	return value === '' ? undefined : Number( value );
}

export const save = () => null;

export { Edit as edit };

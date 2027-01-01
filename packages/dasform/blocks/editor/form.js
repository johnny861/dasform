import {
	InnerBlocks,
	InspectorControls,
	RichText,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';
import {
	ComboboxControl,
	PanelBody,
	SelectControl,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { NotificationsPanels } from './notifications';

const ALLOWED_BLOCKS = [
	'dasform/step',
	...[
		'text',
		'email',
		'phone',
		'number',
		'textarea',
		'hidden',
		'select',
		'radio',
		'checkbox',
		'date',
		'time',
		'address',
		'calculation',
	].map( ( type ) => `dasform/field-${ type }` ),
	'core/paragraph',
	'core/heading',
	'core/list',
	'core/image',
	'core/columns',
	'core/group',
	'core/separator',
	'core/spacer',
];

function PageControl( { value, onChange } ) {
	const [ search, setSearch ] = useState( '' );
	const pages = useSelect(
		( select ) => {
			const { getEntityRecords, getEntityRecord } = select( coreStore );
			const found =
				getEntityRecords( 'postType', 'page', {
					search,
					per_page: 20,
					_fields: 'id,title',
				} ) ?? [];
			const current =
				value && ! found.some( ( { id } ) => id === value )
					? getEntityRecord( 'postType', 'page', value )
					: null;
			return current ? [ current, ...found ] : found;
		},
		[ search, value ]
	);

	return (
		<ComboboxControl
			label={ __( 'Page', 'dasform' ) }
			value={ value }
			options={ pages.map( ( { id, title } ) => ( {
				value: id,
				label: title.rendered || `#${ id }`,
			} ) ) }
			onFilterValueChange={ setSearch }
			onChange={ ( id ) => onChange( id ?? 0 ) }
		/>
	);
}

function ConfirmationPanel( { confirmation, onChange } ) {
	const type = confirmation.type ?? 'message';
	const update = ( changes ) => onChange( { ...confirmation, ...changes } );

	return (
		<PanelBody title={ __( 'After sending', 'dasform' ) }>
			<SelectControl
				label={ __( 'Do this', 'dasform' ) }
				value={ type }
				options={ [
					{
						value: 'message',
						label: __( 'Show a message', 'dasform' ),
					},
					{ value: 'page', label: __( 'Go to a page', 'dasform' ) },
					{
						value: 'redirect',
						label: __( 'Go to a URL', 'dasform' ),
					},
				] }
				onChange={ ( value ) => update( { type: value } ) }
			/>
			{ type === 'message' && (
				<TextareaControl
					label={ __( 'Message', 'dasform' ) }
					value={ confirmation.message ?? '' }
					placeholder={ __(
						'Thank you. Your submission has been received.',
						'dasform'
					) }
					onChange={ ( message ) => update( { message } ) }
				/>
			) }
			{ type === 'page' && (
				<PageControl
					value={ confirmation.pageId ?? 0 }
					onChange={ ( pageId ) => update( { pageId } ) }
				/>
			) }
			{ type === 'redirect' && (
				<TextControl
					type="url"
					label={ __( 'URL', 'dasform' ) }
					value={ confirmation.url ?? '' }
					onChange={ ( url ) => update( { url } ) }
				/>
			) }
		</PanelBody>
	);
}

function StoragePanel( { attributes, setAttributes } ) {
	const { storeSubmissions, retentionDays } = attributes;

	return (
		<PanelBody title={ __( 'Privacy', 'dasform' ) }>
			<ToggleControl
				label={ __( 'Store submissions', 'dasform' ) }
				help={
					storeSubmissions
						? __(
								'Submissions are kept in your database.',
								'dasform'
							)
						: __(
								'Emails are sent once and nothing is kept. A failed email cannot be sent again.',
								'dasform'
							)
				}
				checked={ storeSubmissions }
				onChange={ ( value ) =>
					setAttributes( { storeSubmissions: value } )
				}
			/>
			{ storeSubmissions && (
				<TextControl
					type="number"
					min={ 0 }
					label={ __( 'Delete after this many days', 'dasform' ) }
					help={
						retentionDays > 0
							? __(
									'This also applies to submissions you already have.',
									'dasform'
								)
							: __( '0 keeps submissions forever.', 'dasform' )
					}
					value={ retentionDays }
					onChange={ ( value ) =>
						setAttributes( {
							retentionDays: Math.max(
								0,
								Math.trunc( Number( value ) )
							),
						} )
					}
				/>
			) }
		</PanelBody>
	);
}

function Edit( { attributes, setAttributes } ) {
	const { children, ...props } = useInnerBlocksProps(
		useBlockProps( { className: 'dasform dasform-form' } ),
		{ allowedBlocks: ALLOWED_BLOCKS, templateLock: false }
	);

	return (
		<div { ...props }>
			<InspectorControls>
				<ConfirmationPanel
					confirmation={ attributes.confirmation }
					onChange={ ( confirmation ) =>
						setAttributes( { confirmation } )
					}
				/>
				<NotificationsPanels
					notifications={ attributes.notifications }
					onChange={ ( notifications ) =>
						setAttributes( { notifications } )
					}
				/>
				<StoragePanel
					attributes={ attributes }
					setAttributes={ setAttributes }
				/>
			</InspectorControls>
			{ children }
			<div className="dasform-actions">
				<RichText
					tagName="span"
					className="dasform-button wp-element-button"
					allowedFormats={ [] }
					aria-label={ __( 'Submit button text', 'dasform' ) }
					value={ attributes.submitLabel }
					placeholder={ __( 'Send', 'dasform' ) }
					onChange={ ( submitLabel ) =>
						setAttributes( { submitLabel } )
					}
				/>
			</div>
		</div>
	);
}

export const save = () => <InnerBlocks.Content />;

export { Edit as edit };

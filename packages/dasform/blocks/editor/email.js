import apiFetch from '@wordpress/api-fetch';
import {
	InnerBlocks,
	InspectorControls,
	RichText,
	store as blockEditorStore,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';
import { registerBlockBindingsSource, serialize } from '@wordpress/blocks';
import {
	BaseControl,
	Button,
	ColorPalette,
	Modal,
	Notice,
	PanelBody,
	RangeControl,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

const TAGS = {
	form_title: __( 'Form title', 'dasform' ),
	site_name: __( 'Site name', 'dasform' ),
	site_url: __( 'Site address', 'dasform' ),
	admin_email: __( 'Administrator email', 'dasform' ),
	submission_id: __( 'Submission number', 'dasform' ),
	submission_date: __( 'Submission date', 'dasform' ),
	source_url: __( 'Page the form was on', 'dasform' ),
};

const CORE_BLOCKS = [
	'core/paragraph',
	'core/heading',
	'core/list',
	'core/image',
];
const CONTENT_BLOCKS = [
	...CORE_BLOCKS,
	'dasform/email-button',
	'dasform/email-divider',
	'dasform/email-spacer',
	'dasform/email-all-fields',
];
const ROOT_BLOCKS = [
	'dasform/email-section',
	'dasform/email-columns',
	...CONTENT_BLOCKS,
];

/**
 * Lets blocks such as paragraphs take their content from a merge tag.
 */
export function registerMergeTagSource() {
	registerBlockBindingsSource( {
		name: 'dasform/merge-tag',
		label: __( 'DasForm merge tag', 'dasform' ),
		getValues: ( { bindings } ) =>
			Object.fromEntries(
				Object.entries( bindings ).map( ( [ key, { args } ] ) => [
					key,
					`{${ args?.tag ?? '' }}`,
				] )
			),
		getFieldsList: () =>
			Object.entries( TAGS ).map( ( [ tag, label ] ) => ( {
				label,
				type: 'string',
				args: { tag },
			} ) ),
	} );
}

function ColorControl( { label, value, onChange } ) {
	return (
		<BaseControl>
			<BaseControl.VisualLabel>{ label }</BaseControl.VisualLabel>
			<ColorPalette
				value={ value }
				colors={ [] }
				onChange={ ( color ) => onChange( color ?? '' ) }
			/>
		</BaseControl>
	);
}

function Preview() {
	const [ html, setHtml ] = useState( '' );
	const [ notice, setNotice ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const blocks = useSelect(
		( select ) => select( blockEditorStore ).getBlocks(),
		[]
	);

	const request = async ( action, done ) => {
		setBusy( true );
		setNotice( null );
		try {
			done(
				await apiFetch( {
					path: `/dasform/v1/emails/${ action }`,
					method: 'POST',
					data: { content: serialize( blocks ) },
				} )
			);
		} catch ( error ) {
			setNotice( { status: 'error', text: error.message } );
		} finally {
			setBusy( false );
		}
	};

	return (
		<PanelBody title={ __( 'Preview', 'dasform' ) }>
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.text }
				</Notice>
			) }
			<div className="dasform-buttons">
				<Button
					variant="secondary"
					disabled={ busy }
					onClick={ () =>
						request( 'preview', ( result ) =>
							setHtml( result.html )
						)
					}
				>
					{ __( 'Preview with sample answers', 'dasform' ) }
				</Button>
				<Button
					variant="secondary"
					disabled={ busy }
					onClick={ () =>
						request( 'test', ( { to } ) =>
							setNotice( {
								status: 'success',
								text: sprintf(
									/* translators: %s: email address. */
									__( 'Test sent to %s.', 'dasform' ),
									to
								),
							} )
						)
					}
				>
					{ __( 'Send me a test', 'dasform' ) }
				</Button>
			</div>
			{ html && (
				<Modal
					title={ __( 'Email preview', 'dasform' ) }
					size="large"
					onRequestClose={ () => setHtml( '' ) }
				>
					<iframe
						className="dasform-preview"
						title={ __( 'Email preview', 'dasform' ) }
						sandbox=""
						srcDoc={ html }
					/>
				</Modal>
			) }
		</PanelBody>
	);
}

function TagsHelp() {
	return (
		<PanelBody
			title={ __( 'Merge tags', 'dasform' ) }
			initialOpen={ false }
		>
			<p>
				{ __(
					'Type these anywhere in the email. {field:name} shows the answer of the field with that name.',
					'dasform'
				) }
			</p>
			<ul>
				{ Object.entries( TAGS ).map( ( [ tag, label ] ) => (
					<li key={ tag }>
						<code>{ `{${ tag }}` }</code> { label }
					</li>
				) ) }
			</ul>
		</PanelBody>
	);
}

function EmailEdit( { attributes, setAttributes } ) {
	const { width, backgroundColor, contentColor, textColor } = attributes;
	const inner = useInnerBlocksProps(
		{
			className: 'dasform-email__content',
			style: {
				maxWidth: width,
				background: contentColor,
				color: textColor,
				'--dasform-link': attributes.linkColor,
			},
		},
		{ allowedBlocks: ROOT_BLOCKS, templateLock: false }
	);
	const color = ( key ) => ( {
		value: attributes[ key ],
		onChange: ( value ) =>
			// An emptied color goes back to the default.
			setAttributes( { [ key ]: value || undefined } ),
	} );

	return (
		<div
			{ ...useBlockProps( {
				className: 'dasform-email',
				style: { background: backgroundColor },
			} ) }
		>
			<InspectorControls>
				<Preview />
				<PanelBody title={ __( 'Design', 'dasform' ) }>
					<RangeControl
						label={ __( 'Width', 'dasform' ) }
						min={ 320 }
						max={ 900 }
						value={ width }
						onChange={ ( value ) =>
							setAttributes( { width: value } )
						}
					/>
					<ColorControl
						label={ __( 'Background', 'dasform' ) }
						{ ...color( 'backgroundColor' ) }
					/>
					<ColorControl
						label={ __( 'Content background', 'dasform' ) }
						{ ...color( 'contentColor' ) }
					/>
					<ColorControl
						label={ __( 'Text', 'dasform' ) }
						{ ...color( 'textColor' ) }
					/>
					<ColorControl
						label={ __( 'Links', 'dasform' ) }
						{ ...color( 'linkColor' ) }
					/>
				</PanelBody>
				<TagsHelp />
			</InspectorControls>
			<div { ...inner } />
		</div>
	);
}

function SectionEdit( { attributes, setAttributes } ) {
	const { backgroundColor, textColor, padding } = attributes;
	const props = useInnerBlocksProps(
		useBlockProps( {
			style: {
				background: backgroundColor || undefined,
				color: textColor || undefined,
				padding,
			},
		} ),
		{
			allowedBlocks: [ 'dasform/email-columns', ...CONTENT_BLOCKS ],
			renderAppender: InnerBlocks.ButtonBlockAppender,
		}
	);

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Design', 'dasform' ) }>
					<ColorControl
						label={ __( 'Background', 'dasform' ) }
						value={ backgroundColor }
						onChange={ ( value ) =>
							setAttributes( { backgroundColor: value } )
						}
					/>
					<ColorControl
						label={ __( 'Text', 'dasform' ) }
						value={ textColor }
						onChange={ ( value ) =>
							setAttributes( { textColor: value } )
						}
					/>
					<RangeControl
						label={ __( 'Padding', 'dasform' ) }
						min={ 1 }
						max={ 100 }
						value={ padding }
						onChange={ ( value ) =>
							setAttributes( { padding: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<div { ...props } />
		</>
	);
}

const TWO_COLUMNS = [ [ 'dasform/email-column' ], [ 'dasform/email-column' ] ];

function ColumnsEdit() {
	return (
		<div
			{ ...useInnerBlocksProps(
				useBlockProps( { className: 'dasform-email__columns' } ),
				{
					allowedBlocks: [ 'dasform/email-column' ],
					template: TWO_COLUMNS,
					orientation: 'horizontal',
				}
			) }
		/>
	);
}

function ColumnEdit( { attributes: { width }, setAttributes } ) {
	const props = useInnerBlocksProps(
		useBlockProps( {
			style: { flex: width ? `0 1 ${ width }%` : '1 1 0' },
		} ),
		{
			allowedBlocks: CONTENT_BLOCKS,
			renderAppender: InnerBlocks.ButtonBlockAppender,
		}
	);

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Design', 'dasform' ) }>
					<RangeControl
						label={ __( 'Width (%)', 'dasform' ) }
						help={ __( '0 shares the space equally.', 'dasform' ) }
						min={ 0 }
						max={ 100 }
						value={ width }
						onChange={ ( value ) =>
							setAttributes( { width: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<div { ...props } />
		</>
	);
}

function ButtonEdit( { attributes, setAttributes } ) {
	const { label, url, backgroundColor, textColor, align } = attributes;

	return (
		<div { ...useBlockProps( { style: { textAlign: align } } ) }>
			<InspectorControls>
				<PanelBody title={ __( 'Button', 'dasform' ) }>
					<TextControl
						label={ __( 'Link', 'dasform' ) }
						help={
							url
								? __( 'Merge tags work here.', 'dasform' )
								: __(
										'The button is left out until it has a link.',
										'dasform'
									)
						}
						value={ url }
						onChange={ ( value ) =>
							setAttributes( { url: value } )
						}
					/>
					<SelectControl
						label={ __( 'Position', 'dasform' ) }
						value={ align }
						options={ [
							{ value: 'left', label: __( 'Left', 'dasform' ) },
							{
								value: 'center',
								label: __( 'Center', 'dasform' ),
							},
							{ value: 'right', label: __( 'Right', 'dasform' ) },
						] }
						onChange={ ( value ) =>
							setAttributes( { align: value } )
						}
					/>
					<ColorControl
						label={ __( 'Background', 'dasform' ) }
						value={ backgroundColor }
						onChange={ ( value ) =>
							setAttributes( {
								backgroundColor: value || undefined,
							} )
						}
					/>
					<ColorControl
						label={ __( 'Text', 'dasform' ) }
						value={ textColor }
						onChange={ ( value ) =>
							setAttributes( { textColor: value || undefined } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<RichText
				tagName="span"
				className="dasform-email__button"
				style={ { background: backgroundColor, color: textColor } }
				allowedFormats={ [] }
				value={ label }
				placeholder={ __( 'Button text', 'dasform' ) }
				onChange={ ( value ) => setAttributes( { label: value } ) }
			/>
		</div>
	);
}

function DividerEdit( { attributes: { color }, setAttributes } ) {
	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Design', 'dasform' ) }>
					<ColorControl
						label={ __( 'Color', 'dasform' ) }
						value={ color }
						onChange={ ( value ) =>
							setAttributes( { color: value || undefined } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<hr style={ { border: 0, borderTop: `1px solid ${ color }` } } />
		</div>
	);
}

function SpacerEdit( { attributes: { height }, setAttributes } ) {
	return (
		<div { ...useBlockProps( { style: { height } } ) }>
			<InspectorControls>
				<PanelBody title={ __( 'Design', 'dasform' ) }>
					<RangeControl
						label={ __( 'Height', 'dasform' ) }
						min={ 1 }
						max={ 200 }
						value={ height }
						onChange={ ( value ) =>
							setAttributes( { height: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>
		</div>
	);
}

function AllFieldsEdit() {
	return (
		<div { ...useBlockProps( { className: 'dasform-email__fields' } ) }>
			{ __( 'The submitted answers appear here.', 'dasform' ) }
		</div>
	);
}

const saveInner = () => <InnerBlocks.Content />;
const saveNothing = () => null;

export const blocks = {
	'dasform/email': { edit: EmailEdit, save: saveInner },
	'dasform/email-section': { edit: SectionEdit, save: saveInner },
	'dasform/email-columns': { edit: ColumnsEdit, save: saveInner },
	'dasform/email-column': { edit: ColumnEdit, save: saveInner },
	'dasform/email-button': { edit: ButtonEdit, save: saveNothing },
	'dasform/email-divider': { edit: DividerEdit, save: saveNothing },
	'dasform/email-spacer': { edit: SpacerEdit, save: saveNothing },
	'dasform/email-all-fields': { edit: AllFieldsEdit, save: saveNothing },
};

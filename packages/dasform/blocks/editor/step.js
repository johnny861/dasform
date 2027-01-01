import {
	InnerBlocks,
	InspectorControls,
	RichText,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';
import { ConditionsPanel } from './conditions';

function Edit( { attributes, setAttributes } ) {
	const { children, ...props } = useInnerBlocksProps(
		useBlockProps( { className: 'dasform-step' } ),
		{ renderAppender: InnerBlocks.ButtonBlockAppender }
	);

	return (
		<div { ...props }>
			<InspectorControls>
				<ConditionsPanel
					conditions={ attributes.conditions }
					onChange={ ( conditions ) =>
						setAttributes( { conditions } )
					}
				/>
			</InspectorControls>
			<RichText
				tagName="h3"
				className="dasform-step__title"
				allowedFormats={ [] }
				value={ attributes.title }
				placeholder={ __( 'Step title (optional)', 'dasform' ) }
				onChange={ ( title ) => setAttributes( { title } ) }
			/>
			{ children }
		</div>
	);
}

export const save = () => <InnerBlocks.Content />;

export { Edit as edit };

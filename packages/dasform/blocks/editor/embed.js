import apiFetch from '@wordpress/api-fetch';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	Disabled,
	PanelBody,
	Placeholder,
	SelectControl,
	Spinner,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';

function Edit( { attributes, setAttributes } ) {
	const { formId } = attributes;
	const [ forms, setForms ] = useState( null );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		apiFetch( { path: '/dasform/v1/forms' } ).then( setForms, ( reason ) =>
			setError( reason.message )
		);
	}, [] );

	const control = forms && (
		<SelectControl
			label={ __( 'Form', 'dasform' ) }
			value={ formId }
			options={ [
				{ value: 0, label: __( 'Choose a form…', 'dasform' ) },
				...forms.map( ( { id, title } ) => ( {
					value: id,
					label: title || `#${ id }`,
				} ) ),
			] }
			onChange={ ( value ) =>
				setAttributes( { formId: Number( value ) } )
			}
		/>
	);

	return (
		<div { ...useBlockProps() }>
			{ formId > 0 ? (
				<>
					<InspectorControls>
						<PanelBody>{ control }</PanelBody>
					</InspectorControls>
					<Disabled>
						<ServerSideRender
							block="dasform/form-embed"
							attributes={ attributes }
						/>
					</Disabled>
				</>
			) : (
				<Placeholder
					icon="feedback"
					label={ __( 'Form', 'dasform' ) }
					instructions={
						error ||
						( forms?.length === 0
							? __(
									'Publish a form under DasForm first.',
									'dasform'
								)
							: '' )
					}
				>
					{ ! forms && ! error && <Spinner /> }
					{ forms?.length > 0 && control }
				</Placeholder>
			) }
		</div>
	);
}

export const save = () => null;

export { Edit as edit };

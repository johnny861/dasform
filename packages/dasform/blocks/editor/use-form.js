import { store as blockEditorStore } from '@wordpress/block-editor';
import { useSelect } from '@wordpress/data';
import { useMemo } from '@wordpress/element';

const FIELD_PREFIX = 'dasform/field-';

const flatten = ( blocks ) =>
	blocks.flatMap( ( block ) => [ block, ...flatten( block.innerBlocks ) ] );

/**
 * Returns the fields of the form being edited, in document order.
 *
 * @return {{clientId: string, name: string, label: string, type: string, options: Object[]}[]} Fields.
 */
export function useFormFields() {
	const blocks = useSelect(
		( select ) => select( blockEditorStore ).getBlocks(),
		[]
	);

	return useMemo(
		() =>
			flatten( blocks )
				.filter( ( { name } ) => name.startsWith( FIELD_PREFIX ) )
				.map( ( { clientId, name, attributes } ) => ( {
					clientId,
					name: attributes.name,
					label: attributes.label || attributes.name,
					type: name.slice( FIELD_PREFIX.length ),
					options: attributes.options ?? [],
				} ) ),
		[ blocks ]
	);
}

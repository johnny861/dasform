import { registerBlockType } from '@wordpress/blocks';
import * as email from './editor/email';
import * as embed from './editor/embed';
import * as field from './editor/field';
import * as form from './editor/form';
import * as step from './editor/step';

const settings = {
	...email.blocks,
	'dasform/form': form,
	'dasform/form-embed': embed,
	'dasform/step': step,
};

const files = require.context( './', true, /block\.json$/ );

email.registerMergeTagSource();

files.keys().forEach( ( key ) => {
	const metadata = files( key );
	const { edit, save } = metadata.name.startsWith( 'dasform/field-' )
		? field
		: settings[ metadata.name ];

	registerBlockType( metadata, {
		edit,
		save,
		// Shows the label in the list view.
		__experimentalLabel: ( { label, title } ) => label || title,
	} );
} );

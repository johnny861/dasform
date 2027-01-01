const path = require( 'node:path' );
const [
	scripts,
	modules,
] = require( '@wordpress/scripts/config/webpack.config' );

const entry = ( name ) => ( {
	[ name ]: path.resolve( __dirname, 'blocks', `${ name }.js` ),
} );

// PHP registers block.json files from blocks/, so nothing needs copying to build/.
const withoutCopy = ( plugins ) =>
	plugins.filter( ( { constructor } ) => constructor.name !== 'CopyPlugin' );

module.exports = [
	{
		...scripts,
		entry: entry( 'editor' ),
		plugins: withoutCopy( scripts.plugins ),
	},
	{
		...modules,
		entry: entry( 'view' ),
		plugins: withoutCopy( modules.plugins ),
	},
];

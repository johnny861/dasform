const base = require( '@wordpress/scripts/config/eslint.config.cjs' );

module.exports = [
	...base,
	{
		settings: {
			// WordPress provides these at run time, so they are not installed.
			'import/core-modules': [
				'api-fetch',
				'block-editor',
				'blocks',
				'components',
				'core-data',
				'data',
				'editor',
				'element',
				'i18n',
				'interactivity',
				'server-side-render',
			].map( ( name ) => `@wordpress/${ name }` ),
		},
	},
	{
		files: [ '**/tests/js/**' ],
		// These run with Node's own test runner.
		rules: { 'vitest/no-import-node-test': 'off' },
	},
	{
		files: [ '**/webpack.config.js', 'eslint.config.js' ],
		// Installed at the repository root.
		rules: { 'import/no-extraneous-dependencies': 'off' },
	},
];

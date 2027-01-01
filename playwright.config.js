const { defineConfig, devices } = require( '@playwright/test' );

module.exports = defineConfig( {
	testDir: './packages/dasform/tests/e2e',
	outputDir: './artifacts/test-results',
	timeout: 45000,
	workers: 3,
	reporter: 'list',
	use: {
		baseURL: process.env.WP_BASE_URL || 'http://localhost:8890',
		screenshot: 'only-on-failure',
		...devices[ 'Desktop Chrome' ],
	},
} );

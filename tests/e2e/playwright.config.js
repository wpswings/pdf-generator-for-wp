// Playwright E2E for PDF Generator for WP. See tests/e2e/README.md.
const { defineConfig } = require( '@playwright/test' );

module.exports = defineConfig( {
	testDir: './specs',
	timeout: 120000,
	workers: 1,
	reporter: [ [ 'list' ] ],
	globalSetup: require.resolve( './global-setup.js' ),
	globalTeardown: require.resolve( './global-teardown.js' ),
	use: {
		baseURL: process.env.PGFW_E2E_BASE_URL || 'http://pdf-plugin-nov.local',
		headless: true,
		// e.g. PGFW_E2E_CHANNEL=chrome to use the installed Chrome instead of downloaded browsers.
		...( process.env.PGFW_E2E_CHANNEL ? { channel: process.env.PGFW_E2E_CHANNEL } : {} ),
		ignoreHTTPSErrors: true,
		screenshot: 'only-on-failure',
		...( process.env.PGFW_E2E_PROXY ? { proxy: { server: process.env.PGFW_E2E_PROXY } } : {} ),
	},
	outputDir: './results',
} );

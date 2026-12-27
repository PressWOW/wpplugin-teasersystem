const baseConfig = require( '@wordpress/scripts/config/playwright.config' );
const useManagedWpEnv = process.env.PRESSWOW_E2E_MANAGED_WP_ENV !== '1';

module.exports = {
	...baseConfig,
	testDir: './tests/e2e',
	webServer: useManagedWpEnv
		? {
				...baseConfig.webServer,
				command: 'npm run wp-env -- --config=.wp-env.test.json start --update',
				port: 8969,
			}
		: undefined,
	use: {
		...baseConfig.use,
		baseURL: process.env.WP_BASE_URL || 'http://localhost:8969',
	},
};

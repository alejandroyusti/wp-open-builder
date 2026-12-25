import { defineConfig } from '@playwright/test';

export default defineConfig( {
	testDir: 'tests/browser',
	workers: 1,
	// Docker on Windows can take several seconds per page.
	timeout: 120_000,
	forbidOnly: !! process.env.CI,
	reporter: 'list',
	use: {
		baseURL: `http://localhost:${ process.env.WP_ENV_PORT ?? 8893 }`,
		channel: 'chrome',
		trace: 'retain-on-failure',
	},
} );

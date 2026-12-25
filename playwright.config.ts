import { defineConfig } from '@playwright/test';

const SESSION = 'tests/browser/.session.json';

export default defineConfig( {
	testDir: 'tests/browser',
	fullyParallel: true,
	// Each test makes its own pages, so several can use the same site.
	workers: 4,
	// Docker on Windows can take several seconds per page.
	timeout: 120_000,
	expect: { timeout: 15_000 },
	forbidOnly: !! process.env.CI,
	reporter: 'list',
	use: {
		baseURL: `http://localhost:${ process.env.WP_ENV_PORT ?? 8893 }`,
		channel: 'chrome',
		trace: 'retain-on-failure',
	},
	projects: [
		// Turns the plugin off and on, so it cannot run next to the others. It also signs in once for all of them.
		{ name: 'activation', testMatch: 'activation.spec.ts' },
		{ name: 'plugin', testIgnore: 'activation.spec.ts', dependencies: [ 'activation' ], use: { storageState: SESSION } },
	],
} );

import { defineConfig, devices } from '@playwright/test';

/**
 * Browser tests. Run them with `npm run test:e2e`, which builds a throwaway
 * WordPress first (see tests/bin/site.sh).
 *
 * Everything runs in Chromium. Tests marked @browsers, which cover typing,
 * studying and full screen, also run in WebKit and Firefox.
 */
export default defineConfig( {
	testDir: './tests/e2e',
	fullyParallel: true,
	workers: process.env.CI ? 2 : 5,
	forbidOnly: !! process.env.CI,
	retries: process.env.CI ? 1 : 0,
	timeout: 60000,
	reporter: process.env.CI
		? [ [ 'list' ], [ 'html', { open: 'never' } ] ]
		: 'line',
	use: {
		baseURL: `http://127.0.0.1:${ process.env.PORT || 8899 }`,
		actionTimeout: 12000,
		trace: 'retain-on-failure',
	},
	projects: [
		{
			name: 'chromium',
			use: {
				...devices[ 'Desktop Chrome' ],
				viewport: { width: 1360, height: 900 },
			},
		},
		{
			name: 'webkit',
			grep: /@browsers/,
			use: {
				...devices[ 'Desktop Safari' ],
				viewport: { width: 1360, height: 900 },
			},
		},
		{
			name: 'firefox',
			grep: /@browsers/,
			use: {
				...devices[ 'Desktop Firefox' ],
				viewport: { width: 1360, height: 900 },
			},
		},
	],
} );

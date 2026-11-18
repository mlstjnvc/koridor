import { defineConfig, devices } from '@playwright/test';

/**
 * End-to-end tests against the running local stack (`docker compose up -d`).
 * Run on your machine (not in a container): `npm run test:e2e`.
 *
 * Env: E2E_BASE_URL (default http://localhost:8000), PLAYWRIGHT_CHANNEL=chrome to use
 * installed Chrome instead of Playwright's Chromium, E2E_PREPARE_CMD to override setup.
 */
export default defineConfig({
    testDir: 'tests/e2e',
    // All tests share the single game room, so they run one at a time.
    workers: 1,
    fullyParallel: false,
    timeout: 60_000,
    expect: { timeout: 5_000 },
    reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
    use: {
        baseURL: process.env.E2E_BASE_URL ?? 'http://localhost:8000',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    projects: [
        {
            name: 'mobile',
            use: {
                ...devices['iPhone 13 Mini'], // 375 × 812, touch
                browserName: 'chromium',
                channel: process.env.PLAYWRIGHT_CHANNEL,
            },
        },
    ],
});

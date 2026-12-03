import { defineConfig, devices } from '@playwright/test';
import { env } from './support/env';

/**
 * End-to-end tests for PixelLabs_UniversalCaptcha against a live store: see the package README ("End-to-end
 * tests") for the store they need and the environment variables.
 *
 * One project per provider configuration, as the provider is store configuration the specs don't change:
 * - kiss: the module's defaults (KISS on the frontend and in the admin), what a fresh install runs.
 * - turnstile: Cloudflare Turnstile on the frontend with Cloudflare's test keys, which always pass, so a real
 *   provider script, widget and siteverify call are exercised. The admin stays on KISS. The store has to be
 *   switched first (see the README); the specs check it and say so if it wasn't.
 *
 * One worker: the specs share one admin user and one store.
 */
export default defineConfig({
    globalSetup: require.resolve('./global-setup'),

    testDir: './tests/',
    fullyParallel: false,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    workers: 1,
    maxFailures: process.env.CI ? 10 : undefined,

    reporter: process.env.CI
        ? [['html', { open: 'never' }], ['list'], ['github'], ['junit', { outputFile: process.env.E2E_JUNIT_FILE || './test-results/junit-report.xml' }]]
        : [['list'], ['html', { open: 'never' }]],

    use: {
        baseURL: env.baseURL,
        storageState: './test-results/admin-session.json',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        // Video needs Playwright's ffmpeg, which `playwright install chromium` brings, but not on Alpine.
        video: process.env.CI ? 'retain-on-failure' : 'off',
        ignoreHTTPSErrors: true,
        actionTimeout: 15_000,
    },

    timeout: 60_000,
    expect: { timeout: 15_000 },

    projects: [
        {
            name: 'kiss',
            testDir: './tests/kiss/',
            use: {
                ...devices['Desktop Chrome'],
                launchOptions: { executablePath: env.chromiumPath },
            },
        },
        {
            name: 'turnstile',
            testDir: './tests/turnstile/',
            use: {
                ...devices['Desktop Chrome'],
                launchOptions: { executablePath: env.chromiumPath },
            },
        },
    ],
});

import { defineConfig, devices } from '@playwright/test';

const port = 8123;

// The tests run against demo mode, so every browser context gets a private copy
// of invented data and nothing on this machine is touched. Build first:
// npm run build && npm run test:e2e
export default defineConfig({
    testDir: 'tests/e2e',
    fullyParallel: true,
    forbidOnly: Boolean(process.env.CI),
    retries: process.env.CI ? 1 : 0,
    workers: process.env.CI ? 2 : 3,
    timeout: 45_000,
    reporter: process.env.CI ? [['github'], ['list'], ['html', { open: 'never' }]] : 'list',
    use: {
        baseURL: `http://127.0.0.1:${port}`,
        locale: 'en-KE',
        timezoneId: 'Africa/Nairobi',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    projects: [
        { name: 'desktop', use: { ...devices['Desktop Chrome'] }, testIgnore: /mobile/ },
        { name: 'mobile', use: { ...devices['Pixel 7'] }, testMatch: /mobile|accessibility/ },
    ],
    webServer: {
        command: `node tests/e2e/server.mjs ${port}`,
        url: `http://127.0.0.1:${port}/ready`,
        timeout: 90_000,
        // Never adopt whatever else is listening: it might be a real installation.
        reuseExistingServer: false,
    },
});

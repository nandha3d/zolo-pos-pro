import { defineConfig } from '@playwright/test';

const baseURL = process.env.E2E_BASE_URL;
if (!baseURL) {
    throw new Error('E2E_BASE_URL must point to a running Laravel and MySQL instance.');
}

export default defineConfig({
    testDir: './tests/browser',
    timeout: 120000,
    fullyParallel: true,
    reporter: [['list'], ['junit', { outputFile: 'test-results/junit.xml' }]],
    use: {
        baseURL,
        headless: true,
        trace: 'retain-on-failure',
    },
});

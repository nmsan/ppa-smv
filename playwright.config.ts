import { defineConfig, devices } from '@playwright/test';

import { baseURL, phpEnv, port } from './e2e/support/env';

export default defineConfig({
    testDir: './e2e',
    globalSetup: './e2e/global-setup.ts',
    fullyParallel: false,
    workers: 1,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
    use: {
        baseURL,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
    webServer: {
        // PHP's own server, not `artisan serve`: that one drops env vars that .env
        // also sets, so the app would fall back to the local database.
        command: `php -S 127.0.0.1:${port} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
        cwd: 'public',
        url: `${baseURL}/up`,
        env: phpEnv,
        reuseExistingServer: false,
        stdout: 'ignore',
        stderr: 'ignore',
    },
});

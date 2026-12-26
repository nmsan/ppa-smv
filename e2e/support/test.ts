import { test as base, expect, type Page } from '@playwright/test';

export { expect };

/**
 * Every test fails if the page throws or logs a console error: that is the class
 * of bug (a broken React page) the PHP and Behat suites cannot see.
 */
export const test = base.extend<{ page: Page }>({
    page: async ({ page }, provide) => {
        const errors: string[] = [];
        page.on('pageerror', (e) => errors.push(`pageerror: ${e.message}`));
        page.on('console', (m) => {
            if (m.type() === 'error') errors.push(`console: ${m.text()}`);
        });

        await provide(page);

        expect(errors, 'JavaScript errors on the page').toEqual([]);
    },
});

/** From DatabaseSeeder. */
export const admin = { email: 'admin@ppa.test', password: 'password' };

export async function logIn(page: Page, user: { email: string; password: string }): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('Email address').fill(user.email);
    await page.getByLabel('Password', { exact: true }).fill(user.password);
    await page.getByRole('button', { name: 'Log in' }).click();
}

/** Signs in and waits until the app has let them in, so the next goto is authenticated. */
export async function signedIn(page: Page, user: { email: string; password: string }): Promise<void> {
    await logIn(page, user);
    await page.waitForURL((url) => url.pathname !== '/login');
}

export function unique(): string {
    return `${Date.now()}${Math.floor(Math.random() * 1000)}`;
}

/** A new-style NIC (12 digits) no other test uses. */
export function nic(): string {
    return unique().padStart(12, '1').slice(-12);
}

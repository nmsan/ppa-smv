import { expect, test } from './support/test';

const pages = ['/', '/membership', '/news', '/projects', '/events', '/contact', '/association/goals', '/college/history'];

for (const path of pages) {
    test(`public page ${path} renders`, async ({ page }) => {
        const response = await page.goto(path);

        expect(response?.status()).toBe(200);
        await expect(page.locator('#app')).not.toBeEmpty();
        await expect(page.getByRole('heading').first()).toBeVisible();
    });
}

test('a visitor follows the main menu from the home page', async ({ page }) => {
    await page.goto('/');
    await page.getByRole('navigation', { name: 'Main' }).getByRole('link', { name: 'Membership' }).click();

    await expect(page).toHaveURL(/\/membership$/);
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
});

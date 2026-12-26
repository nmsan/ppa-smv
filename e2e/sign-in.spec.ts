import { admin, expect, logIn, test } from './support/test';

test('a wrong password is refused with a message', async ({ page }) => {
    await logIn(page, { email: admin.email, password: 'not-the-password' });

    await expect(page).toHaveURL(/\/login$/);
    await expect(page.getByText(/credentials do not match/i)).toBeVisible();
});

test('an admin signs in to the dashboard and signs out', async ({ page }) => {
    await logIn(page, admin);

    await expect(page).toHaveURL(/\/dashboard$/);

    await page.getByRole('button', { name: /Local Admin/ }).click();
    await page.getByRole('menuitem', { name: 'Log out' }).click();

    await expect(page).toHaveURL(/\/$/);
});

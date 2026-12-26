import { admin, expect, nic, signedIn, test, unique } from './support/test';

test('a past pupil signs up, applies, and the committee approves them', async ({ page, browser }) => {
    const name = `Applicant ${unique()}`;
    const email = `applicant.${unique()}@example.test`;

    await page.goto('/register');
    await page.getByLabel('Name').fill(name);
    await page.getByLabel('Email address').fill(email);
    await page.getByLabel('Password', { exact: true }).fill('a-long-test-password');
    await page.getByLabel('Confirm password').fill('a-long-test-password');
    await page.getByRole('button', { name: /create account|sign up|register/i }).click();

    await expect(page).toHaveURL(/\/my-membership$/);
    await expect(page.getByText('One more step to become a member')).toBeVisible();

    await page.getByRole('radio').first().check();
    await page.getByLabel('Mobile number').fill('0771234567');
    await page.getByLabel('NIC number').fill(nic());
    await page.getByLabel('A/L year').fill('2010');
    await page.getByRole('button', { name: 'Send my request' }).click();

    await expect(page.getByText(/Request sent\. The committee will review it/)).toBeVisible();

    const committee = await browser.newPage();
    await signedIn(committee, admin);
    await committee.goto('/admin/applicants');
    await committee
        .getByRole('row', { name: new RegExp(name) })
        .getByRole('button', { name: 'Approve' })
        .click();
    await committee.getByRole('button', { name: /^Approve as M-/ }).click();

    await expect(committee.getByText(new RegExp(`${name} approved as M-\\d+`))).toBeVisible();
    await committee.close();
});

test('the secretary adds a member straight to the register', async ({ page }) => {
    const name = `Added Member ${unique()}`;

    await signedIn(page, admin);
    await page.goto('/admin/members');
    await page.getByRole('button', { name: 'Add member' }).click();

    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Full name').fill(name);
    await dialog.getByLabel('Mobile').fill('0771234567');
    await dialog.getByLabel('O/L year').fill('2005');
    await dialog.getByRole('button', { name: 'Add member' }).click();

    await expect(dialog).toBeHidden();
    await expect(page.getByRole('status')).toContainText(new RegExp(`${name} is added as M-\\d+`));
});

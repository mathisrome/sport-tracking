// A Live Component request the server refuses, what PHP tests can't see: a short dialog that offers to
// reload the page, not the whole error page in a frame over it (assets/live_error.js). Nothing is saved.
// Runs with the page walk (see playwright.config.mjs), on browser.coach's program (BrowserWalkFixtures).
import { expect, test } from '@playwright/test';
import { ACCOUNTS, logIn } from './support/login.mjs';

// FrankenPHP's hot reload (dev stack only) would morph the page mid-test: left out, as in the page walk; so
// is the web debug toolbar of a dev stack, which would cover the bottom of the page.
test.beforeEach(async ({ page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
    await page.route(/\/_wdt\//, (route) => route.fulfill({ contentType: 'text/html', body: '' }));
    await logIn(page, ACCOUNTS.coach);
    await page.goto('/programs');
    await page.locator('a[href$="/edit"]').first().click();
    await page.waitForURL(/\/programs\/\d+\/edit$/);
    await page.waitForLoadState('networkidle');
});

/** As on a page rendered before a deployment that signs the props otherwise: the server answers 400. */
async function refuseNextAdd(page) {
    await page.route('**/_components/ProgramDays/add', (route) => route.continue({
        postData: route.request().postData().replace(/"@checksum":"[^"]+"/, '"@checksum":"before-the-deployment"'),
    }));
    const refused = page.waitForResponse('**/_components/ProgramDays/add');
    await page.locator('[data-test="day-add"]').click();
    expect((await refused).status()).toBe(400);
}

test('a refused action offers to reload the page, which then works', async ({ page }) => {
    await refuseNextAdd(page);

    const dialog = page.getByRole('dialog', { name: "L'action n'a pas abouti" });
    await expect(dialog).toBeVisible();
    await expect(page.locator('#live-component-error')).toHaveCount(0);

    await Promise.all([page.waitForEvent('load'), dialog.getByRole('button', { name: 'Recharger la page' }).click()]);
    await page.waitForLoadState('networkidle');
    await expect(dialog).toBeHidden();
    const selected = page.waitForResponse('**/_components/ProgramDays/select');
    await page.locator('[data-test^="day-tab-"]').first().click();
    expect((await selected).status()).toBe(200);
});

test('the dialog closes without leaving the page', async ({ page }) => {
    await refuseNextAdd(page);

    const dialog = page.locator('[data-test="live-error"]');
    await dialog.getByRole('button', { name: 'Fermer' }).click();
    await expect(dialog).toBeHidden();
    await refuseNextAdd(page);
    await expect(dialog).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
});

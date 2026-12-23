// A6 · Correcting a completed session (#26), what PHP tests can't see: unlike a session being played, its page
// keeps the tab bar, whose links also ask before losing a value typed but not validated.
// Runs with the page walk (see playwright.config.mjs), on browser.sportif's last completed session
// (BrowserWalkFixtures); it stores nothing.
import { expect, test } from '@playwright/test';
import { ACCOUNTS, logIn } from './support/login.mjs';

test.use({ viewport: { width: 375, height: 667 }, hasTouch: true, isMobile: true });

// FrankenPHP's hot reload (dev stack only) would morph the page mid-test: left out, as in the page walk.
test.beforeEach(async ({ page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
});

test('athlete: the tab bar asks before losing a correction not validated', async ({ page }) => {
    await logIn(page, ACCOUNTS.athlete);
    await page.goto('/sessions?status=completed');
    await page.locator('[data-test="history-open"]').first().click();
    await page.locator('[data-test="workout-recap-detail"]').click();
    await expect(page.locator('[data-test="workout-correction"]')).toBeVisible();
    await page.waitForLoadState('networkidle');
    await page.addStyleTag({ content: '.sf-toolbar { display: none !important; }' });

    const questions = [];
    let accept = false;
    page.on('dialog', async (dialog) => {
        questions.push(dialog.message());
        await (accept ? dialog.accept() : dialog.dismiss());
    });
    const home = page.locator('[data-test="tab-home"]');

    await page.locator('[data-test="set-edit"]').nth(1).click();
    const reps = page.locator('input[data-test="set-reps"]');
    await reps.fill('9');
    const session = page.url();
    await home.click();
    await expect.poll(() => questions.length).toBe(1);
    expect(page.url()).toBe(session);
    await expect(reps).toHaveValue('9');

    accept = true;
    await home.click();
    await page.waitForURL((url) => url.pathname === '/');
    expect(questions).toHaveLength(2);
});

// One navigation at a time, what PHP tests can't see: under 768 px (a phone, an iPad mini in portrait) the
// tab bar only, with no way to open the sidebar; from 768 px the sidebar only. And what the sidebar alone
// offered, signing out, is at the end of the profile there.
// Runs with the page walk (see playwright.config.mjs), on the browser.* accounts (BrowserWalkFixtures).
import { expect, test } from '@playwright/test';
import { ACCOUNTS, logIn } from './support/login.mjs';

// FrankenPHP's hot reload (dev stack only) would morph the page mid-test: left out, as in the page walk; so
// is the web debug toolbar of a dev stack, which would cover the tab bar.
test.beforeEach(async ({ page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
    await page.route(/\/_wdt\//, (route) => route.fulfill({ contentType: 'text/html', body: '' }));
});

for (const [device, width, height] of [['iPhone', 375, 667], ['iPad mini in portrait', 744, 1133]]) {
    test.describe(device, () => {
        test.use({ viewport: { width, height }, hasTouch: true, isMobile: true });

        for (const [role, email] of Object.entries(ACCOUNTS)) {
            test(`${role}: the tab bar is the only navigation`, async ({ page }) => {
                await logIn(page, email);
                await page.waitForLoadState('networkidle');

                await expect(page.locator('[data-test="tab-bar"]')).toBeVisible();
                await expect(page.locator('[data-slot="sidebar-trigger"]')).toBeHidden();
                await page.keyboard.press('Control+b');
                await expect(page.locator('[data-slot="sidebar-inner"]')).toBeHidden();
                await expect(page.locator('dialog[open]')).toHaveCount(0);
            });
        }

        test('the profile signs out', async ({ page }) => {
            await logIn(page, ACCOUNTS.athlete);
            await page.locator('[data-test="tab-profile"]').click();
            await page.waitForURL('**/profile');
            await page.locator('[data-test="profile-logout"] button').click();
            await page.waitForURL('**/login');
        });
    });
}

test.describe('tablet from 768 px', () => {
    test.use({ viewport: { width: 768, height: 1024 }, hasTouch: true });

    test('the sidebar is the only navigation, and its toggle works', async ({ page }) => {
        await logIn(page, ACCOUNTS.coach);
        await page.waitForLoadState('networkidle');
        const sidebar = page.locator('[data-slot="sidebar-container"]');

        await expect(page.locator('[data-test="tab-bar"]')).toBeHidden();
        await expect(sidebar).toBeInViewport();
        await page.locator('[data-slot="sidebar-trigger"]').click();
        await expect(sidebar).not.toBeInViewport();

        await page.goto('/profile');
        await expect(page.locator('[data-test="profile-logout"]')).toBeHidden();
    });
});

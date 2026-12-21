// The user menu at the bottom of the sidebar (NavUser.html.twig), what PHP tests can't see: where the menu
// lands, on the trigger's right and inside the screen. (No sidebar on a phone: phone-navigation.spec.mjs.)
// Runs with the page walk (see playwright.config.mjs), on browser.admin's session (BrowserWalkFixtures).
import { expect, test } from '@playwright/test';
import { ACCOUNTS, logIn } from './support/login.mjs';

// FrankenPHP's hot reload (dev stack only) would morph the page mid-test: left out, as in the page walk.
test.beforeEach(async ({ page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
});

async function login(page) {
    await logIn(page, ACCOUNTS.admin);
    await page.waitForLoadState('networkidle');
    // Symfony's debug toolbar (dev stack only) covers the bottom of the sidebar, where the trigger is.
    await page.addStyleTag({ content: '.sf-toolbar { display: none !important; }' });
}

async function openMenu(page) {
    const trigger = page.locator('#dropdown-menu-nav-user-trigger');
    await trigger.click();
    const menu = page.locator('#dropdown-menu-nav-user-content');
    await expect(menu.locator('[data-test="profile-link"]')).toBeVisible();
    // The open transition scales the menu from 95 %: measure once it is over.
    await page.waitForTimeout(300);

    return { trigger: await trigger.boundingBox(), menu: await menu.boundingBox() };
}

test.describe('desktop', () => {
    test.use({ viewport: { width: 1280, height: 800 } });

    test('the user menu opens on the right of its trigger', async ({ page }) => {
        await login(page);
        const { trigger, menu } = await openMenu(page);

        expect(menu.x).toBeGreaterThanOrEqual(trigger.x + trigger.width);
        expect(menu.x + menu.width).toBeLessThanOrEqual(1280);
        expect(menu.y + menu.height).toBeLessThanOrEqual(800);
    });
});

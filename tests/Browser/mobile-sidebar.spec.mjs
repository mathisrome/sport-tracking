// The phone drawer of the sidebar (Sidebar.html.twig, Sheet/Content.html.twig), what PHP tests can't see:
// Escape closes one layer at a time (the user menu inside the drawer first, then the drawer), and the
// description screen readers announce for the drawer is in the user's language.
// Runs with the page walk (see playwright.config.mjs), on browser.admin's session (BrowserWalkFixtures).
import { expect, test } from '@playwright/test';
import { ACCOUNTS, logIn } from './support/login.mjs';

test.use({ viewport: { width: 375, height: 667 }, hasTouch: true, isMobile: true });

// FrankenPHP's hot reload (dev stack only) would morph the page mid-test: left out, as in the page walk.
test.beforeEach(async ({ page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
});

async function openDrawer(page, locale) {
    await logIn(page, ACCOUNTS.admin, locale);
    await page.waitForLoadState('networkidle');
    await page.locator('[data-slot="sidebar-trigger"]').first().click();
    const drawer = page.locator('dialog:has([data-slot="sidebar-mobile-inner"])');
    await expect(drawer).toBeVisible();

    return drawer;
}

test('Escape closes the user menu first, then the drawer', async ({ page }) => {
    const drawer = await openDrawer(page, 'fr');
    const trigger = page.locator('#dropdown-menu-nav-user-trigger');
    const menu = page.locator('#dropdown-menu-nav-user-content');

    await trigger.focus();
    await page.keyboard.press('Enter');
    await expect(menu.locator('[data-test="profile-link"]')).toBeFocused();

    await page.keyboard.press('Escape');
    await expect(menu).toHaveAttribute('data-state', 'closed');
    await expect(drawer).toBeVisible();
    await expect(trigger).toBeFocused();

    await page.keyboard.press('Escape');
    await expect(drawer).toBeHidden();
});

for (const [locale, description] of [['fr', "Liens vers les pages de l'application"], ['en', 'Links to the pages of the app']]) {
    test(`the drawer's description is in ${locale}`, async ({ page }) => {
        const drawer = await openDrawer(page, locale);
        await expect(drawer).toHaveAccessibleDescription(description);
    });
}

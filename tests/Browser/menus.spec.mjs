// Menus and fields that must stay on the screen, what PHP tests can't see: a dropdown menu opened low on a
// phone's screen, in a page that goes on below it, opens inside the screen (its popover is placed against
// the screen, not the page); the profile's two selects share their row at 768 px without overlapping.
// Runs with the page walk (see playwright.config.mjs), with browser.coach (BrowserWalkFixtures).
import { expect, test } from '@playwright/test';

// FrankenPHP's hot reload (dev stack only) would morph the page mid-test: left out, as in the page walk.
test.beforeEach(async ({ page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
});

async function login(page) {
    await page.goto('/locale/fr');
    await page.goto('/login');
    await page.locator('#email').fill('browser.coach@sport-tracking.test');
    await page.locator('#password').fill('password');
    await page.locator('form:not([data-test="locale-switcher"]) button[type="submit"]').click();
    await page.waitForURL((url) => url.pathname !== '/login');
}

test.describe('phone', () => {
    test.use({ viewport: { width: 375, height: 667 }, hasTouch: true, isMobile: true });

    test('coach: a row menu opened at the bottom of the screen stays on the screen', async ({ page }) => {
        await login(page);
        await page.goto('/programs');
        await page.locator('a[href$="/edit"]').first().click();
        await page.waitForURL(/\/programs\/\d+\/edit$/);
        await page.waitForLoadState('networkidle');

        // A long page: room for the menu below its button in the page, none on the screen (the button clears the
        // dev stack's debug toolbar).
        await page.evaluate(() => { document.body.style.paddingBottom = '1000px'; });
        const trigger = page.locator('[data-test="exercise-menu"]').first();
        await trigger.evaluate((button) => window.scrollBy(0, button.getBoundingClientRect().bottom - window.innerHeight + 96));
        const box = await trigger.boundingBox();
        await page.touchscreen.tap(box.x + box.width / 2, box.y + box.height / 2);

        const menu = page.locator('[data-slot="dropdown-menu-content"]:popover-open');
        await expect(menu).toBeVisible();
        const rect = await menu.evaluate((element) => element.getBoundingClientRect().toJSON());
        expect(rect.top).toBeGreaterThanOrEqual(0);
        expect(rect.bottom).toBeLessThanOrEqual(667);
    });
});

test('profile at 768 px: the language and load unit selects don\'t overlap', async ({ page }) => {
    await page.setViewportSize({ width: 768, height: 1024 });
    await login(page);
    await page.goto('/profile');

    const locale = await page.locator('#profile_locale').boundingBox();
    const unit = await page.locator('#profile_weightUnit').boundingBox();
    expect(locale.x + locale.width).toBeLessThan(unit.x);
});

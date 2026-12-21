// Behaviour of the Apple HIG pass that PHP tests can't see, run with the page walk (see playwright.config.mjs),
// on the browser.* accounts (BrowserWalkFixtures):
// - the header's title shows only once the page's <h1> has scrolled under it (page_title_controller.js);
// - a refused Live form puts the focus on its first invalid field (focus_invalid_controller.js);
// - on a phone, the tab bar leads to each section, and the first Tab stop skips to the content.
import { expect, test } from '@playwright/test';
import { ACCOUNTS, logIn } from './support/login.mjs';

test.use({ viewport: { width: 375, height: 667 }, hasTouch: true, isMobile: true });

// FrankenPHP's hot reload (dev stack only) would morph the page mid-test: left out, as in the page walk; so
// is the web debug toolbar of a dev stack, which would cover the tab bar.
test.beforeEach(async ({ page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
    await page.route(/\/_wdt\//, (route) => route.fulfill({ contentType: 'text/html', body: '' }));
    await logIn(page, ACCOUNTS.coach);
});

test('coach: the header title shows once the page title has scrolled away', async ({ page }) => {
    await page.goto('/exercises');
    await page.waitForLoadState('networkidle');
    const title = page.locator('[data-page-title-target="title"]');

    await expect(title).toHaveAttribute('aria-hidden', 'true');
    await page.locator('main h1').evaluate((h1) => window.scrollTo(0, h1.getBoundingClientRect().bottom + window.scrollY + 200));
    await expect(title).not.toHaveAttribute('aria-hidden', 'true');
    await expect(title).toBeInViewport();
});

test('coach: a refused form focuses its first invalid field', async ({ page }) => {
    await page.goto('/programs/new');
    await page.waitForLoadState('networkidle');

    await page.locator('main form button[type="submit"]').first().click();

    const name = page.locator('#program_name');
    await expect(name).toHaveAttribute('aria-invalid', 'true');
    await expect(name).toBeFocused();
    await expect(page.locator('main')).toContainText('Donnez un nom au programme.');
});

test('coach: the tab bar opens each section and marks the current one', async ({ page }) => {
    await page.goto('/');
    const tabBar = page.locator('[data-test="tab-bar"]');
    await expect(tabBar).toBeVisible();

    await tabBar.locator('[data-test="tab-athletes"]').click();
    await page.waitForURL('**/coaching/athletes');
    await expect(tabBar.locator('[data-test="tab-athletes"]')).toHaveAttribute('aria-current', 'page');

    await page.keyboard.press('Tab');
    await expect(page.locator('[data-test="skip-link"]')).toBeFocused();
    await expect(page.locator('[data-test="skip-link"]')).toBeInViewport();
});

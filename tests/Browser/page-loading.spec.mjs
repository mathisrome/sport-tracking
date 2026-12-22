// What a phone shows between a tap and the next page, which PHP tests can't see, in WebKit (an
// iPhone's Safari):
// - a skeleton of the page when it is slow to answer (page_loading_controller.js), never Turbo's blue bar;
// - a header title that stays hidden while the page's own <h1> is on screen (page_title_controller.js), also on
//   the copy of a visited page Turbo shows while it loads.
// Runs with the page walk (see playwright.config.mjs), on browser.coach (BrowserWalkFixtures).
import { expect, test } from '@playwright/test';
import { ACCOUNTS, logIn } from './support/login.mjs';

const title = '[data-page-title-target="title"]';
const skeleton = '[data-test="page-skeleton"]';

// Holds the answer to the next visits of a page for as long as the test wants.
async function hold(page, path) {
    let release;
    const released = new Promise((resolve) => (release = resolve));
    await page.route((url) => url.pathname === path, async (route) => {
        await released;
        await route.continue();
    });

    return release;
}

// The highest opacity of the header's title over the frames drawn from now on, whichever page is shown.
async function watchTitle(page) {
    await page.evaluate((selector) => {
        window.titleOpacity = 0;
        const watch = () => {
            const element = document.querySelector(selector);
            window.titleOpacity = Math.max(window.titleOpacity, element ? Number(getComputedStyle(element).opacity) : 0);
            requestAnimationFrame(watch);
        };
        watch();
    }, title);

    return () => page.evaluate(() => window.titleOpacity);
}

test.use({ browserName: 'webkit', viewport: { width: 375, height: 667 }, hasTouch: true, isMobile: true });

// FrankenPHP's hot reload (dev stack only) would morph the page mid-test: left out, as in the page walk; so
// is the web debug toolbar of a dev stack, which would cover the tab bar.
test.beforeEach(async ({ page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
    await page.route(/\/_wdt\//, (route) => route.fulfill({ contentType: 'text/html', body: '' }));
    await logIn(page, ACCOUNTS.coach);
    await page.goto('/exercises');
    await page.waitForLoadState('networkidle');
});

test('a slow page shows its skeleton, not the blue bar', async ({ page }) => {
    const release = await hold(page, '/programs');
    await page.locator('[data-test="tab-programs"]').tap();

    await expect(page.locator(skeleton)).toBeVisible();
    await expect(page.locator('main h1')).toBeHidden();
    await expect(page.locator('[data-test="tab-bar"]')).toBeVisible();
    // Turbo adds its bar 500 ms after the tap.
    await page.waitForTimeout(700);
    await expect(page.locator('.turbo-progress-bar')).toBeHidden();

    release();
    await page.waitForURL('**/programs');
    await expect(page.locator(skeleton)).toBeHidden();
    await expect(page.locator('main h1')).toBeVisible();
});

test('"Aller au contenu" moves within the page, without loading it again', async ({ page }) => {
    await hold(page, '/exercises');
    await page.locator('[data-test="skip-link"]').focus();
    await page.keyboard.press('Enter');
    await page.waitForTimeout(700);

    await expect(page).toHaveURL(/#main$/);
    await expect(page.locator(skeleton)).toBeHidden();
    await expect(page.locator('main h1')).toBeVisible();
});

test('a signed-out page dims while the next one is slow', async ({ page }) => {
    await page.context().clearCookies();
    await page.goto('/login');
    await page.waitForLoadState('networkidle');
    const release = await hold(page, '/');
    await page.locator('header a[href="/"]').tap();

    await expect(page.locator('main')).toHaveCSS('opacity', '0.5');
    release();
    await expect(page.locator('main')).toHaveCSS('opacity', '1');
});

test('signing out slowly shows the skeleton, and a lost network takes it away', async ({ page }) => {
    await page.goto('/profile');
    await page.waitForLoadState('networkidle');
    let release;
    const released = new Promise((resolve) => (release = resolve));
    await page.route((url) => url.pathname === '/logout', async (route) => {
        await released;
        await route.abort();
    });
    await page.locator('[data-test="profile-logout"] button').tap();

    await expect(page.locator(skeleton)).toBeVisible();
    release();
    await expect(page.locator(skeleton)).toBeHidden();
    await expect(page.locator('main h1')).toBeVisible();
});

test('a link within the same page starts no wait', async ({ page }) => {
    await page.context().clearCookies();
    await page.goto('/login');
    await page.waitForLoadState('networkidle');
    await hold(page, '/login');
    await page.locator('main a[href="#"]').first().tap();
    await page.waitForTimeout(700);

    await expect(page.locator('main')).toHaveCSS('opacity', '1');
});

test('changing language slowly dims the login page', async ({ page }) => {
    await page.context().clearCookies();
    await page.goto('/login');
    await page.waitForLoadState('networkidle');
    const release = await hold(page, '/locale/en');
    await page.locator('[data-test="locale-switcher"] button[lang="en"]').tap();

    await expect(page.locator('main')).toHaveCSS('opacity', '0.5');
    release();
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');
    await expect(page.locator('main')).toHaveCSS('opacity', '1');
});

test('the skeleton leaves no trace on the page left, nor on its scroll', async ({ page }) => {
    await page.evaluate(() => window.scrollTo(0, 300));
    await expect(page.locator(title)).not.toHaveAttribute('aria-hidden', 'true');
    const release = await hold(page, '/programs');
    await page.locator('[data-test="tab-programs"]').tap();
    await expect(page.locator(skeleton)).toBeInViewport();
    await expect(page.locator(title)).toBeHidden();
    release();
    await page.waitForURL('**/programs');
    await expect(page.locator(skeleton)).toBeHidden();
    // The new page's own scroll event, one frame later in WebKit: gone back before it, Turbo would take it for
    // the scroll of the page returned to. Nobody is that fast.
    await page.evaluate(() => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve))));

    await page.goBack();
    await page.waitForURL('**/exercises');
    await expect(page.locator('main h1')).toHaveCSS('visibility', 'visible');
    await expect(page.locator(skeleton)).toBeHidden();
    await expect.poll(() => page.evaluate(() => window.scrollY)).toBe(300);
    await expect(page.locator(title)).not.toHaveAttribute('aria-hidden', 'true');
});

for (const scrolled of [0, 300]) {
    test(`the header title doesn't flash on a page seen before, left at ${scrolled} px`, async ({ page }) => {
        await page.evaluate((top) => window.scrollTo(0, top), scrolled);
        if (scrolled > 0) {
            await expect(page.locator(title)).toHaveCSS('opacity', '1');
        }
        await page.locator('[data-test="tab-programs"]').tap();
        await page.waitForURL('**/programs');
        await page.waitForLoadState('networkidle');

        const highestOpacity = await watchTitle(page);
        const release = await hold(page, '/exercises');
        await page.locator('[data-test="tab-exercises"]').tap();
        // Turbo's copy of the page, shown while it loads: there at once, so no skeleton over it.
        await expect(page.locator('html[data-turbo-preview]')).toBeAttached();
        await page.waitForTimeout(700);
        await expect(page.locator(skeleton)).toBeHidden();
        release();
        await expect(page.locator('html[data-turbo-preview]')).not.toBeAttached();
        await page.waitForLoadState('networkidle');

        expect(await highestOpacity()).toBe(0);
        await expect(page.locator(title)).toHaveAttribute('aria-hidden', 'true');
    });
}

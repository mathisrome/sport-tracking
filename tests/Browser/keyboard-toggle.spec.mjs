// A4 · The load field's keyboard button (keyboard_toggle_controller.js), what PHP tests can't see: the field
// switches between the numeric keyboard and the full one (`inputmode`) and keeps the focus, through the
// temporary field that makes iOS Safari draw the new keyboard, which is gone afterwards. Chromium shows no
// keyboard: the iOS Simulator is where the keyboard itself was checked.
// Runs with the page walk (see playwright.config.mjs), on browser.sportif's session (BrowserWalkFixtures).
import { expect, test } from '@playwright/test';

test.use({ viewport: { width: 375, height: 667 }, hasTouch: true, isMobile: true });

// FrankenPHP's hot reload (dev stack only) would morph the page mid-test: left out, as in the page walk.
test.beforeEach(async ({ page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
});

test('athlete: the load field switches keyboards and keeps the focus', async ({ page }) => {
    await page.goto('/locale/fr');
    await page.goto('/login');
    await page.locator('#email').fill('browser.sportif@sport-tracking.test');
    await page.locator('#password').fill('password');
    await page.locator('form:not([data-test="locale-switcher"]) button[type="submit"]').click();
    await page.waitForURL((url) => url.pathname !== '/login');

    await page.goto('/');
    await page.locator('[data-test="workout-resume"]').click();
    await page.waitForURL(/\/sessions\/\d+$/);
    await page.waitForLoadState('networkidle');

    const row = page.locator('form:has([data-test="set-load"])').first();
    const load = row.locator('[data-test="set-load"]');
    const toggle = row.locator('[data-action~="keyboard-toggle#toggle"]');
    // Every focus of the page, in order: iOS only redraws the keyboard on a focus coming from another field.
    await page.evaluate(() => {
        window.focusLog = [];
        document.addEventListener('focusin', (event) => window.focusLog.push({
            proxy: 'keyboardToggleProxy' in event.target.dataset,
            test: event.target.dataset.test ?? null,
            inputMode: event.target.inputMode,
        }));
    });
    await load.focus();
    await expect(load).toHaveAttribute('inputmode', 'decimal');

    // Numeric to full, with the field already open; then back.
    for (const mode of ['text', 'decimal']) {
        await page.evaluate(() => { window.focusLog = []; });
        await toggle.tap();
        await expect(load).toHaveAttribute('inputmode', mode);
        await expect(load).toBeFocused();
        await expect(row.locator('[data-keyboard-toggle-proxy]')).toHaveCount(0);
        // The temporary field asking for the new keyboard had the focus first, then the load field.
        expect(await page.evaluate(() => window.focusLog)).toEqual([
            { proxy: true, test: null, inputMode: mode },
            { proxy: false, test: 'set-load', inputMode: mode },
        ]);
    }

    // Typed right after the tap, while the keyboard switches: nothing is lost, and the Live model gets it.
    const sent = page.waitForRequest((request) => request.url().includes('/_components/') && (request.postData() ?? '').includes('PDC'));
    await toggle.tap();
    await page.keyboard.type('PDC');
    await sent;
    await expect(load).toBeFocused();
    await page.keyboard.type('!');
    await expect(load).toHaveValue('PDC!');
});

test('athlete: a value typed before the switch keeps the new keyboard through the re-render', async ({ page }) => {
    await page.goto('/locale/fr');
    await page.goto('/login');
    await page.locator('#email').fill('browser.sportif@sport-tracking.test');
    await page.locator('#password').fill('password');
    await page.locator('form:not([data-test="locale-switcher"]) button[type="submit"]').click();
    await page.waitForURL((url) => url.pathname !== '/login');
    await page.goto('/');
    await page.locator('[data-test="workout-resume"]').click();
    await page.waitForURL(/\/sessions\/\d+$/);
    await page.waitForLoadState('networkidle');

    const row = page.locator('form:has([data-test="set-load"])').first();
    const load = row.locator('[data-test="set-load"]');
    await load.focus();
    await page.keyboard.type('8');
    await row.locator('[data-action~="keyboard-toggle#toggle"]').tap();
    await page.waitForLoadState('networkidle');
    await page.waitForTimeout(500);
    await expect(load).toHaveAttribute('inputmode', 'text');
    await expect(load).toBeFocused();
});

test('athlete: a label typed, then back to numbers, keeps the numeric keyboard through the re-render', async ({ page }) => {
    await page.goto('/locale/fr');
    await page.goto('/login');
    await page.locator('#email').fill('browser.sportif@sport-tracking.test');
    await page.locator('#password').fill('password');
    await page.locator('form:not([data-test="locale-switcher"]) button[type="submit"]').click();
    await page.waitForURL((url) => url.pathname !== '/login');
    await page.goto('/');
    await page.locator('[data-test="workout-resume"]').click();
    await page.waitForURL(/\/sessions\/\d+$/);
    await page.waitForLoadState('networkidle');

    const row = page.locator('form:has([data-test="set-load"])').nth(1);
    const load = row.locator('[data-test="set-load"]');
    const toggle = row.locator('[data-action~="keyboard-toggle#toggle"]');
    await load.focus();
    await toggle.tap();
    await expect(load).toBeFocused();
    await page.keyboard.type('PDC');
    // Leaving the field sends "PDC": the server renders the text keyboard for a label.
    const rerender = page.waitForResponse((response) => response.url().includes('/_components/'));
    await toggle.tap();
    await rerender;
    await page.waitForLoadState('networkidle');
    await expect(load).toHaveAttribute('inputmode', 'decimal');
    await expect(load).toBeFocused();
});

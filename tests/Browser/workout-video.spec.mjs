// A4 · The exercise drawer of a session (#24), opened from the card's menu (#23), what PHP tests can't see: the YouTube player is added
// only once the drawer opens, survives a re-render of the card, and goes away when it closes.
// Runs with the page walk (see playwright.config.mjs), on the data of src/DataFixtures/BrowserWalkFixtures.php:
// browser.sportif's session, whose exercise has a video and French instructions.
import { expect, test } from '@playwright/test';
import { ACCOUNTS, logIn } from './support/login.mjs';

// FrankenPHP's hot reload (dev stack only, base.html.twig) morphs the open page whenever a file changes
// under /app, which the other tests' traces and screenshots do (tests/Browser/results/): a morph would
// close the drawer or drop its player mid-test. Left out, as in the page walk (pages.spec.mjs, watch()).
test.beforeEach(async ({ page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
});

test('athlete: the exercise video loads only in the open drawer', async ({ page }) => {
    await logIn(page, ACCOUNTS.athlete);

    await page.goto('/');
    await page.locator('[data-test="workout-resume"]').click();
    await page.waitForURL(/\/sessions\/\d+$/);
    // In the card's menu (⋯), with "Last session".
    const menu = page.locator('[data-test="exercise-menu"]');
    const open = page.locator('[data-test="exercise-video-open"]');
    await expect(page.locator('iframe')).toHaveCount(0);

    await menu.click();
    await expect(open).toHaveText('Vidéo et consignes');
    await open.click();
    const drawer = page.locator('dialog[open][data-test="exercise-video-drawer"]');
    await expect(drawer.locator('iframe')).toHaveAttribute('src', /^https:\/\/www\.youtube-nocookie\.com\/embed\/[\w-]{11}$/);
    await expect(drawer.locator('[data-test="exercise-instructions"]')).toContainText('Omoplates serrées');

    // A re-render of the card while the drawer is open (a note saved, a set logged elsewhere) keeps the player.
    await page.evaluate(async () => {
        const { getComponent } = await import('@symfony/ux-live-component');
        const element = document.querySelector('[data-test="exercise-video-drawer"]').closest('[data-controller~="live"]');
        await (await getComponent(element)).render();
    });
    await expect(drawer.locator('iframe')).toHaveCount(1);

    await drawer.locator('[data-test="exercise-video-close"]').click();
    await expect(page.locator('iframe')).toHaveCount(0);
    // The menu's item is hidden again: the focus goes back to the menu's button.
    await expect(menu).toBeFocused();

    // Escape closes the drawer too (Drawer/Content, dialog#closeOnEscape), and gives the focus back the same way.
    await menu.click();
    await open.click();
    await expect(drawer.locator('iframe')).toHaveCount(1);
    // One layer at a time: an Escape already handled inside (a menu, a select, a combobox) leaves the drawer open.
    await drawer.locator('[data-test="exercise-video-close"]').evaluate((button) => {
        button.addEventListener('keydown', (event) => event.preventDefault(), { once: true });
        button.focus();
    });
    await page.keyboard.press('Escape');
    await expect(drawer).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(drawer).toHaveCount(0);
    await expect(menu).toBeFocused();
});

test('athlete: the last session opens from the card menu, even without Invoker Commands', async ({ page }) => {
    // A browser without Invoker Commands (Safari before 26.2): no `commandForElement`, and the items'
    // `command` taken away below, so that only the dialog-invoker fallback can open the drawer.
    await page.addInitScript(() => {
        delete HTMLButtonElement.prototype.commandForElement;
    });
    await logIn(page, ACCOUNTS.athlete);

    await page.goto('/');
    await page.locator('[data-test="workout-resume"]').click();
    await page.waitForURL(/\/sessions\/\d+$/);
    await page.locator('[data-test="exercise-previous-open"]').evaluate((item) => item.removeAttribute('command'));

    const menu = page.locator('[data-test="exercise-menu"]');
    await menu.click();
    await page.locator('[data-test="exercise-previous-open"]').click();
    const drawer = page.locator('dialog[open][data-test="exercise-previous-drawer"]');
    await expect(drawer).toBeVisible();
    await expect(drawer.getByRole('heading', { name: 'Dernière séance' })).toBeVisible();

    await drawer.locator('[data-test="exercise-previous-close"]').click();
    await expect(page.locator('dialog[open]')).toHaveCount(0);
    await expect(menu).toBeFocused();
});

for (const [device, width, height] of [['iPhone', 375, 667], ['iPad mini in portrait', 744, 1133]]) {
    test.describe(device, () => {
        test.use({ viewport: { width, height }, hasTouch: true, isMobile: true });

        test('athlete: a tap beside the drawer closes it', async ({ page }) => {
            await logIn(page, ACCOUNTS.athlete);
            await page.goto('/');
            await page.locator('[data-test="workout-resume"]').click();
            await page.waitForURL(/\/sessions\/\d+$/);

            await page.locator('[data-test="exercise-menu"]').tap();
            await page.locator('[data-test="exercise-previous-open"]').tap();
            const drawer = page.locator('dialog[open][data-test="exercise-previous-drawer"]');
            await expect(drawer).toBeInViewport({ ratio: 1 });

            await page.touchscreen.tap(width / 2, 40);
            await expect(page.locator('dialog[open]')).toHaveCount(0);
        });
    });
}

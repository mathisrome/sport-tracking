// A4 · The exercise drawer of a session (#24), what PHP tests can't see: the YouTube player is added
// only once the drawer opens, survives a re-render of the card, and goes away when it closes.
// Runs with the page walk (see playwright.config.mjs), on the data of src/DataFixtures/BrowserWalkFixtures.php:
// browser.sportif's session, whose exercise has a video and French instructions.
import { expect, test } from '@playwright/test';

test('athlete: the exercise video loads only in the open drawer', async ({ page }) => {
    await page.goto('/locale/fr');
    await page.goto('/login');
    await page.locator('#email').fill('browser.sportif@sport-tracking.test');
    await page.locator('#password').fill('password');
    await page.locator('form:not([data-test="locale-switcher"]) button[type="submit"]').click();
    await page.waitForURL((url) => url.pathname !== '/login');

    await page.goto('/');
    await page.locator('[data-test="workout-resume"]').click();
    await page.waitForURL(/\/sessions\/\d+$/);
    const open = page.locator('[data-test="exercise-video-open"]');
    await expect(open).toHaveText('Vidéo');
    await expect(page.locator('iframe')).toHaveCount(0);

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
    await expect(open).toBeFocused();
});

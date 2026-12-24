// A4 · The rest between two sets (#28), what PHP tests can't see: the set row and the rest bar are separate Live
// Components, the countdown is drawn by the browser from the server's end, and is right again after the phone
// slept or the page was reloaded.
// Runs with the page walk (see playwright.config.mjs), on browser.rest's session (BrowserWalkFixtures): one
// exercise, 3 sets, 90 s of rest. It leaves the session as it found it.
import { expect, test } from '@playwright/test';
import { ACCOUNTS, logIn } from './support/login.mjs';

test.use({ viewport: { width: 375, height: 667 }, hasTouch: true, isMobile: true });

// FrankenPHP's hot reload (dev stack only) would morph the page mid-test: left out, as in the page walk.
test.beforeEach(async ({ page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
});

test('athlete: the rest is started, counted down, extended and skipped', async ({ page }) => {
    await page.clock.install();
    await logIn(page, ACCOUNTS.rest);
    await page.goto('/');
    await page.waitForLoadState('networkidle');

    // Not fetched ahead when the pointer is over its link: the rest would count from that earlier time.
    const prefetched = [];
    page.on('request', (request) => request.headers()['x-sec-purpose'] === 'prefetch' && prefetched.push(request.url()));
    await page.locator('[data-test="workout-resume"]').hover();
    await page.clock.runFor(1000);
    expect(prefetched).toEqual([]);

    await page.locator('[data-test="workout-resume"]').click();
    await page.waitForURL(/\/sessions\/\d+$/);
    await page.waitForLoadState('networkidle');

    const bar = page.locator('[data-test="rest-bar"]');
    const time = bar.locator('[data-test="rest-time"]');
    const seconds = async () => {
        const [minutes, rest] = (await time.textContent()).trim().split(':').map(Number);
        return minutes * 60 + rest;
    };
    const row = page.locator('[data-test="set-work-1"]');
    const validate = async () => {
        await row.locator('[data-test="set-reps"]').fill('10');
        await row.locator('[data-test="set-load"]').fill('40');
        await row.locator('[data-test="set-rpe"]').fill('8');
        await row.locator('[data-test="set-validate"]').tap();
        await expect(row.locator('[data-test="set-readonly"]')).toBeVisible();
    };
    const remove = async () => {
        await row.locator('[data-test="set-edit"]').tap();
        await row.locator('[data-test="set-remove"]').tap();
        await expect(row.locator('[data-test="set-reps"]')).toHaveValue('');
    };

    await expect(bar.locator('button')).toHaveCount(0);
    await validate();
    await expect(bar.locator('[data-test="rest-start"]')).toHaveText('Lancer le repos : 1 min 30');
    // Inside the pinned bar: on screen without scrolling.
    await expect(bar.locator('[data-test="rest-start"]')).toBeInViewport({ ratio: 1 });

    // The keyboard never lands behind the pinned bar, taller with the rest (app.css).
    await page.addStyleTag({ content: '.sf-toolbar { display: none !important; }' });
    const nav = page.locator('[data-workout-nav]');
    let checked = 0;
    for (let i = 0; i < 40; i++) {
        await page.keyboard.press('Tab');
        const bottom = await page.evaluate(() => {
            const element = document.activeElement;
            return element.closest('[data-test="workout-player"]') && !element.closest('[data-workout-nav]') ? element.getBoundingClientRect().bottom : null;
        });
        if (null !== bottom) {
            checked++;
            expect(bottom).toBeLessThanOrEqual((await nav.boundingBox()).y);
        }
    }
    expect(checked).toBeGreaterThan(8);

    await bar.locator('[data-test="rest-start"]').tap();
    await expect(time).toBeVisible();
    await expect(bar.locator('[data-test="rest-extend"]')).toBeFocused();
    expect(await seconds()).toBeGreaterThan(80);
    expect(await seconds()).toBeLessThanOrEqual(90);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);
    for (const button of await bar.locator('button:visible').all()) {
        const { width, height } = await button.boundingBox();
        expect(Math.min(width, height)).toBeGreaterThanOrEqual(44);
    }

    // The page frozen for 30 s, then back: the time left followed.
    const before = await seconds();
    await page.clock.fastForward(30_000);
    await expect.poll(seconds).toBeLessThanOrEqual(before - 30);
    expect(await seconds()).toBeGreaterThan(before - 40);

    // The page morphed from the server's (hot reload): what the browser had added is gone, not the time left.
    const unmorphed = await seconds();
    await bar.locator('[data-test="rest-running"]').evaluate((element) => {
        element.setAttribute('data-rest-countdown-now-value', String(Number(element.dataset.restCountdownEndsAtValue) - 50_000));
        element.removeAttribute('data-rest-countdown-anchor-value');
    });
    await page.clock.runFor(1000);
    expect(unmorphed).toBeGreaterThan(50);
    expect(await seconds()).toBeGreaterThan(45);
    expect(await seconds()).toBeLessThanOrEqual(50);

    // Every tap counts.
    const left = await seconds();
    await bar.locator('[data-test="rest-extend"]').tap();
    await bar.locator('[data-test="rest-extend"]').tap();
    await expect.poll(seconds).toBeGreaterThan(left + 15);

    // Reloaded, the server's time is back (the browser's clock was moved forward, not the server's).
    await page.reload();
    await page.waitForLoadState('networkidle');
    expect(await seconds()).toBeGreaterThan(90);
    expect(await seconds()).toBeLessThanOrEqual(120);

    // The end: the bar says so, without a request.
    await bar.locator('[data-test="rest-extend"]').focus();
    await page.clock.fastForward(121_000);
    await expect(bar.locator('[data-test="rest-label"]')).toHaveText('Repos terminé');
    await expect(bar.locator('button:visible')).toHaveCount(0);
    await expect(bar.locator('[role="group"]')).toBeFocused();

    await page.reload();
    await page.waitForLoadState('networkidle');
    await bar.locator('[data-test="rest-skip"]').tap();
    await expect(bar.locator('[data-test="rest-running"]')).toHaveCount(0);
    await expect(bar.locator('[data-test="rest-announcement"]')).toHaveText('Repos passé');
    await expect(bar.locator('[role="group"]')).toBeFocused();
    await remove();
    await expect(bar.locator('button')).toHaveCount(0);
});

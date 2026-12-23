// A3 · The sliders of the check-in before a session (#35), what PHP tests can't see: a slider moved with the
// keyboard, the mouse or a finger says its rating and is sent with the save, "not set" is not a rating, and a finger
// scrolling the page over a slider rates nothing.
// Runs with the page walk (see playwright.config.mjs), on browser.sportif's session in progress. Nothing stays
// saved: each save is answered here with an error.
import { expect, test } from '@playwright/test';
import { ACCOUNTS, logIn } from './support/login.mjs';

test.beforeEach(async ({ page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
});

async function openCheckIn(page) {
    await logIn(page, ACCOUNTS.athlete);
    await page.goto('/');
    await page.locator('[data-test="workout-resume"]').click();
    await page.waitForURL(/\/sessions\/\d+$/);
    await page.goto(`${page.url()}/check-in`);
    await page.waitForLoadState('networkidle');
    await page.addStyleTag({ content: '.sf-toolbar { display: none !important; }' });
}

const rating = (page, name) => {
    const row = page.locator(`[data-test="rating-${name}"]`);

    return { slider: row.locator('[data-slot="slider"]'), thumb: row.getByRole('slider'), output: row.locator('[data-rating-target="output"]') };
};

test('athlete: the ratings given are said, and sent with the save', async ({ page }) => {
    await openCheckIn(page);
    const mood = rating(page, 'mood');
    await expect(mood.thumb).toHaveAttribute('aria-valuetext', 'Non renseigné');

    await mood.thumb.focus();
    await page.keyboard.press('ArrowRight');
    await page.keyboard.press('ArrowRight');
    await expect(mood.output).toHaveText('2/5, mauvais');
    await expect(mood.thumb).toHaveAttribute('aria-valuetext', '2/5, mauvais');

    const sleep = rating(page, 'sleep');
    const box = await sleep.slider.boundingBox();
    await sleep.slider.click({ position: { x: box.width * 0.8, y: 2 } });
    await expect(sleep.output).toHaveText('4/5, bon');

    const [body] = await Promise.all([
        page.waitForRequest('**/_components/WellnessCheckInForm/save').then((request) => request.postData()),
        page.route('**/_components/WellnessCheckInForm/save', (route) => route.fulfill({ status: 500, contentType: 'text/html', body: 'stopped by the test' })),
        page.locator('[data-test="wellness-save"]').click(),
    ]);
    expect(body).toMatch(/"wellness_check_in\.mood":"2"/);
    expect(body).toMatch(/"wellness_check_in\.sleep":"4"/);
});

test('athlete: Back reads the check-in again, never ratings the form no longer holds', async ({ page }) => {
    await openCheckIn(page);
    const mood = rating(page, 'mood');
    await mood.thumb.focus();
    await page.keyboard.press('End');
    await expect(mood.output).toHaveText('5/5, très bon');
    await page.locator('[data-test="wellness-skip"]').click();
    await page.waitForURL(/\/sessions\/\d+$/);
    await page.goBack();
    await page.waitForURL(/\/check-in$/);
    await expect(mood.output).toHaveText('Non renseigné');
});

test.describe('with a finger', () => {
    test.use({ viewport: { width: 375, height: 667 }, hasTouch: true, isMobile: true });

    test('athlete: a tap rates, scrolling over a slider does not', async ({ page }) => {
        await openCheckIn(page);
        const energy = rating(page, 'energy');
        const box = await energy.slider.boundingBox();
        expect(Math.round(box.height)).toBeGreaterThanOrEqual(44);
        const x = box.x + box.width * 0.6;
        const y = box.y + box.height / 2;

        // Real touches (not a page script's events), so that the browser takes the scroll over from the page.
        const cdp = await page.context().newCDPSession(page);
        const touch = (type, touchPoints) => cdp.send('Input.dispatchTouchEvent', { type, touchPoints });
        await touch('touchStart', [{ x, y }]);
        for (let i = 1; i <= 10; i++) {
            await touch('touchMove', [{ x, y: y - i * 15 }]);
        }
        await touch('touchEnd', []);
        await expect.poll(() => page.evaluate(() => window.scrollY)).toBeGreaterThan(0);
        await expect(energy.output).toHaveText('Non renseigné');

        // From the thumb's edge, drifting sideways before the browser takes the gesture: back where it was.
        await energy.thumb.evaluate((thumb) => thumb.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true, pointerType: 'touch' })));
        await page.evaluate((clientX) => window.dispatchEvent(new PointerEvent('pointermove', { clientX, pointerType: 'touch' })), x);
        await expect(energy.output).toHaveText('3/5, moyen');
        await page.evaluate(() => window.dispatchEvent(new PointerEvent('pointercancel', { pointerType: 'touch' })));
        await expect(energy.output).toHaveText('Non renseigné');

        await energy.slider.scrollIntoViewIfNeeded();
        await energy.slider.tap({ position: { x: box.width * 0.6, y: 4 } });
        await expect(energy.output).toHaveText('3/5, moyen');
    });
});

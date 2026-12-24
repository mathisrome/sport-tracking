// The bar at the bottom of a phone never covers what the keyboard is on: scroll-padding-bottom (app.css), and
// tab_bar_controller.js for Safari, which ignores it when the focus moves. In WebKit, where both are needed.
// Runs with the page walk (see playwright.config.mjs), on the sessions of browser.sportif and browser.rest (BrowserWalkFixtures).
import { expect, test } from '@playwright/test';
import { ACCOUNTS, logIn } from './support/login.mjs';

test.use({ browserName: 'webkit' });

// FrankenPHP's hot reload (dev stack only) would morph the page mid-test: left out, as in the page walk.
test.beforeEach(async ({ page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
    await page.route(/\/_wdt\//, (route) => route.fulfill({ contentType: 'text/html', body: '' }));
});

// Which field falls behind the bar depends on where the scroll stops: several heights of iPhone.
for (const height of [667, 740, 812, 874]) {
    test.describe(`iPhone ${height} px high`, () => {
        test.use({ viewport: { width: 375, height } });

        test('the keyboard focus never goes behind the tab bar', async ({ page }) => {
            await logIn(page, ACCOUNTS.athlete);
            await page.goto('/profile');
            await page.waitForLoadState('networkidle');
            await page.addStyleTag({ content: '.sf-toolbar { display: none !important; }' });

            const covered = [];
            let last;
            for (let i = 0; i < 80 && last !== 'logout'; i++) {
                await page.keyboard.press('Tab');
                const focused = await page.evaluate(() => {
                    const element = document.activeElement;
                    if (!element?.closest('main')) {
                        return null;
                    }
                    const bar = document.querySelector('[data-test="tab-bar"]').getBoundingClientRect();

                    return {
                        name: element.closest('[data-test="profile-logout"]') ? 'logout' : element.id || element.textContent.trim(),
                        covered: element.getBoundingClientRect().bottom > bar.top,
                    };
                });
                last = focused?.name;
                if (focused?.covered) {
                    covered.push(focused.name);
                }
            }

            expect(last).toBe('logout');
            expect(covered).toEqual([]);
        });

        // Played full screen, or corrected once over: there, the session's bar sits above the tab bar.
        for (const [state, email, open] of [
            ['being played', ACCOUNTS.athlete, async (page) => {
                await page.goto('/');
                await page.locator('[data-test="workout-resume"]').click();
            }],
            ['being corrected', ACCOUNTS.rest, async (page) => {
                await page.goto('/sessions?status=completed');
                await page.locator('[data-test="history-open"]').first().click();
                await page.locator('[data-test="workout-recap-detail"]').click();
            }],
        ]) test(`nor behind the bar of a session ${state}`, async ({ page }) => {
            await logIn(page, email);
            await open(page);
            await page.locator('[data-workout-nav]').waitFor();
            await page.waitForLoadState('networkidle');
            await page.addStyleTag({ content: '.sf-toolbar { display: none !important; }' });

            const covered = [];
            let checked = 0;
            for (let i = 0; i < 40; i++) {
                await page.keyboard.press('Tab');
                const focused = await page.evaluate(() => {
                    const element = document.activeElement;
                    if (!element?.closest('[data-test="workout-player"]') || element.closest('[data-workout-nav]')) {
                        return null;
                    }

                    return {
                        name: element.id || element.textContent.trim(),
                        covered: element.getBoundingClientRect().bottom > document.querySelector('[data-workout-nav]').getBoundingClientRect().top,
                    };
                });
                if (focused) {
                    checked++;
                    if (focused.covered) {
                        covered.push(focused.name);
                    }
                }
            }

            expect(checked).toBeGreaterThan(8);
            expect(covered).toEqual([]);
        });
    });
}

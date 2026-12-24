// The program editor on a phone, what PHP tests can't see: where its lines break. A value of an exercise's row
// ("Échauffement 1-2") never breaks at its hyphen, and the fields of the panel stay level in both languages.
// On the program's own page, a long exercise name wraps instead of being cut.
// Runs with the page walk (see playwright.config.mjs), on browser.coach's program for browser.sportif
// (BrowserWalkFixtures); it stores nothing.
import { expect, test } from '@playwright/test';
import { ACCOUNTS, logIn } from './support/login.mjs';

test.use({ viewport: { width: 375, height: 667 }, hasTouch: true, isMobile: true });

// FrankenPHP's hot reload (dev stack only) would morph the page mid-test: left out, as in the page walk.
test.beforeEach(async ({ page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
});

for (const locale of ['fr', 'en']) {
    test(`coach: values and fields hold on their line (${locale})`, async ({ page }) => {
        await logIn(page, ACCOUNTS.coach, locale);
        await page.goto('/programs');
        await page.getByRole('link', { name: 'Browser check', exact: true }).click();
        await page.waitForURL(/\/programs\/\d+/);
        if (!page.url().endsWith('/edit')) {
            await page.goto(`${page.url().replace(/[?#].*$/, '')}/edit`);
        }
        await page.waitForLoadState('networkidle');

        const meta = page.locator('[data-test="exercise-meta"]').first();
        await expect(meta).toContainText('1-2');
        // At every width a phone's column may have, the range is on one line, whatever markup holds it.
        const broken = await meta.evaluate((element) => {
            const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
            while (walker.nextNode() && !walker.currentNode.data.includes('1-2'));
            const text = walker.currentNode;
            const range = document.createRange();
            range.setStart(text, text.data.indexOf('1-2'));
            range.setEnd(text, text.data.indexOf('1-2') + 3);
            const found = [];
            for (let width = 120; width <= 300; width++) {
                element.style.width = `${width}px`;
                if (new Set([...range.getClientRects()].map(({ top }) => Math.round(top))).size !== 1) {
                    found.push(width);
                }
            }
            element.style.width = '';

            return found;
        });
        expect(broken).toEqual([]);

        await page.locator('[data-test="exercise-name"]').first().tap();
        const top = async (field) => (await page.locator(`[name="prescription[${field}]"]`).boundingBox()).y;
        await expect(page.locator('[name="prescription[targetRpe]"]')).toBeVisible();
        expect(await top('targetRpe')).toBeCloseTo(await top('percentRm'), 0);
        expect(await top('targetRpe')).toBeCloseTo(await top('tempo'), 0);
    });
}

test('athlete: a long exercise name is shown whole on the program', async ({ page }) => {
    await logIn(page, ACCOUNTS.athlete);
    await page.goto('/programs');
    await page.getByRole('link', { name: 'Browser check', exact: true }).click();
    await page.waitForURL(/\/programs\/\d+/);
    await page.waitForLoadState('networkidle');

    const name = page.locator('[data-test="exercise-name"]').first();
    await expect(name).toBeVisible();
    const cut = await name.evaluate((element) => {
        element.textContent = 'Développé incliné aux haltères en prise neutre avec pause en bas';

        return element.scrollWidth > element.clientWidth || element.scrollHeight > element.clientHeight;
    });
    expect(cut).toBe(false);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);
});

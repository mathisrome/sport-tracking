// The program editor on a wide screen, what PHP tests can't see: the dialog that confirms a day's removal counts
// the exercises just added or removed, and the column headers sit above their values, with a mouse and on a
// touch screen (its buttons are wider). Runs with the page walk (see playwright.config.mjs), on browser.coach's
// own program (BrowserWalkFixtures): each test works on a day it adds, then removes.
import { expect, test } from '@playwright/test';
import { ACCOUNTS, logIn } from './support/login.mjs';

// FrankenPHP's hot reload (dev stack only) would morph the page mid-test: left out, as in the page walk.
test.beforeEach(async ({ page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
});

// Both tests add a day to the same week: one after the other.
test.describe.configure({ mode: 'serial' });

async function openNewDay(page) {
    await logIn(page, ACCOUNTS.coach);
    await page.goto('/programs');
    await page.getByRole('link', { name: 'Browser check (coach)', exact: true }).click();
    await page.waitForURL(/\/programs\/\d+/);
    if (!page.url().includes('/edit')) {
        await page.goto(`${page.url().replace(/[?#].*$/, '')}/edit`);
    }
    await page.waitForLoadState('networkidle');
    await page.addStyleTag({ content: '.sf-toolbar { display: none !important; }' });
    const tabs = page.getByRole('tab');
    const count = await tabs.count();
    await page.locator('[data-test="day-add"]').click();
    await expect(tabs).toHaveCount(count + 1);
    await expect(page.locator('[data-test="exercises-empty"]')).toBeVisible();

    return count;
}

/** Adds the first exercise of the library, then closes its panel. */
async function addExercise(page) {
    await page.locator('[data-add-exercise]').click();
    await page.locator('[data-test^="exercise-option-"]').first().click();
    await expect(page.locator('[name="prescription[sets]"]')).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(page.locator('[data-test="exercise-panel"]')).toHaveCount(0);
}

async function removeDay(page, count) {
    await page.locator('[data-test="day-remove"]').click();
    await page.locator('[data-test="day-remove-confirm"]').click();
    await expect(page.getByRole('tab')).toHaveCount(count);
}

test('coach: the dialog that removes a day counts its exercises as they are now', async ({ page }) => {
    const count = await openNewDay(page);
    const dialog = page.getByRole('dialog', { name: 'Supprimer' });
    const expectCount = async (text) => {
        await page.locator('[data-test="day-remove"]').click();
        await expect(dialog).toContainText(text);
        await dialog.getByRole('button', { name: 'Annuler' }).click();
        await expect(dialog).toBeHidden();
    };

    await expectCount('Ce jour ne contient aucun exercice.');
    await addExercise(page);
    await expectCount('Son exercice sera supprimé aussi.');
    await addExercise(page);
    await expectCount('Ses 2 exercices seront supprimés aussi.');
    await page.locator('[data-test="exercise-menu"]').first().click();
    await page.locator('[data-test="exercise-remove"]').first().click();
    await expect(page.locator('[data-test="exercise-removed"]')).toBeVisible();
    await expectCount('Son exercice sera supprimé aussi.');
    await page.locator('[data-test="exercise-undo"]').click();
    await expect(page.locator('[data-test="exercise-removed"]')).toHaveCount(0);
    await expectCount('Ses 2 exercices seront supprimés aussi.');

    await removeDay(page, count);
});

for (const [name, use] of [
    ['a mouse', { viewport: { width: 1280, height: 900 } }],
    ['a touch screen', { viewport: { width: 1280, height: 900 }, hasTouch: true, isMobile: true }],
]) {
    test.describe(name, () => {
        test.use(use);

        test(`coach: the column headers sit above their values with ${name}`, async ({ page }) => {
            const count = await openNewDay(page);
            await addExercise(page);
            expect(await page.evaluate(() => matchMedia('(pointer: coarse)').matches)).toBe(name === 'a touch screen');

            // The columns of the header, then of the row: name, sets × reps, tempo, rest, intensity.
            const lefts = (selector) => page.locator(selector).first().evaluate((row) => [...row.children].slice(1, 6).map((cell) => Math.round(cell.getBoundingClientRect().left)));
            await expect(page.locator('[data-test="exercise-columns"]')).toBeVisible();
            expect(await lefts('[data-test="exercise-columns"]')).toEqual(await lefts('[data-test="exercise-rows"] > li'));

            await removeDay(page, count);
        });
    });
}

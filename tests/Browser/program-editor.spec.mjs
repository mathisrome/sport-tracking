// The program editor on a wide screen, what PHP tests can't see: the dialog that confirms a day's removal counts
// the exercises just added or removed, the column headers sit above their values, with a mouse and on a
// touch screen (its buttons are wider), the keyboard keeps its place when an exercise is removed or restored, and a
// percentage stays with its sign. Runs with the page walk (see playwright.config.mjs), on browser.coach's
// own program (BrowserWalkFixtures): each test works on a day it adds, then removes.
import { expect, test } from '@playwright/test';
import { ACCOUNTS, logIn } from './support/login.mjs';

// FrankenPHP's hot reload (dev stack only) would morph the page mid-test: left out, as in the page walk.
test.beforeEach(async ({ page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
});

// Every test adds a day to the same week: one after the other.
test.describe.configure({ mode: 'serial' });

async function openNewDay(page, locale = 'fr') {
    await logIn(page, ACCOUNTS.coach, locale);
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

test('coach: the keyboard keeps its place when an exercise is removed, then restored', async ({ page }) => {
    const count = await openNewDay(page);
    const field = page.locator('[data-add-exercise]');
    const menus = page.locator('[data-test="exercise-menu"]');
    const undo = page.locator('[data-test="exercise-undo"]');
    const removeSecond = async () => {
        await menus.nth(1).focus();
        await page.keyboard.press('Enter');
        await page.keyboard.press('End');
        await expect(page.locator('[data-test="exercise-remove"]').nth(1)).toBeFocused();
        await page.keyboard.press('Enter');
        await expect(menus).toHaveCount(1);
    };
    // The field, emptied at once, shows that the exercise is being added.
    let add;
    const adding = new Promise((resolve) => { add = resolve; });
    await page.route(/\/_components\/ProgramDayExercises\/add/, async (route) => {
        await adding;
        await route.continue();
    });
    const spinner = page.locator('[data-test="exercise-adding"]');
    await expect(spinner).toBeHidden();
    await field.click();
    await page.locator('[data-test^="exercise-option-"]').first().click();
    await expect(spinner).toBeVisible();
    await expect(field).toHaveValue('');
    add();
    await expect(page.locator('[name="prescription[sets]"]')).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(page.locator('[data-test="exercise-panel"]')).toHaveCount(0);
    await expect(spinner).toBeHidden();
    await expect(field).toHaveValue('');
    await page.unroute(/\/_components\/ProgramDayExercises\/add/);
    await addExercise(page);
    await expect(field).toHaveValue('');

    // "Undo" takes the focus of the row gone; undone, the menu of the exercise restored takes it back.
    await removeSecond();
    await expect(undo).toBeFocused();
    await expect(field).toHaveValue('');
    await page.keyboard.press('Enter');
    await expect(menus).toHaveCount(2);
    await expect(menus.nth(1)).toBeFocused();
    await expect(field).toHaveValue('');

    // The field holds no choice: opened then left, it stays empty.
    await field.click();
    await page.keyboard.press('Tab');
    await expect(field).toHaveValue('');

    // Already typing in the field when the answer comes: the focus and the text stay there.
    let release;
    const held = new Promise((resolve) => { release = resolve; });
    await page.route(/\/_components\/ProgramDayExercises\/remove/, async (route) => {
        await held;
        await route.continue();
    });
    await menus.nth(1).click();
    await page.locator('[data-test="exercise-remove"]').nth(1).click();
    await field.fill('dev');
    release();
    await expect(menus).toHaveCount(1);
    await expect(field).toBeFocused();
    await expect(field).toHaveValue('dev');
    await page.keyboard.press('Escape');
    await page.unroute(/\/_components\/ProgramDayExercises\/remove/);

    // Already in another exercise's menu when the answer comes: the focus stays there.
    await undo.click();
    await expect(menus).toHaveCount(2);
    let answer;
    const waiting = new Promise((resolve) => { answer = resolve; });
    await page.route(/\/_components\/ProgramDayExercises\/remove/, async (route) => {
        await waiting;
        await route.continue();
    });
    const sent = page.waitForRequest(/\/_components\/ProgramDayExercises\/remove/);
    await menus.nth(1).click();
    await page.locator('[data-test="exercise-remove"]').nth(1).click();
    await sent;
    await menus.first().focus();
    await page.keyboard.press('Enter');
    const edit = page.locator('[data-test="exercise-edit"]').first();
    await expect(edit).toBeFocused();
    answer();
    await expect(undo).toBeVisible();
    await expect(edit).toBeFocused();
    await page.keyboard.press('Escape');
    await page.unroute(/\/_components\/ProgramDayExercises\/remove/);

    // A list longer than the screen: "Undo", under it, comes into view with the focus.
    await undo.click();
    await expect(menus).toHaveCount(2);
    await page.setViewportSize({ width: 1280, height: 420 });
    await menus.first().focus();
    await menus.first().evaluate((element) => element.scrollIntoView({ block: 'end' }));
    await page.keyboard.press('Enter');
    await page.keyboard.press('End');
    await page.keyboard.press('Enter');
    await expect(undo).toBeFocused();
    await expect(undo).toBeInViewport({ ratio: 1 });

    // With a pointer too: it is the only sign of the removal.
    await undo.click();
    await expect(menus).toHaveCount(2);
    await menus.first().evaluate((element) => element.scrollIntoView({ block: 'end' }));
    await menus.first().click();
    await page.locator('[data-test="exercise-remove"]').first().click();
    await expect(undo).toBeInViewport({ ratio: 1 });

    await removeDay(page, count);
});

for (const locale of ['fr', 'en']) {
    test(`coach: a percentage of the maximum stays with its sign (${locale})`, async ({ page }) => {
        const count = await openNewDay(page, locale);
        await addExercise(page);
        await page.locator('[data-test="exercise-name"]').first().click();
        await page.locator('[name="prescription[targetRpe]"]').fill('8.5');
        await page.locator('[name="prescription[percentRm]"]').fill('75');
        await page.locator('[name="prescription[percentRm]"]').press('Enter');
        const cell = page.locator('[data-test="exercise-intensity"]').first();
        await expect(cell).toContainText('75');
        await page.keyboard.press('Escape');
        await expect(page.locator('[data-test="exercise-panel"]')).toHaveCount(0);

        // From the first digit to the sign: one line, whatever width the column has.
        const broken = await cell.evaluate((element) => {
            const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
            while (walker.nextNode() && !walker.currentNode.data.includes('75'));
            const text = walker.currentNode;
            const range = document.createRange();
            range.setStart(text, text.data.indexOf('75'));
            range.setEnd(text, text.data.indexOf('%') + 1);
            const found = [];
            for (let width = 60; width <= 160; width++) {
                element.style.width = `${width}px`;
                if (new Set([...range.getClientRects()].map(({ top }) => Math.round(top))).size !== 1) {
                    found.push(width);
                }
            }
            element.style.width = '';

            return found;
        });
        expect(broken).toEqual([]);

        await removeDay(page, count);
    });
}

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

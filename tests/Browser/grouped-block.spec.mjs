// A4 · A grouped block (#22), what PHP tests can't see: its cards and its rounds are separate Live Components,
// kept in step by events (an exercise skipped leaves the rounds, a set deleted takes its added row with it),
// and a value typed in a round survives their re-renders.
// Runs with the page walk (see playwright.config.mjs), on browser.superset's session (BrowserWalkFixtures):
// A has 3 sets and no rest, B has 2 sets and 90 s, C is a block of its own. It leaves the session as it found it.
import { expect, test } from '@playwright/test';
import { ACCOUNTS, logIn } from './support/login.mjs';

test.use({ viewport: { width: 375, height: 667 }, hasTouch: true, isMobile: true });

// FrankenPHP's hot reload (dev stack only) would morph the page mid-test: left out, as in the page walk.
test.beforeEach(async ({ page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
});

async function openSession(page) {
    await logIn(page, ACCOUNTS.superset);
    await page.goto('/');
    await page.locator('[data-test="workout-resume"]').click();
    await page.waitForURL(/\/sessions\/\d+$/);
    await page.waitForLoadState('networkidle');
}

// One session for every test: one after the other.
test.describe.configure({ mode: 'serial' });

test('athlete: a superset is entered round by round', async ({ page }) => {
    await openSession(page);

    const letters = page.locator('[data-test="round-step-letter"]');
    const step = (position, number) => page.locator(`[data-test="round-step-${position}-${number}"]`);
    await expect(letters).toHaveText(['A', 'B', 'A', 'B', 'A']);
    await expect(step(1, 1).locator('[data-test="round-step-transition"]')).toHaveText('Enchaîner avec B');
    await expect(step(2, 1).locator('[data-test="round-step-transition"]')).toHaveText('Repos : 1 min 30');
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);
    // Touch targets of 44 px (docs/ux-guidelines.md).
    for (const button of await page.locator('[data-test="session-rounds"] button:visible, [data-test="exercise-menu"]').all()) {
        const { width, height } = await button.boundingBox();
        expect(Math.min(width, height)).toBeGreaterThanOrEqual(44);
    }

    // Skipping B from its card takes it out of the rounds; what was typed for A stays.
    await step(1, 1).locator('[data-test="set-reps"]').fill('12');
    const menuB = page.locator('[data-test="exercise-menu"]').nth(1);
    await menuB.tap();
    await page.locator('[data-test="exercise-skip"]:visible').tap();
    await expect(letters).toHaveText(['A', 'A', 'A']);
    await expect(page.locator('[role="menu"]:visible')).toHaveCount(0);
    await expect(step(1, 1).locator('[data-test="set-reps"]')).toHaveValue('12');
    await menuB.tap();
    await page.locator('[data-test="exercise-unskip"]:visible').tap();
    await expect(letters).toHaveText(['A', 'B', 'A', 'B', 'A']);
    await expect(step(1, 1).locator('[data-test="set-reps"]')).toHaveValue('12');

    // Values typed for B, not validated: skipping it asks first, and keeps them when refused.
    const answers = [];
    page.on('dialog', (dialog) => (answers.shift() ? dialog.accept() : dialog.dismiss()));
    await step(2, 1).locator('[data-test="set-reps"]').fill('9');
    answers.push(false);
    await menuB.tap();
    await page.locator('[data-test="exercise-skip"]:visible').tap();
    await expect.poll(() => answers.length).toBe(0);
    await expect(step(2, 1).locator('[data-test="set-reps"]')).toHaveValue('9');
    await expect(letters).toHaveText(['A', 'B', 'A', 'B', 'A']);
    answers.push(true);
    await page.locator('[data-test="exercise-skip"]:visible').tap();
    await expect(letters).toHaveText(['A', 'A', 'A']);
    expect(answers).toHaveLength(0);
    await menuB.tap();
    await page.locator('[data-test="exercise-unskip"]:visible').tap();

    // A set added to B lands in round 3, is logged, then deleted: its row goes away.
    await page.locator('[data-test="round-add-2"]').tap();
    await expect(letters).toHaveText(['A', 'B', 'A', 'B', 'A', 'B']);
    await step(2, 3).locator('[data-test="set-reps"]').fill('10');
    await step(2, 3).locator('[data-test="set-load"]').fill('20');
    await step(2, 3).locator('[data-test="set-rpe"]').fill('8');
    await step(2, 3).locator('[data-test="set-validate"]').tap();
    await expect(step(2, 3).locator('[data-test="set-readonly"]')).toBeVisible();
    await expect(page.locator('[data-test="round-remove-2-3"]')).toHaveCount(0);
    await step(2, 3).locator('[data-test="set-edit"]').tap();
    await step(2, 3).locator('[data-test="set-remove"]').tap();
    await expect(letters).toHaveText(['A', 'B', 'A', 'B', 'A']);
    await expect(page.locator('[data-test="round-add-2"]')).toBeFocused();
});

test('athlete: leaving a block with values typed but not validated asks first', async ({ page }) => {
    await openSession(page);
    const asked = [];
    let accept = false;
    page.on('dialog', (dialog) => {
        asked.push(dialog.message());
        return accept ? dialog.accept() : dialog.dismiss();
    });
    const reps = page.locator('[data-test="set-reps"]').first();
    const progress = page.locator('[data-test="workout-progress"]');

    await reps.fill('11');
    await page.locator('[data-test="workout-next"]').tap();
    await expect.poll(() => asked.length).toBe(1);
    await page.locator('[data-test="workout-pause"]').tap();
    await expect.poll(() => asked.length).toBe(2);
    await expect(progress).toHaveText('Bloc 1/2');
    await expect(reps).toHaveValue('11');

    accept = true;
    await page.locator('[data-test="workout-next"]').tap();
    await expect(progress).toHaveText('Bloc 2/2');
    expect(asked).toHaveLength(3);

    // A "Validate" refused leaves the values unsaved: "Skip" and the next block still ask.
    accept = false;
    await page.locator('[data-test="workout-previous"]').tap();
    await expect(progress).toHaveText('Bloc 1/2');
    const row = page.locator('[data-test="round-step-1-1"]');
    await row.locator('[data-test="set-reps"]').fill('12');
    await row.locator('[data-test="set-validate"]').tap();
    await expect(row.locator('[data-test="set-errors"]')).toBeVisible();
    await page.locator('[data-test="exercise-menu"]').first().tap();
    await page.locator('[data-test="exercise-skip"]:visible').tap();
    await expect.poll(() => asked.length).toBe(4);
    await expect(row.locator('[data-test="set-reps"]')).toHaveValue('12');
    await page.keyboard.press('Escape');
    await page.locator('[data-test="workout-next"]').tap();
    await expect.poll(() => asked.length).toBe(5);

    // Once stored, nothing is lost: no question, nor after "Edit" without a change.
    await row.locator('[data-test="set-load"]').fill('20');
    await row.locator('[data-test="set-rpe"]').fill('8');
    await row.locator('[data-test="set-validate"]').tap();
    await expect(row.locator('[data-test="set-readonly"]')).toBeVisible();
    await row.locator('[data-test="set-edit"]').tap();
    await expect(row.locator('[data-test="set-remove"]')).toBeVisible();
    await page.locator('[data-test="workout-next"]').tap();
    await expect(progress).toHaveText('Bloc 2/2');
    expect(asked).toHaveLength(5);
    await page.locator('[data-test="workout-previous"]').tap();
    await expect(progress).toHaveText('Bloc 1/2');
    await row.locator('[data-test="set-edit"]').tap();
    await row.locator('[data-test="set-remove"]').tap();
    await expect(row.locator('[data-test="set-reps"]')).toHaveValue('');
    await page.locator('[data-test="workout-next"]').tap();
    await expect(progress).toHaveText('Bloc 2/2');

    // A set edited, then deleted: its row stays, empty, and nothing is lost. Same for a value erased.
    accept = false;
    const logAndEdit = async () => {
        await page.locator('[data-test="workout-previous"]').tap();
        await expect(progress).toHaveText('Bloc 1/2');
        await row.locator('[data-test="set-reps"]').fill('12');
        await row.locator('[data-test="set-load"]').fill('20');
        await row.locator('[data-test="set-rpe"]').fill('8');
        await row.locator('[data-test="set-validate"]').tap();
        await row.locator('[data-test="set-edit"]').tap();
        await expect(row.locator('[data-test="set-remove"]')).toBeVisible();
        await row.locator('[data-test="set-reps"]').fill('9');
    };
    await logAndEdit();
    await row.locator('[data-test="set-remove"]').tap();
    await expect(row.locator('[data-test="set-reps"]')).toHaveValue('');
    await row.locator('[data-test="set-load"]').fill('20');
    await row.locator('[data-test="set-load"]').fill('');
    await page.locator('[data-test="workout-next"]').tap();
    await expect(progress).toHaveText('Bloc 2/2');
    expect(asked).toHaveLength(5);

    // Nor while the answer to "Delete" is awaited.
    await logAndEdit();
    let answer;
    const held = new Promise((resolve) => { answer = resolve; });
    let deleted;
    const reached = new Promise((resolve) => { deleted = resolve; });
    await page.route(/\/_components\/SetLogForm\/remove/, async (route) => {
        const response = await route.fetch();
        deleted();
        await held;
        await route.fulfill({ response }).catch(() => {}); // the row may have left the page
    });
    await row.locator('[data-test="set-remove"]').tap();
    await reached;
    await page.locator('[data-test="workout-next"]').tap();
    answer();
    await expect(progress).toHaveText('Bloc 2/2');
    expect(asked).toHaveLength(5);

    // The fields of a stored set cleared, not validated: the correction would be lost, asked about.
    await logAndEdit();
    for (const field of ['set-reps', 'set-load', 'set-rpe']) {
        await row.locator(`[data-test="${field}"]`).fill('');
    }
    await page.locator('[data-test="workout-next"]').tap();
    await expect.poll(() => asked.length).toBe(6);
    await row.locator('[data-test="set-remove"]').tap();
    await expect(row.locator('[data-test="set-remove"]')).toHaveCount(0);
    await page.locator('[data-test="workout-next"]').tap();
    await expect(progress).toHaveText('Bloc 2/2');
    expect(asked).toHaveLength(6);

    // An exercise alone, and the end of the session, ask too.
    accept = false;
    await reps.fill('11');
    await page.locator('[data-test="workout-finish"]').tap();
    await expect.poll(() => asked.length).toBe(7);
    await expect(page.locator('dialog[open]')).toHaveCount(0);
    accept = true;
    await page.locator('[data-test="workout-previous"]').tap();
    await expect(progress).toHaveText('Bloc 1/2');
    expect(asked).toHaveLength(8);
});

test('athlete: the keyboard stays on the row validated, opened or deleted', async ({ page }) => {
    await openSession(page);
    const row = page.locator('[data-test="round-step-1-1"]');
    const form = row.locator('form');
    const log = async () => {
        await row.locator('[data-test="set-reps"]').fill('12');
        await row.locator('[data-test="set-load"]').fill('20');
        await row.locator('[data-test="set-rpe"]').fill('8');
    };

    // Validated from a field (Enter), then from the button: the row locks, "Edit" takes the focus.
    await log();
    await page.keyboard.press('Enter');
    await expect(row.locator('[data-test="set-edit"]')).toBeFocused();
    // Opened: the form, not a field (a phone would bring up its keyboard); the first Tab reaches the reps.
    await page.keyboard.press('Enter');
    await expect(form).toBeFocused();
    await page.keyboard.press('Tab');
    await expect(row.locator('[data-test="set-reps"]')).toBeFocused();
    await row.locator('[data-test="set-validate"]').focus();
    await page.keyboard.press('Enter');
    await expect(row.locator('[data-test="set-edit"]')).toBeFocused();

    // Deleted: the row stays, empty, and keeps the focus.
    await page.keyboard.press('Enter');
    await expect(form).toBeFocused();
    await row.locator('[data-test="set-remove"]').focus();
    await page.keyboard.press('Enter');
    await expect(row.locator('[data-test="set-remove"]')).toHaveCount(0);
    await expect(form).toBeFocused();
    await expect(row.locator('[data-test="set-reps"]')).toHaveValue('');

    // Added: the button pressed, disabled during the request, keeps the focus; then "Delete" gives it back.
    const add = page.locator('[data-test="round-add-2"]');
    await add.focus();
    await page.keyboard.press('Enter');
    await expect(page.locator('[data-test="round-step-2-3"]')).toBeVisible();
    await expect(add).toBeFocused();
    await page.locator('[data-test="round-remove-2-3"]').focus();
    await page.keyboard.press('Enter');
    await expect(page.locator('[data-test="round-step-2-3"]')).toHaveCount(0);
    await expect(add).toBeFocused();

    // Already in the next set's field when the answer comes: the focus stays there.
    await log();
    const next = page.locator('[data-test="round-step-2-1"] [data-test="set-reps"]');
    let release;
    const held = new Promise((resolve) => { release = resolve; });
    await page.route(/\/_components\/SetLogForm\/save/, async (route) => {
        await held;
        await route.continue();
    });
    await row.locator('[data-test="set-validate"]').tap();
    await next.focus();
    release();
    await expect(row.locator('[data-test="set-readonly"]')).toBeVisible();
    await expect(next).toBeFocused();

    await row.locator('[data-test="set-edit"]').tap();
    await row.locator('[data-test="set-remove"]').tap();
    await expect(row.locator('[data-test="set-reps"]')).toHaveValue('');

    // An exercise alone, skipped then resumed: each button takes the other's place, and its focus.
    const progress = page.locator('[data-test="workout-progress"]');
    await page.locator('[data-test="workout-next"]').tap();
    await expect(progress).toHaveText('Bloc 2/2');
    await page.locator('[data-test="exercise-skip"]').focus();
    await page.keyboard.press('Enter');
    await expect(page.locator('[data-test="exercise-unskip"]')).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(page.locator('[data-test="exercise-skip"]')).toBeFocused();
    await page.locator('[data-test="workout-previous"]').tap();
    await expect(progress).toHaveText('Bloc 1/2');
});

// A click on "Save" right after a field was edited saves, what PHP tests can't see: the press leaves the
// field, whose validation must not disable the button (data-loading) nor move it from under the pointer
// (submit_press_controller.js) before the click is over.
// Runs with the page walk (see playwright.config.mjs), on the accounts of BrowserWalkFixtures. Nothing
// stays saved but a session's note: each save is answered here with an error, or refused for its value; the set
// is deleted.
import { expect, test } from '@playwright/test';
import { ACCOUNTS, logIn } from './support/login.mjs';

// FrankenPHP's hot reload (dev stack only) would morph the page mid-test: left out, as in the page walk.
test.beforeEach(async ({ page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
});

const FORMS = [
    { component: 'ProfileForm', account: 'athlete', path: '/profile', field: '#profile_firstName' },
    { component: 'UserForm', account: 'admin', path: '/admin/users/new', field: '#user_firstName' },
    { component: 'ExerciseForm', account: 'coach', path: '/exercises/new', field: '#exercise_nameFr' },
    { component: 'ProgramForm', account: 'coach', path: '/programs/new', field: '#program_name' },
    { component: 'InvitationForm', account: 'coach', path: '/coaching/athletes/invite', field: '#invitation_email', action: 'invite' },
    { component: 'SetLogForm', account: 'athlete', path: '/', link: '[data-test="workout-resume"]', field: 'input[data-test="set-reps"]' },
    { component: 'SessionFeedbackForm', account: 'athlete', path: '/', link: '[data-test="workout-resume"]', recap: true, field: '[name="session_feedback[note]"]' },
];

async function open(page, { account, path, link, recap }) {
    await logIn(page, ACCOUNTS[account]);
    await page.goto(path);
    if (link) {
        await page.locator(link).first().click();
        await page.waitForURL((url) => url.pathname !== path);
    }
    if (recap) {
        // No page links the athlete's completed session yet: the fixtures create it just before the one in progress.
        const [, id] = new URL(page.url()).pathname.match(/^\/sessions\/(\d+)$/);
        await page.goto(`/sessions/${id - 1}/recap`);
    }
    await page.waitForLoadState('networkidle');
    await page.addStyleTag({ content: '.sf-toolbar { display: none !important; }' });
}

async function openProgramEditor(page) {
    await open(page, { account: 'coach', path: '/programs', link: 'main a[href^="/programs/"]:not([href*="/new"])' });
    if (!page.url().includes('/edit')) {
        await page.locator('main a[href*="/edit"]').first().click();
        await page.waitForURL(/\/edit/);
        await page.waitForLoadState('networkidle');
        await page.addStyleTag({ content: '.sf-toolbar { display: none !important; }' });
    }
}

/** The fields sent with each save, which is stopped there. */
async function stopSaves(page, component, action = 'save') {
    const saves = [];
    await page.route(`**/_components/${component}/${action}`, (route) => {
        saves.push(route.request().postData());

        return route.fulfill({ status: 500, contentType: 'text/html', body: 'stopped by the test' });
    });

    return saves;
}

/** A field's validation still under way when the press ends, however fast the server. */
async function slowValidations(page, component) {
    await page.route(`**/_components/${component}`, async (route) => {
        await new Promise((resolve) => { setTimeout(resolve, 500); });
        await route.continue();
    });
}

/** Holds the component's `action` until the returned function is called. */
async function holdAction(page, component, action) {
    let release;
    const held = new Promise((resolve) => { release = resolve; });
    await page.route(`**/_components/${component}/${action}`, async (route) => { await held; await route.continue(); });

    return release;
}

/** A click as a hand does it: `during` happens between the press and the release. */
async function press(page, button, during) {
    await button.scrollIntoViewIfNeeded();
    const box = await button.boundingBox();
    await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
    await page.mouse.down();
    await during();
    await page.mouse.up();
}

for (const form of FORMS) {
    test(`${form.component}: a click right after an edit saves it`, async ({ page }) => {
        await open(page, form);
        await slowValidations(page, form.component);
        const saves = await stopSaves(page, form.component, form.action);
        const field = page.locator(form.field).first();
        const value = form.component === 'SetLogForm' ? '9' : 'modification';
        await field.fill(value);
        const button = page.locator('form').filter({ has: page.locator(form.field) }).first().locator('button[type="submit"]');
        await press(page, button, () => page.waitForTimeout(150));

        await expect.poll(() => saves.length).toBe(1);
        expect(saves[0]).toContain(value);
    });
}

test('an error that goes away does not take the button from under the pointer', async ({ page }) => {
    await open(page, FORMS.find(({ component }) => component === 'UserForm'));
    const saves = await stopSaves(page, 'UserForm');
    const email = page.locator('#user_email');
    const field = page.locator('[data-slot="field"]:has(#user_email)');
    await email.fill('pas-un-email');
    await email.blur();
    await expect(field).toHaveAttribute('data-invalid', 'true');
    await page.waitForLoadState('networkidle');

    await email.fill('nouveau@example.test');
    const button = page.locator('form:has(#user_email) button[type="submit"]');
    // Long enough for a validation to come back, were the field left by the press.
    await press(page, button, () => page.waitForTimeout(1500));
    await expect.poll(() => saves.length).toBe(1);
    expect(saves[0]).toContain('nouveau@example.test');
});

test('a click during a validation waits for it, and a double click saves once', async ({ page }) => {
    await open(page, FORMS.find(({ component }) => component === 'UserForm'));
    const saves = [];
    page.on('request', (request) => {
        if (/\/_components\/UserForm\/(save|_batch)$/.test(request.url())) {
            saves.push(request.url());
        }
    });
    let answer;
    const held = new Promise((resolve) => { answer = resolve; });
    await page.route('**/_components/UserForm', async (route) => { await held; await route.continue(); });
    const validation = page.waitForRequest('**/_components/UserForm');
    await page.locator('#user_email').fill('pas-un-email');
    await page.locator('#user_email').blur();
    await validation;
    const button = page.locator('form:has(#user_email) button[type="submit"]');
    await expect(button).toBeEnabled();
    await button.dblclick();
    answer();

    await expect.poll(() => saves.length).toBe(1);
    // Refused: the focus goes to the first invalid field once the save is answered, not the validation.
    await expect(page.locator('#user_firstName')).toBeFocused();
    await page.waitForLoadState('networkidle');
    expect(saves).toHaveLength(1);
});

test('a click on "Delete" right after an edit deletes the set', async ({ page }) => {
    await open(page, FORMS.find(({ component }) => component === 'SetLogForm'));
    // The last row: the test above edits the first one of the same session.
    const row = page.locator('[data-test^="set-work-"]').last();
    // Already logged when a run that failed left it there.
    if (await row.locator('[data-test="set-edit"]').count() === 0) {
        await row.locator('input[data-test="set-reps"]').fill('8');
        await row.locator('input[data-test="set-load"]').fill('20');
        await row.locator('input[data-test="set-rpe"]').fill('8');
        await row.locator('[data-test="set-validate"]').click();
    }
    await row.locator('[data-test="set-edit"]').click();
    await slowValidations(page, 'SetLogForm');
    await row.locator('input[data-test="set-reps"]').fill('9');
    await press(page, row.locator('[data-test="set-remove"]'), () => page.waitForTimeout(150));

    await expect(row.locator('[data-test="set-remove"]')).toHaveCount(0);
    await expect(row.locator('input[data-test="set-reps"]')).toHaveValue('');
});

test('a click on "Add a set" right after the note was typed adds one, even clicked twice', async ({ page }) => {
    await open(page, FORMS.find(({ component }) => component === 'SetLogForm'));
    const release = await holdAction(page, 'SessionExerciseCard', 'saveNote');
    const added = await stopSaves(page, 'SessionExerciseCard', 'addSet');
    const doubled = await stopSaves(page, 'SessionExerciseCard', '_batch');
    await page.locator('[data-test="exercise-note"]').first().fill(`Note ${Date.now()}`);
    const button = page.locator('[data-test="exercise-add-set"]').first();
    await press(page, button, () => page.waitForTimeout(150));
    await button.click(); // Again, before the first click has left.
    release();

    await expect.poll(() => added.length).toBe(1);
    expect(doubled).toEqual([]);
});

test('a click on "Add a day" right after the current one was renamed adds one, even clicked twice', async ({ page }) => {
    await openProgramEditor(page);
    const release = await holdAction(page, 'ProgramDays', 'save');
    const added = await stopSaves(page, 'ProgramDays', 'add');
    const doubled = await stopSaves(page, 'ProgramDays', '_batch');
    // Trimmed by the server: the day keeps its name.
    await page.locator('[data-test="day-form"] input[type="text"]').pressSequentially(' ');
    const button = page.locator('[data-test="day-add"]');
    await press(page, button, () => page.waitForTimeout(150));
    await button.click(); // Again, before the first click has left.
    release();

    await expect.poll(() => added.length).toBe(1);
    expect(doubled).toEqual([]);
});

test('a second click is dropped on the buttons that data-loading disables, not on the others', async ({ page }) => {
    await open(page, FORMS.find(({ component }) => component === 'ProfileForm'));
    // On two buttons added here: the fixtures' day has one exercise, without "Move down" arrows.
    const dropped = await page.evaluate(() => {
        const root = document.querySelector('[data-controller~="live"]');
        root.insertAdjacentHTML('beforeend', '<button type="button" data-live-action-param="move">x</button><button type="button" data-live-action-param="add" data-loading="action(add)|addAttribute(disabled)">x</button>');
        root.__component.pendingActions.push({ name: 'move', args: {} }, { name: 'add', args: {} });

        return ['move', 'add'].map((name) => {
            const button = root.querySelector(`[data-live-action-param="${name}"]`);

            return [button.click(), button.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }))][1] === false;
        });
    });
    expect(dropped).toEqual([false, true]);
});

test('a double click on the confirmation deletes the day once', async ({ page }) => {
    await openProgramEditor(page);
    const removed = await stopSaves(page, 'ProgramDays', 'remove');
    const doubled = await stopSaves(page, 'ProgramDays', '_batch');
    await page.locator('[data-test="day-remove"]').click();
    await page.locator('[data-test="day-remove-confirm"]').dblclick();

    await expect.poll(() => removed.length + doubled.length).toBeGreaterThan(0);
    await page.waitForTimeout(500);
    expect(removed).toHaveLength(1);
    expect(doubled).toEqual([]);
});

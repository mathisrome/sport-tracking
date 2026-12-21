// The profile's photo field (FileInput.html.twig, file_input_controller.js), what PHP tests can't see: the
// chosen file's name beside the button, and the file still there, and sent, after a refused save. Nothing
// is saved: every save here is refused for its e-mail.
// Runs with the page walk (see playwright.config.mjs), on browser.sportif's session (BrowserWalkFixtures).
import { expect, test } from '@playwright/test';
import { ACCOUNTS, logIn } from './support/login.mjs';

const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=', 'base64');

test.use({ viewport: { width: 375, height: 667 }, hasTouch: true, isMobile: true });

// FrankenPHP's hot reload (dev stack only) would morph the page mid-test: left out, as in the page walk.
test.beforeEach(async ({ page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
    await logIn(page, ACCOUNTS.athlete);
    await page.goto('/profile');
    await page.waitForLoadState('networkidle');
    await page.addStyleTag({ content: '.sf-toolbar { display: none !important; }' });
});

test('the button opens the file picker and a long file name stays inside the page', async ({ page }) => {
    const picker = page.waitForEvent('filechooser');
    await page.getByText('Choisir une photo').click({ force: true }); // The transparent input is over it.
    const name = `${'une-photo-au-nom-tres-long-'.repeat(4)}.png`;
    await (await picker).setFiles({ name, mimeType: 'image/png', buffer: PNG });

    await expect(page.locator('[data-slot="file-input-name"]')).toHaveText(name);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);
});

/** Leaves the e-mail field on `email`, then saves: refused (422), at least for that e-mail. */
async function refusedSave(page, email) {
    await leaveEmail(page, email);
    const refused = page.waitForResponse((response) => response.url().endsWith('/_components/ProfileForm/save'));
    await page.getByRole('button', { name: 'Enregistrer' }).click();
    expect((await refused).status()).toBe(422);
    await page.waitForLoadState('networkidle');
}

async function leaveEmail(page, email) {
    const validated = page.waitForResponse((response) => response.url().endsWith('/_components/ProfileForm'));
    await page.locator('#profile_email').fill(email);
    await page.locator('#profile_email').blur();
    await validated;
    await page.waitForLoadState('networkidle');
}

/** The photo's name in each request of the component, read in the page: Playwright leaves files out of it. */
async function recordSentPhotos(page) {
    await page.evaluate(() => {
        window.sent = { save: [], validation: [] };
        const { fetch } = window;
        window.fetch = (url, options) => {
            if (String(url).includes('/_components/ProfileForm') && options.body) {
                window.sent[String(url).endsWith('/save') ? 'save' : 'validation'].push(options.body.get('profile[avatar]')?.name ?? null);
            }

            return fetch(url, options);
        };
    });
}

test('the chosen photo survives refused saves and is sent with each save only', async ({ page }) => {
    await recordSentPhotos(page);
    await page.locator('#profile_avatar').setInputFiles({ name: 'moi.png', mimeType: 'image/png', buffer: PNG });
    for (const email of ['pas-un-email', 'toujours-pas', 'encore-non']) {
        await refusedSave(page, email);
        await expect(page.locator('[data-slot="field"]:has(#profile_email)')).toHaveAttribute('data-invalid', 'true');
        await expect(page.locator('[data-slot="file-input-name"]')).toHaveText('moi.png');
    }

    const sent = await page.evaluate(() => window.sent);
    expect(sent.save).toEqual(['moi.png', 'moi.png', 'moi.png']);
    expect(sent.validation.length).toBeGreaterThan(0);
    expect(sent.validation.filter((name) => name !== null)).toEqual([]);
});

test('a refused photo is dropped: the next save goes without it', async ({ page }) => {
    await recordSentPhotos(page);
    await page.locator('#profile_avatar').setInputFiles({ name: 'notes.txt', mimeType: 'text/plain', buffer: Buffer.from('not an image') });
    await refusedSave(page, 'pas-un-email');

    await expect(page.locator('[data-slot="field"]:has(#profile_avatar)')).toContainText('La photo doit être une image');
    await expect(page.locator('[data-slot="file-input-name"]')).toHaveText('');
    await refusedSave(page, 'toujours-pas');
    await expect(page.locator('[data-slot="field"]:has(#profile_avatar)')).toHaveAttribute('data-invalid', 'false');
    expect((await page.evaluate(() => window.sent)).save).toEqual(['notes.txt', null]);
});

test('a photo over the size limit is refused under the field, and nothing is sent until it is given up', async ({ page }) => {
    const field = page.locator('[data-slot="field"]:has(#profile_avatar)');
    const input = page.locator('#profile_avatar');
    const tooBig = { name: 'enorme.png', mimeType: 'image/png', buffer: Buffer.alloc(9_000_000) }; // Over PHP's post_max_size (8 MB).
    await recordSentPhotos(page);
    await input.setInputFiles(tooBig);
    await expect(field.getByRole('alert')).toHaveText('La photo dépasse 2 Mo : choisissez-en une plus légère.');
    await expect(field).toHaveAttribute('data-invalid', 'true');
    await expect(input).toHaveAttribute('aria-invalid', 'true');
    await expect(input).toHaveAccessibleDescription(/La photo dépasse 2 Mo/);
    await expect(page.locator('[data-slot="file-input-name"]')).toHaveText('enorme.png');

    // Still there after a field's validation; a save doesn't leave, and leads back to it.
    await leaveEmail(page, 'pas-un-email');
    await expect(field.getByRole('alert')).toHaveText('La photo dépasse 2 Mo : choisissez-en une plus légère.');
    await page.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(input).toBeFocused();
    await expect(input).toBeInViewport();
    await page.waitForLoadState('networkidle');
    expect((await page.evaluate(() => window.sent)).save).toEqual([]);

    // Given up: the save goes without any photo, and its refusal leads to its own field.
    await page.getByRole('button', { name: 'Retirer le fichier choisi' }).click();
    await expect(field.getByRole('alert')).toHaveCount(0);
    await refusedSave(page, 'toujours-pas');
    await expect(page.locator('#profile_email')).toBeFocused();

    // Replaced by a lighter one: sent.
    await input.setInputFiles(tooBig);
    await expect(field.getByRole('alert')).toHaveCount(1);
    await input.setInputFiles({ name: 'moi.png', mimeType: 'image/png', buffer: PNG });
    await expect(field.getByRole('alert')).toHaveCount(0);
    await expect(input).toHaveAttribute('aria-invalid', 'false');
    await expect(field).toHaveAttribute('data-invalid', 'false');
    await refusedSave(page, 'encore-non');
    expect((await page.evaluate(() => window.sent)).save).toEqual([null, 'moi.png']);
});

test('the chosen photo can be given up, even after a refused save', async ({ page }) => {
    await recordSentPhotos(page);
    await page.locator('#profile_avatar').setInputFiles({ name: 'moi.png', mimeType: 'image/png', buffer: PNG });
    await refusedSave(page, 'pas-un-email');
    const clear = page.getByRole('button', { name: 'Retirer le fichier choisi' });
    const box = await clear.boundingBox();
    expect(Math.min(box.width, box.height)).toBeGreaterThanOrEqual(44);
    await clear.click();

    await expect(clear).toBeHidden();
    await expect(page.locator('#profile_avatar')).toBeFocused();
    await refusedSave(page, 'toujours-pas');
    expect((await page.evaluate(() => window.sent)).save).toEqual(['moi.png', null]);
});

test('a photo chosen while a refused one was uploading is kept', async ({ page }) => {
    await leaveEmail(page, 'pas-un-email');
    await page.locator('#profile_avatar').setInputFiles({ name: 'notes.txt', mimeType: 'text/plain', buffer: Buffer.from('not an image') });
    await page.waitForLoadState('networkidle');
    let answer;
    const held = new Promise((resolve) => { answer = resolve; });
    await page.route('**/_components/ProfileForm/save', async (route) => { await held; await route.continue(); });
    const refused = page.waitForResponse((response) => response.url().endsWith('/save'));
    await page.getByRole('button', { name: 'Enregistrer' }).click();
    await page.locator('#profile_avatar').setInputFiles({ name: 'moi.png', mimeType: 'image/png', buffer: PNG });
    answer();
    expect((await refused).status()).toBe(422);
    await page.waitForLoadState('networkidle');

    await expect(page.locator('[data-slot="file-input-name"]')).toHaveText('moi.png');
});

test('a save sent while a field is being validated still sends the photo', async ({ page }) => {
    await recordSentPhotos(page);
    await page.locator('#profile_avatar').setInputFiles({ name: 'moi.png', mimeType: 'image/png', buffer: PNG });
    await refusedSave(page, 'pas-un-email');
    let answer;
    const held = new Promise((resolve) => { answer = resolve; });
    await page.route('**/_components/ProfileForm', async (route) => { await held; await route.continue(); });
    await page.locator('#profile_email').fill('toujours-pas');
    await page.locator('#profile_email').blur();
    const refused = page.waitForResponse((response) => response.url().endsWith('/save'));
    // As Enter in a field may: the button itself is disabled during the validation.
    await page.locator('[data-test="profile-form"]').evaluate((form) => form.dispatchEvent(new SubmitEvent('submit', { bubbles: true, cancelable: true })));
    answer();
    expect((await refused).status()).toBe(422);

    expect((await page.evaluate(() => window.sent)).save).toEqual(['moi.png', 'moi.png']);
});

test('a photo the server fails on is dropped', async ({ page }) => {
    await page.locator('#profile_avatar').setInputFiles({ name: 'moi.png', mimeType: 'image/png', buffer: PNG });
    await page.waitForLoadState('networkidle');
    await page.route('**/_components/ProfileForm/save', (route) => route.fulfill({ status: 500, contentType: 'text/html', body: 'failure' }));
    await page.getByRole('button', { name: 'Enregistrer' }).click();

    await expect(page.locator('[data-slot="file-input-name"]')).toHaveText('');
});

test('coming back to the page shows no name without its photo', async ({ page }) => {
    await page.locator('#profile_avatar').setInputFiles({ name: 'moi.png', mimeType: 'image/png', buffer: PNG });
    await expect(page.locator('[data-slot="file-input-name"]')).toHaveText('moi.png');
    await page.getByRole('link', { name: 'Programmes' }).last().click();
    await page.waitForURL(/\/programs/);
    await page.goBack();
    await page.waitForURL(/\/profile$/);
    await page.waitForLoadState('networkidle');

    await expect(page.locator('[data-slot="file-input-name"]')).toHaveText('');
    expect(await page.locator('#profile_avatar').evaluate((element) => element.files.length)).toBe(0);
});

test('coming back to the page shows no error left from a photo too big', async ({ page }) => {
    await page.locator('#profile_avatar').setInputFiles({ name: 'enorme.png', mimeType: 'image/png', buffer: Buffer.alloc(9_000_000) });
    await expect(page.locator('#profile_avatar')).toHaveAttribute('aria-invalid', 'true');
    await page.getByRole('link', { name: 'Programmes' }).last().click();
    await page.waitForURL(/\/programs/);
    await page.goBack();
    await page.waitForURL(/\/profile$/);
    await page.waitForLoadState('networkidle');

    await expect(page.locator('#profile_avatar')).toHaveAttribute('aria-invalid', 'false');
    const field = page.locator('[data-slot="field"]:has(#profile_avatar)');
    await expect(field).toHaveAttribute('data-invalid', 'false');

    // And a refusal by the server still shows there: nothing of the old error was kept over its renders.
    await page.locator('#profile_avatar').setInputFiles({ name: 'notes.txt', mimeType: 'text/plain', buffer: Buffer.from('not an image') });
    await refusedSave(page, 'pas-un-email');
    await expect(field).toHaveAttribute('data-invalid', 'true');
    await expect(page.locator('[data-slot="file-input-name"]')).toHaveText('');
});

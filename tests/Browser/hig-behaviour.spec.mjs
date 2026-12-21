// Behaviour of the Apple HIG pass that PHP tests can't see, run with the page walk (see playwright.config.mjs),
// on the browser.* accounts (BrowserWalkFixtures):
// - the header's title shows only once the page's <h1> has scrolled under it (page_title_controller.js);
// - a refused Live form puts the focus on its first invalid field (focus_invalid_controller.js);
// - a form sheet (FormSheet) asks before losing something typed, closes on the page behind it, at its address, and gives the focus back;
// - on a phone, the tab bar leads to each section, and the first Tab stop skips to the content.
import { expect, test } from '@playwright/test';
import { ACCOUNTS, logIn } from './support/login.mjs';

test.use({ viewport: { width: 375, height: 667 }, hasTouch: true, isMobile: true });

// FrankenPHP's hot reload (dev stack only) would morph the page mid-test: left out, as in the page walk; so
// is the web debug toolbar of a dev stack, which would cover the tab bar.
test.beforeEach(async ({ page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
    await page.route(/\/_wdt\//, (route) => route.fulfill({ contentType: 'text/html', body: '' }));
    await logIn(page, ACCOUNTS.coach);
});

test('coach: the header title shows once the page title has scrolled away', async ({ page }) => {
    await page.goto('/exercises');
    await page.waitForLoadState('networkidle');
    const title = page.locator('[data-page-title-target="title"]');

    await expect(title).toHaveAttribute('aria-hidden', 'true');
    await page.locator('main h1').evaluate((h1) => window.scrollTo(0, h1.getBoundingClientRect().bottom + window.scrollY + 200));
    await expect(title).not.toHaveAttribute('aria-hidden', 'true');
    await expect(title).toBeInViewport();
});

test('coach: a refused form focuses its first invalid field', async ({ page }) => {
    await page.goto('/programs/new');
    await page.waitForLoadState('networkidle');

    await page.locator('main form button[type="submit"]').first().click();

    const name = page.locator('#program_name');
    await expect(name).toHaveAttribute('aria-invalid', 'true');
    await expect(name).toBeFocused();
    await expect(page.locator('main')).toContainText('Donnez un nom au programme.');
});

test('coach: the tab bar opens each section and marks the current one', async ({ page }) => {
    await page.goto('/');
    const tabBar = page.locator('[data-test="tab-bar"]');
    await expect(tabBar).toBeVisible();

    await tabBar.locator('[data-test="tab-athletes"]').click();
    await page.waitForURL('**/coaching/athletes');
    await expect(tabBar.locator('[data-test="tab-athletes"]')).toHaveAttribute('aria-current', 'page');

    await page.keyboard.press('Tab');
    await expect(page.locator('[data-test="skip-link"]')).toBeFocused();
    await expect(page.locator('[data-test="skip-link"]')).toBeInViewport();
});

test('coach: the invite sheet opens over the list, and closing it leaves the list as it was', async ({ page }) => {
    await page.goto('/coaching/athletes?q=browser');
    await page.waitForLoadState('networkidle');
    await page.locator('[data-test="athlete-invite"]').click();
    await page.waitForURL('**/coaching/athletes/invite?q=browser');

    const sheet = page.locator('dialog:has([data-test="invitation-form"])');
    await expect(sheet).toBeVisible();
    // From the bottom of a phone, over its whole width.
    await expect.poll(async () => {
        const box = await sheet.boundingBox();
        return box && [Math.round(box.x), Math.round(box.width), Math.round(box.y + box.height)];
    }).toEqual([0, 375, 667]);

    await page.locator('[data-test="form-sheet-close"]').click();
    await expect(sheet).toBeHidden();
    await expect(page).toHaveURL(/\/coaching\/athletes\?q=browser$/);
    await expect(page.locator('[data-test="athlete-invite"]')).toBeFocused();

    // The copy of the page Turbo keeps for "Back" doesn't open the sheet again.
    await page.locator('[data-test="tab-home"]').click();
    await page.waitForURL((url) => url.pathname === '/');
    await page.goBack();
    await expect(page.locator('main h1')).toHaveText('Mes athlètes');
    await expect(sheet).toBeHidden();
});

test('coach: closing the invite sheet asks before losing the typed email, and a late validation keeps the list\'s address', async ({ page }) => {
    await page.goto('/coaching/athletes/invite');
    await page.waitForLoadState('networkidle');
    const sheet = page.locator('dialog:has([data-test="invitation-form"])');
    await expect(sheet).toBeVisible();
    // The validation of the field left by the click answers after the sheet has closed.
    let answered = 0;
    await page.route('**/_components/InvitationForm**', async (route) => {
        await new Promise((resolve) => setTimeout(resolve, 1500));
        await route.continue().catch(() => {});
        answered += 1;
    });
    await page.locator('#invitation_email').fill('late@example.com');

    page.once('dialog', (dialog) => dialog.dismiss());
    await page.keyboard.press('Escape');
    await expect(sheet).toBeVisible();
    await expect(page.locator('#invitation_email')).toHaveValue('late@example.com');

    // A tap outside asks once, not once for `cancel` and once for `click`.
    let asked = 0;
    const refuse = (dialog) => { asked += 1; return dialog.dismiss(); };
    page.on('dialog', refuse);
    await page.mouse.click(180, 20);
    await page.waitForTimeout(500);
    expect(asked).toBe(1);
    page.off('dialog', refuse);
    await expect(sheet).toBeVisible();

    page.once('dialog', (dialog) => dialog.accept());
    await page.locator('[data-test="form-sheet-close"]').click();
    await expect(sheet).toHaveCount(0);
    await expect(page).toHaveURL(/\/coaching\/athletes$/);
    await expect.poll(() => answered).toBeGreaterThan(0);
    await page.waitForTimeout(1000);
    await expect(page).toHaveURL(/\/coaching\/athletes$/);
});

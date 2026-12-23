// The placeholder of a list's search field shows whole, in French and in English, whatever the window: the
// field has a fixed width from 640 px, and its text is bigger under 768 px (a PHP test can't measure text). Run
// with the page walk (see playwright.config.mjs), on the browser.* accounts (BrowserWalkFixtures).
import { expect, test } from '@playwright/test';
import { ACCOUNTS, logIn } from './support/login.mjs';

const LISTS = {
    admin: ['/admin/users', '/exercises'],
    coach: ['/coaching/athletes', '/programs', '/exercises'],
};

const SCREENS = {
    desktop: { viewport: { width: 1280, height: 800 } },
    tablet: { viewport: { width: 768, height: 1024 }, hasTouch: true, isMobile: true },
    'narrow window': { viewport: { width: 640, height: 800 } },
    phone: { viewport: { width: 375, height: 667 }, hasTouch: true, isMobile: true },
};

// FrankenPHP's hot reload (dev stack only) would morph the page mid-test: left out, as in the page walk.
test.beforeEach(async ({ page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
});

for (const [screen, options] of Object.entries(SCREENS)) {
    test.describe(screen, () => {
        test.use(options);

        for (const [role, paths] of Object.entries(LISTS)) {
            for (const locale of ['fr', 'en']) {
                test(`${role}: the search placeholders fit their field (${locale})`, async ({ page }) => {
                    await logIn(page, ACCOUNTS[role], locale);
                    for (const path of paths) {
                        await page.goto(path);
                        const { text, needed, room } = await page.locator('main input[type="search"]').evaluate((input) => {
                            const style = getComputedStyle(input);
                            const ruler = document.createElement('span');
                            ruler.textContent = input.placeholder;
                            ruler.style.cssText = 'position: absolute; visibility: hidden; white-space: pre;';
                            ruler.style.font = style.font;
                            ruler.style.letterSpacing = style.letterSpacing;
                            document.body.append(ruler);
                            const width = ruler.getBoundingClientRect().width;
                            ruler.remove();

                            return {
                                text: input.placeholder,
                                needed: Math.ceil(width),
                                // Chromium's clientWidth already leaves out the clear button of a search field.
                                room: input.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight),
                            };
                        });
                        expect.soft(room, `${path}: "${text}"`).toBeGreaterThanOrEqual(needed);
                    }
                });
            }
        }
    });
}

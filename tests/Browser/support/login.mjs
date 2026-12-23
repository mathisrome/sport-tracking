// The login of the specs that start on one browser account (BrowserWalkFixtures, password of the
// fixtures): French picked on the login page, then the form. pages.spec.mjs has its own, which also
// checks the login page itself.
export const PASSWORD = 'password';

export const ACCOUNTS = {
    admin: 'browser.admin@sport-tracking.test',
    coach: 'browser.coach@sport-tracking.test',
    athlete: 'browser.sportif@sport-tracking.test',
    rest: 'browser.rest@sport-tracking.test',
    superset: 'browser.superset@sport-tracking.test',
};

export async function logIn(page, email, locale = 'fr') {
    await page.goto(`/locale/${locale}`);
    await page.goto('/login');
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(PASSWORD);
    // The language buttons of the login page are submit buttons too, in their own form.
    await page.locator('form:not([data-test="locale-switcher"]) button[type="submit"]').click();
    await page.waitForURL((url) => url.pathname !== '/login');
}

// Notifications at the end of a rest (#30), what PHP tests can't see: the question asked at the first session, the
// profile's setting, the service worker (public/sw.js) and the sound of a rest that ends on screen.
// The push service itself is out of reach: subscribing is stubbed, and the pushes are delivered by Chromium's
// developer tools. Runs with the page walk (see playwright.config.mjs), on browser.superset's session.
import { expect, test } from '@playwright/test';
import { ACCOUNTS, logIn } from './support/login.mjs';

const ORIGIN = new URL(process.env.BASE_URL ?? 'http://php').origin;

test.use({
    viewport: { width: 375, height: 667 },
    hasTouch: true,
    isMobile: true,
    // Service workers and notifications want HTTPS: the stack's plain address counts as such here. A window-less
    // Chromium refuses every notification but in its new headless mode.
    channel: 'chromium',
    launchOptions: { args: [`--unsafely-treat-insecure-origin-as-secure=${ORIGIN}`] },
});

const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/browser-check';

/** A push service that says yes: the browser's subscription is kept in the page's storage. */
async function stubPushService(context) {
    await context.addInitScript((endpoint) => {
        const subscription = () => ({
            endpoint,
            options: {},
            toJSON: () => ({
                endpoint,
                keys: { p256dh: 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4', auth: 'BTBZMqHH6r4Tts7J_aSIgg' },
            }),
            unsubscribe: async () => {
                localStorage.removeItem('stub-subscribed');
                return true;
            },
        });
        PushManager.prototype.getSubscription = async () => (localStorage.getItem('stub-subscribed') ? subscription() : null);
        PushManager.prototype.subscribe = async (options) => {
            if (!options.userVisibleOnly || 87 !== options.applicationServerKey.length) {
                throw new Error('Not what a browser takes.');
            }
            localStorage.setItem('stub-subscribed', '1');
            return subscription();
        };
    }, ENDPOINT);
}

test.beforeEach(async ({ context, page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
    await stubPushService(context);
});

async function openSession(page) {
    await page.goto('/');
    await page.locator('[data-test="workout-resume"]').click();
    await page.waitForURL(/\/sessions\/\d+$/);
    await page.waitForLoadState('networkidle');
}

test('athlete: asked at the first session, told by a notification, turned off in the profile', async ({ context, page }) => {
    await context.grantPermissions(['notifications'], { origin: ORIGIN });
    await logIn(page, ACCOUNTS.superset);
    await openSession(page);

    const prompt = page.locator('[data-test="push-prompt"]');
    await expect(prompt).toContainText('Être prévenu à la fin du repos ?');
    const registered = page.waitForResponse((response) => response.url().endsWith('/push-devices/register'));
    await prompt.locator('[data-test="push-enable"]').tap();
    expect((await registered).status()).toBe(204);
    await expect(prompt.locator('[data-test="push-enabled"]')).toBeVisible();
    await expect(prompt.locator('[data-test="push-close"]')).toBeFocused();
    await prompt.locator('[data-test="push-close"]').tap();
    await expect(prompt).toBeHidden();
    await expect(page.locator('#main')).toBeFocused();

    // Answered: not asked again.
    await page.reload();
    await page.waitForLoadState('networkidle');
    await expect(prompt).toBeHidden();

    // The worker shows what the server sends, unless the session is on screen.
    const path = new URL(page.url()).pathname;
    const cdp = await context.newCDPSession(page);
    const versions = [];
    cdp.on('ServiceWorker.workerRegistrationUpdated', ({ registrations }) => versions.push(...registrations));
    await cdp.send('ServiceWorker.enable');
    await expect.poll(() => versions.length).toBeGreaterThan(0);
    const push = (title) => cdp.send('ServiceWorker.deliverPushMessage', {
        origin: ORIGIN,
        registrationId: versions[0].registrationId,
        data: JSON.stringify({ title, body: 'A, Curl, série 2', path, tag: 'rest-1' }),
    });
    const shown = () => page.evaluate(async () => (await (await navigator.serviceWorker.ready).getNotifications()).map(({ title, body }) => [title, body]));

    // Loaded again and not touched since: the page may not play a sound yet, so the notification is shown.
    await push('Plus que 10 s');
    await expect.poll(shown).toEqual([['Plus que 10 s', 'A, Curl, série 2']]);
    await page.evaluate(async () => (await (await navigator.serviceWorker.ready).getNotifications()).forEach((notification) => notification.close()));
    await page.locator('h1').tap();
    await push('Plus que 10 s');
    await page.waitForTimeout(1000);
    expect(await shown()).toEqual([]);

    // Reached by a link (Turbo): the worker knows the page has changed, there and back.
    await page.locator('[data-test="workout-pause"]').tap();
    await page.locator('[data-test="workout-resume"]').tap();
    await page.waitForURL(/\/sessions\/\d+$/);
    await page.waitForLoadState('networkidle');
    await push('Plus que 10 s');
    await page.waitForTimeout(1000);
    expect(await shown()).toEqual([]);
    await page.locator('[data-test="workout-pause"]').tap();
    await page.locator('[data-test="workout-resume"]').waitFor();
    await push('Plus que 10 s');
    await expect.poll(shown).toEqual([['Plus que 10 s', 'A, Curl, série 2']]);

    await page.goto('/profile');
    await page.waitForLoadState('networkidle');
    await push('Plus que 10 s');
    await expect.poll(shown).toEqual([['Plus que 10 s', 'A, Curl, série 2']]);
    await push('Repos terminé, à vous');
    await expect.poll(shown).toEqual([['Repos terminé, à vous', 'A, Curl, série 2']]);

    // Off, and still off on the next page.
    const setting = page.locator('[data-test="push-switch"]');
    await expect(setting).toBeChecked();
    const forgotten = page.waitForResponse((response) => response.url().endsWith('/push-devices/forget'));
    await page.locator('[data-test="profile-push"] label').tap();
    expect((await forgotten).status()).toBe(204);
    await expect(setting).not.toBeChecked();
    await expect(setting).toBeFocused();
    await page.reload();
    await page.waitForLoadState('networkidle');
    await expect(setting).not.toBeChecked();

    // On again: a new login registers the device by itself.
    await page.locator('[data-test="profile-push"] label').tap();
    await expect(setting).toBeChecked();
    await expect(setting).toBeEnabled();
    await page.locator('[data-test="profile-logout"] button').tap();
    await page.waitForURL(/\/login$/);
    const again = page.waitForResponse((response) => response.url().endsWith('/push-devices/register'));
    await logIn(page, ACCOUNTS.superset);
    expect((await again).status()).toBe(204);

    await page.goto('/profile');
    await page.waitForLoadState('networkidle');
    await page.locator('[data-test="profile-push"] label').tap();
    await expect(setting).not.toBeChecked();
});

test('athlete: a refusal says what to do, a failure can be tried again, "later" is kept', async ({ context, page }) => {
    await context.addInitScript(() => {
        Object.defineProperty(Notification, 'permission', { get: () => localStorage.getItem('stub-permission') ?? 'default' });
        Notification.requestPermission = async () => localStorage.getItem('stub-permission') ?? 'default';
    });
    await logIn(page, ACCOUNTS.superset);
    await openSession(page);
    const prompt = page.locator('[data-test="push-prompt"]');
    const error = prompt.locator('[role="alert"]');

    await page.evaluate(() => localStorage.setItem('stub-permission', 'granted'));
    await page.route('**/push-devices/register', (route) => route.abort());
    await prompt.locator('[data-test="push-enable"]').tap();
    await expect(error).toBeVisible();
    await expect(prompt.locator('[data-test="push-enable"]')).toBeEnabled();

    await page.evaluate(() => localStorage.setItem('stub-permission', 'denied'));
    await prompt.locator('[data-test="push-enable"]').tap();
    await expect(prompt.locator('[data-test="push-blocked"]')).toBeVisible();
    await expect(error).toBeHidden();
    await page.goto('/profile');
    await expect(page.locator('[data-test="push-blocked"]')).toBeVisible();

    await page.evaluate(() => {
        localStorage.removeItem('stub-permission');
        localStorage.removeItem('push-device');
    });
    await openSession(page);
    await prompt.locator('[data-test="push-later"]').tap();
    await page.reload();
    await page.waitForLoadState('networkidle');
    await expect(prompt).toBeHidden();
});

test('athlete: on an iPhone, the app goes on the home screen first', async ({ browser }) => {
    const context = await browser.newContext({
        baseURL: ORIGIN,
        viewport: { width: 375, height: 667 },
        userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Mobile/15E148 Safari/604.1',
    });
    // Safari has no PushManager outside an installed app.
    await context.addInitScript(() => delete window.PushManager);
    const page = await context.newPage();
    await logIn(page, ACCOUNTS.superset);
    await openSession(page);

    await expect(page.locator('[data-test="push-prompt"] [data-test="push-install"]')).toContainText("Sur l'écran d'accueil");
    await expect(page.locator('[data-test="push-enable"]')).toBeHidden();
    await context.close();
});

test('athlete: a rest that ends on screen is heard, unless the sound is off', async ({ page }) => {
    await page.addInitScript(() => {
        window.beeps = 0;
        window.vibrations = [];
        const start = OscillatorNode.prototype.start;
        OscillatorNode.prototype.start = function (...args) {
            window.beeps++;
            return start.apply(this, args);
        };
        navigator.vibrate = (pattern) => window.vibrations.push(pattern);
    });
    await page.clock.install();
    await logIn(page, ACCOUNTS.superset);
    await page.locator('[data-test="workout-resume"]').tap();
    await page.waitForURL(/\/sessions\/\d+$/);
    await page.waitForLoadState('networkidle');
    // The countdown of a rest of 90 s, as RestTimerBar draws it: this session's own rest belongs to other tests.
    const rest = (remindBefore) => page.evaluate((before) => {
        const now = Date.now();
        document.querySelector('#test-rest')?.remove();
        document.querySelector('[data-controller~="rest-cue"]').insertAdjacentHTML('beforeend', `
            <div id="test-rest" data-controller="rest-countdown" data-rest-countdown-now-value="${now}" data-rest-countdown-ends-at-value="${now + 90000}"
                data-rest-countdown-remind-before-value="${before}" data-rest-countdown-running-label-value="Repos" data-rest-countdown-over-label-value="Fini">
                <span data-rest-countdown-target="label"></span>
            </div>`);
    }, remindBefore);
    const heard = () => page.evaluate(() => [window.beeps, window.vibrations.length]);

    await page.locator('h1').tap();
    await rest(10_000);
    await expect(page.locator('#test-rest')).toHaveText('Repos');
    await page.clock.runFor(79_000);
    expect(await heard()).toEqual([0, 0]);
    await page.clock.runFor(2000);
    expect(await heard()).toEqual([1, 1]);
    await page.clock.runFor(10_000);
    await expect(page.locator('#test-rest')).toHaveText('Fini');
    expect(await heard()).toEqual([4, 2]);

    // A short rest: its end only.
    await rest(0);
    await expect(page.locator('#test-rest')).toHaveText('Repos');
    await page.clock.runFor(91_000);
    expect(await heard()).toEqual([7, 3]);

    // Back too late: silent, the phone was notified.
    await rest(10_000);
    await expect(page.locator('#test-rest')).toHaveText('Repos');
    await page.clock.fastForward(100_000);
    await expect(page.locator('#test-rest')).toHaveText('Fini');
    expect(await heard()).toEqual([7, 3]);

    // Turned off in the profile, whatever the notifications.
    await page.evaluate(() => document.querySelector('#test-rest').remove());
    await page.goto('/profile');
    const sound = page.locator('[data-test="sound-switch"]');
    await expect(sound).toBeChecked();
    await page.locator('[data-test="profile-sound"]').tap();
    await expect(sound).not.toBeChecked();
    await page.reload();
    await expect(page.locator('[data-test="profile-sound"]')).toBeVisible();
    await expect(sound).not.toBeChecked();
    await page.goto('/');
    await page.locator('[data-test="workout-resume"]').tap();
    await page.waitForURL(/\/sessions\/\d+$/);
    await page.waitForLoadState('networkidle');
    await page.locator('h1').tap();
    await rest(10_000);
    await expect(page.locator('#test-rest')).toHaveText('Repos');
    await page.clock.runFor(91_000);
    await expect(page.locator('#test-rest')).toHaveText('Fini');
    expect(await heard()).toEqual([0, 0]);
});

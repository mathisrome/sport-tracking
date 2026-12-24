// Notifications at the end of a rest (#30) and of a publication (#31), what PHP tests can't see: the question asked at the first session, the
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
    await context.addInitScript((base) => {
        const current = () => base + (localStorage.getItem('stub-suffix') ?? '');
        const subscription = (endpoint = current()) => ({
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

/**
 * FrankenPHP's hot reload loads the page again at each file written in the project, the traces of the tests included:
 * without this, a page may never be idle. Every context needs it, the ones a test opens itself too.
 */
async function stopHotReload(context) {
    await context.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
}

/**
 * push() sends a notification to the registered service worker, shown() then lists what the worker shows for it, noted
 * as it does: getNotifications(), called while Chromium displays a notification, can miss it for good.
 */
async function pushThroughWorker(context, page) {
    const cdp = await context.newCDPSession(page);
    const versions = [];
    cdp.on('ServiceWorker.workerRegistrationUpdated', ({ registrations }) => versions.push(...registrations));
    await cdp.send('ServiceWorker.enable');
    await expect.poll(() => versions.length).toBeGreaterThan(0);
    const find = () => context.serviceWorkers().find((candidate) => candidate.url() === `${ORIGIN}/sw.js`);
    await expect.poll(() => undefined !== find()).toBe(true);
    const worker = find();
    await worker.evaluate(() => {
        const show = self.registration.showNotification.bind(self.registration);
        self.registration.showNotification = async (title, options) => {
            await show(title, options);
            self.shown.push([title, options.body, options.tag]);
        };
    });

    return {
        push: async (notification) => {
            await worker.evaluate(() => { self.shown = []; });
            await cdp.send('ServiceWorker.deliverPushMessage', {
                origin: ORIGIN,
                registrationId: versions[0].registrationId,
                data: JSON.stringify(notification),
            });
        },
        shown: () => worker.evaluate(() => self.shown),
    };
}

test.beforeEach(async ({ context }) => {
    await stopHotReload(context);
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

    // What the notifications of an installed app rest on: the worker answers for the whole app.
    expect(await page.evaluate(async () => {
        const { scope, active } = await navigator.serviceWorker.ready;
        return [scope, active.scriptURL];
    })).toEqual([`${ORIGIN}/`, `${ORIGIN}/sw.js`]);

    // Answered: not asked again.
    await page.reload();
    await page.waitForLoadState('networkidle');
    await expect(prompt).toBeHidden();

    // Safari may forget its subscription at a reload, and give another address: the first one is forgotten.
    await page.evaluate(() => {
        localStorage.removeItem('stub-subscribed');
        localStorage.setItem('stub-suffix', '-again');
    });
    const calls = [];
    const record = (request) => request.url().includes('/push-devices/') && calls.push([new URL(request.url()).pathname, request.postDataJSON().endpoint]);
    page.on('request', record);
    await page.reload();
    await expect.poll(() => calls).toEqual([['/push-devices/forget', ENDPOINT], ['/push-devices/register', `${ENDPOINT}-again`]]);
    await page.waitForLoadState('networkidle');
    page.off('request', record);

    // Again, on the profile and without a network: sent on the next page, and the switch says so.
    const renew = (suffix) => page.evaluate((value) => {
        localStorage.removeItem('stub-subscribed');
        localStorage.setItem('stub-suffix', value);
    }, suffix);
    await renew('-offline');
    await page.route('**/push-devices/*', (route) => route.abort());
    await page.goto('/profile');
    await page.waitForLoadState('networkidle');
    await page.unroute('**/push-devices/*');
    const sent = page.waitForResponse((response) => response.url().endsWith('/push-devices/register'));
    await page.reload();
    expect((await sent).request().postDataJSON().endpoint).toBe(`${ENDPOINT}-offline`);
    await renew('-profile');
    await page.reload();
    await expect(page.locator('[data-test="push-switch"]')).toBeChecked();

    // Turned off while the server still has the older address: both are forgotten.
    await page.waitForLoadState('networkidle');
    await page.evaluate((endpoint) => localStorage.setItem('push-device-endpoint', endpoint), `${ENDPOINT}-older`);
    const forgottenBoth = [];
    page.on('request', (request) => request.url().endsWith('/push-devices/forget') && forgottenBoth.push(request.postDataJSON().endpoint));
    await page.locator('[data-test="profile-push"] label').tap();
    await expect(page.locator('[data-test="push-switch"]')).not.toBeChecked();
    expect(forgottenBoth.sort()).toEqual([`${ENDPOINT}-older`, `${ENDPOINT}-profile`]);
    await page.locator('[data-test="profile-push"] label').tap();
    await expect(page.locator('[data-test="push-switch"]')).toBeChecked();
    await expect(page.locator('[data-test="push-switch"]')).toBeEnabled();
    await page.goto('/');
    await page.locator('[data-test="workout-resume"]').tap();
    await page.waitForURL(/\/sessions\/\d+$/);
    await page.reload();
    await page.waitForLoadState('networkidle');

    // The worker shows what the server sends, unless the session is on screen.
    const path = new URL(page.url()).pathname;
    const { push: send, shown } = await pushThroughWorker(context, page);
    const push = (title) => send({ title, body: 'A, Curl, série 2', path, tag: 'rest-1' });

    // Loaded again and not touched since: the page may not play a sound yet, so the notification is shown.
    await push('Plus que 10 s');
    await expect.poll(shown).toEqual([['Plus que 10 s', 'A, Curl, série 2', 'rest-1']]);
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
    await expect.poll(shown).toEqual([['Plus que 10 s', 'A, Curl, série 2', 'rest-1']]);

    await page.goto('/profile');
    await page.waitForLoadState('networkidle');
    await push('Plus que 10 s');
    await expect.poll(shown).toEqual([['Plus que 10 s', 'A, Curl, série 2', 'rest-1']]);
    await push('Repos terminé, à vous');
    await expect.poll(shown).toEqual([['Repos terminé, à vous', 'A, Curl, série 2', 'rest-1']]);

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

test('athlete: a publication is shown, then loaded anew, even with the program on screen', async ({ context, page }) => {
    await context.grantPermissions(['notifications'], { origin: ORIGIN });
    await logIn(page, ACCOUNTS.superset);
    // The sound is ready, as after a session: the program's page says nothing by itself for all that.
    await openSession(page);
    await page.locator('h1').tap();
    await page.locator('[data-test="workout-pause"]').tap();
    await page.locator('[data-test="workout-resume"]').waitFor();
    await page.evaluate(() => window.Turbo.visit('/programs'));
    await page.locator('#main a[href^="/programs/"]:not([href*="/new"])').first().tap();
    await page.waitForURL(/\/programs\/\d+$/);
    await page.waitForLoadState('networkidle');
    const { pathname } = new URL(page.url());

    await page.evaluate(() => navigator.serviceWorker.register('/sw.js').then(() => navigator.serviceWorker.ready));
    const { push, shown } = await pushThroughWorker(context, page);
    // The address App\Service\PublicationNotifier gives.
    const path = `${pathname}?week=1`;
    await push({ title: 'Semaine 1 publiée', body: 'Camille a publié la semaine 1.', path, tag: 'program-1' });
    await expect.poll(shown).toEqual([['Semaine 1 publiée', 'Camille a publié la semaine 1.', 'program-1']]);

    // What the service worker sends to the page once the notification is tapped, which no tool can do here.
    await page.evaluate((visit) => navigator.serviceWorker.dispatchEvent(new MessageEvent('message', { data: { visit } })), path);
    await page.waitForURL((url) => url.pathname + url.search === path);
    await expect(page.locator('[data-test="program-weeks"]')).toBeVisible();
});

test('the app can be installed on a home screen', async ({ page }) => {
    await page.goto('/login');
    const url = await page.locator('link[rel="manifest"]').evaluate((link) => link.href);
    const manifest = await (await page.request.get(url)).json();

    // In a browser tab ("browser"), an iPhone refuses notifications.
    expect(manifest.display).toBe('standalone');
    expect(manifest.name).toBeTruthy();
    expect(new URL(manifest.scope, url).href).toBe(`${ORIGIN}/`);
    expect(new URL(manifest.start_url, url).href.startsWith(`${ORIGIN}/`)).toBe(true);
    for (const size of [192, 512]) {
        const icon = manifest.icons.find(({ sizes }) => sizes === `${size}x${size}`);
        expect(await page.evaluate(async (src) => {
            const image = new Image();
            image.src = src;
            await image.decode();
            return [image.naturalWidth, image.naturalHeight];
        }, new URL(icon.src, url).href)).toEqual([size, size]);
    }
    // Chromium's own opinion.
    const cdp = await page.context().newCDPSession(page);
    expect((await cdp.send('Page.getAppManifest')).errors).toEqual([]);
});

test('athlete: on an iPhone, the app goes on the home screen first', async ({ browser }) => {
    const context = await browser.newContext({
        baseURL: ORIGIN,
        viewport: { width: 375, height: 667 },
        userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Mobile/15E148 Safari/604.1',
    });
    await stopHotReload(context);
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

/**
 * The app's service worker: shows the notifications sent by App\Service\PushNotifier, and opens their page; without a
 * network, gives the copy of the session being played, kept by assets/offline_sets.js. With one, every answer is
 * the server's. A plain file outside AssetMapper: its address must never change.
 */
/** Also in assets/offline_sets.js, which writes the copy. */
const COPY = 'offline-session';
const COPIED_AT = 'X-Copied-At';
/** A session is resumed on the day it was launched only. */
const COPY_LIFETIME = 24 * 60 * 60 * 1000;
/** A gym's network that says nothing: past this, the copy, for the pages of its session only. */
const PATIENCE = 5000;

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => event.waitUntil(show(event.data.json())));

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    event.waitUntil(open(event.notification.data.path));
});

async function show({ title, body, path, tag }) {
    // The page on screen says it itself (rest_cue_controller.js), once its sound is ready.
    const told = (await ask({ path })).some(({ client, answer }) => 'ready' === answer && 'visible' === client.visibilityState);
    if (told && !requiresNotification()) {
        return;
    }
    await self.registration.showNotification(title, {
        body,
        tag,
        // Heard again when it takes the place of the one before.
        renotify: true,
        icon: '/icons/icon-192.png',
        data: { path },
        ...(told ? { silent: true } : { vibrate: [200, 100, 200] }),
    });
    if (told) {
        (await self.registration.getNotifications({ tag })).forEach((notification) => notification.close());
    }
}

/**
 * Safari cuts a device off after a few pushes that showed nothing, even with the page on screen: there, the
 * notification is shown without a sound and closed at once.
 */
function requiresNotification() {
    return /AppleWebKit/.test(navigator.userAgent) && !/Chrome|Chromium/.test(navigator.userAgent);
}

/** The app comes back where it is open, on the page of the notification, without loading that page again. */
async function open(path) {
    const answers = await ask({ path });
    // The window used last comes first.
    const { client } = answers.find(({ answer }) => answer) ?? answers[0] ?? {};
    if (!client) {
        return self.clients.openWindow(path);
    }
    await client.focus();
    // Frozen in the background, a page answers only now: it goes there itself, unless it is there already.
    client.postMessage({ visit: path });
}

/**
 * Asks every window whether it shows this page (push_sync_controller.js, rest_cue_controller.js): the address the
 * worker knows is the one the document was loaded at, not the one Turbo went to since.
 */
async function ask(message) {
    const clients = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });

    return Promise.all(clients.map((client) => new Promise((resolve) => {
        const { port1, port2 } = new MessageChannel();
        port1.onmessage = ({ data }) => resolve({ client, answer: data });
        setTimeout(() => resolve({ client, answer: null }), 500);
        client.postMessage(message, [port2]);
    })));
}

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);
    if ('GET' !== request.method || url.origin !== self.location.origin) {
        return;
    }
    if ('navigate' === request.mode) {
        event.respondWith(navigate(request, url));
    } else if (url.pathname.startsWith('/assets/')) {
        event.respondWith(fetch(request).catch(async (error) => (await caches.match(request.url, { cacheName: COPY, ignoreVary: true })) ?? Promise.reject(error)));
    }
});

/** Any page asked for without a network leads to the session being played: the app opened again at the gym starts on its home page. */
async function navigate(request, url) {
    const copy = await findCopy();
    if (!copy) {
        return fetch(request);
    }
    const session = copy.path.replace(/\/offline$/, '');
    const isOfSession = url.pathname === session || url.pathname.startsWith(`${session}/`);
    // Its page leads back to the session once the server answers it, however slowly: sent there again, it would for ever.
    const isResumed = request.referrer === new URL(copy.path, self.location.origin).href;
    try {
        return await Promise.race([
            fetch(request),
            ...(isOfSession && !isResumed ? [new Promise((resolve, reject) => setTimeout(reject, PATIENCE, new Error('No answer.')))] : []),
        ]);
    } catch {
        return copy.path === url.pathname ? copy.response : Response.redirect(copy.path);
    }
}

async function findCopy() {
    if (!(await caches.has(COPY))) {
        return null;
    }
    const cache = await caches.open(COPY);
    for (const request of await cache.keys()) {
        const response = await cache.match(request);
        const copiedAt = response?.headers.get(COPIED_AT);
        if (copiedAt && Date.now() - Number(copiedAt) < COPY_LIFETIME) {
            return { path: new URL(request.url).pathname, response };
        }
        if (copiedAt) {
            await caches.delete(COPY);

            return null;
        }
    }

    return null;
}

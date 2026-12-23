/**
 * The app's service worker: shows the notifications sent by App\Service\PushNotifier, and opens their page.
 * It caches nothing and answers no request. A plain file outside AssetMapper: its address must never change.
 */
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

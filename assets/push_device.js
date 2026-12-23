/**
 * Notifications on this device (Web Push, §5.7): where they stand, turning them on and off. Settings come from
 * the page (PushSettings); what the user chose stays in the browser, since it is about the device, not the account.
 */
const CHOICE_KEY = 'push-device';
/** The address last given to the server. */
const ENDPOINT_KEY = 'push-device-endpoint';

export const CHOICE = { on: 'on', off: 'off', later: 'later' };

export const STATE = {
    /** Nothing to offer: a server without keys, or a user who gets no notification. */
    unavailable: 'unavailable',
    /** This browser can't. */
    unsupported: 'unsupported',
    /** iPhone and iPad: only once the app is on the home screen. */
    install: 'install',
    /** Refused in the browser: only its settings can change that. */
    blocked: 'blocked',
    off: 'off',
    on: 'on',
};

const settings = () => document.getElementById('push-settings')?.dataset;

export function getChoice() {
    return read(CHOICE_KEY);
}

export function setChoice(choice) {
    write(CHOICE_KEY, choice);
}

function read(key) {
    try {
        return localStorage.getItem(key);
    } catch {
        return null;
    }
}

function write(key, value) {
    try {
        localStorage.setItem(key, value);
    } catch {
        // Storage refused (private browsing): asked again next time.
    }
}

export async function getState() {
    if (!settings()) {
        return STATE.unavailable;
    }
    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        return isAppleMobile() && !isInstalled() ? STATE.install : STATE.unsupported;
    }
    if ('denied' === Notification.permission) {
        return STATE.blocked;
    }
    const subscription = 'granted' === Notification.permission ? await currentSubscription() : null;

    return subscription && CHOICE.on === getChoice() ? STATE.on : STATE.off;
}

/**
 * Called by a tap: the browser asks for the permission only then, so before anything that waits. Returns the
 * new state; throws when the push service or the server can't be reached.
 */
export async function enable() {
    if ('granted' !== (await Notification.requestPermission())) {
        return getState();
    }
    await register();
    setChoice(CHOICE.on);

    return STATE.on;
}

/** Throws, and stays on, when the device could still be notified. */
export async function disable() {
    const subscription = await currentSubscription();
    // The address the server knows may be an older one (register()).
    const endpoints = [...new Set([subscription?.endpoint, read(ENDPOINT_KEY)].filter(Boolean))];
    const results = await Promise.allSettled(endpoints.map((endpoint) => post(settings().forgetUrl, { endpoint })));
    const refused = results.find(({ status }) => 'rejected' === status);
    // The server forgot the device, or the browser drops its only address: either is enough.
    if (refused && (!subscription || endpoints.length > 1)) {
        throw refused.reason;
    }
    try {
        await subscription?.unsubscribe();
    } catch (error) {
        if (refused) {
            throw error;
        }
    }
    setChoice(CHOICE.off);

    return STATE.off;
}

let syncing = null;

/**
 * A device turned on that the server doesn't know in this session (a new login, keys changed, an address the
 * browser renewed): registered again, without asking. Once for all those who call it at the same time.
 */
export function sync() {
    syncing ??= registerIfNeeded().finally(() => {
        syncing = null;
    });

    return syncing;
}

async function registerIfNeeded() {
    if (!settings() || CHOICE.on !== getChoice() || !('PushManager' in window) || 'granted' !== window.Notification?.permission) {
        return;
    }
    const subscription = await currentSubscription();
    if (!subscription || !usesOurKey(subscription) || undefined === settings().registered || subscription.endpoint !== read(ENDPOINT_KEY)) {
        await register();
    }
}

async function register() {
    await navigator.serviceWorker.register('/sw.js');
    const { pushManager } = await navigator.serviceWorker.ready;
    let subscription = await pushManager.getSubscription();
    if (subscription && !usesOurKey(subscription)) {
        await subscription.unsubscribe();
        subscription = null;
    }
    subscription ??= await pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: settings().publicKey });
    const { endpoint, keys } = subscription.toJSON();
    const previous = read(ENDPOINT_KEY);
    if (previous && previous !== endpoint) {
        // Safari may say it has no subscription after a reload while the first one still works: told twice otherwise.
        await post(settings().forgetUrl, { endpoint: previous });
    }
    await post(settings().registerUrl, { endpoint, p256dh: keys.p256dh, auth: keys.auth });
    write(ENDPOINT_KEY, endpoint);
    settings().registered = '';
}

async function currentSubscription() {
    return (await navigator.serviceWorker.getRegistration('/'))?.pushManager.getSubscription() ?? null;
}

function usesOurKey(subscription) {
    const key = subscription.options?.applicationServerKey;
    // Not told by every browser: taken as ours.
    return !key || toBase64Url(key) === settings().publicKey;
}

function toBase64Url(buffer) {
    return btoa(String.fromCharCode(...new Uint8Array(buffer))).replaceAll('+', '-').replaceAll('/', '_').replace(/=+$/, '');
}

async function post(url, data) {
    const { tokenHeader, token } = settings();
    const response = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', [tokenHeader]: token },
        body: JSON.stringify(data),
        // The session is over: the answer is the login page.
        redirect: 'error',
    });
    if (!response.ok) {
        throw new Error(`${url}: ${response.status}`);
    }
}

function isAppleMobile() {
    // An iPad says it is a Mac.
    return /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.userAgent.includes('Macintosh') && navigator.maxTouchPoints > 1);
}

function isInstalled() {
    return true === navigator.standalone || window.matchMedia('(display-mode: standalone)').matches;
}

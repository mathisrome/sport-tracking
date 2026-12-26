/**
 * What this browser keeps to go on with a session without a network (#42):
 * - a copy of the session's offline page and its files (Cache API), shown by public/sw.js when the server can't be
 *   reached; it has no note nor check-in, and goes with the end of the session, the login page, or after a day;
 * - the sets validated without a network, per user (localStorage), until the server has answered for each of them;
 * - what was being typed when the network went: rows not validated, and exercise notes (sessionStorage, gone with
 *   the tab). A note is health data: its field is only there with the athlete's consent, and it is erased once sent.
 */

/** Also in public/sw.js, which reads the copy. */
const COPY = 'offline-session';
const COPIED_AT = 'X-Copied-At';
const DRAFTS = 'offline-drafts';
const NOTES = 'offline-notes';
const TIMEOUT = 10_000;
/** The set can't be stored, now or later: refused values, an exercise that is gone, a session closed for good. */
const REFUSED = [404, 409, 422];

/** Rendered by App\Twig\Components\OfflineSets; absent for who logs no set. */
const settings = () => document.getElementById('offline-sets')?.dataset;

// The copy of the page.

/**
 * Copies the page and its files. Returns whether the server answered; false too when this browser keeps no copy.
 */
export async function copyPage(url) {
    let response;
    try {
        response = await fetch(url, { headers: { Accept: 'text/html' }, signal: AbortSignal.timeout(TIMEOUT) });
    } catch {
        return false;
    }
    if (response.redirected) {
        // The session is over, or the user signed out.
        await forgetCopy();

        return true;
    }
    if (!response.ok) {
        return false;
    }
    if ('caches' in window) {
        // Storage refused or full: the session goes on, without a copy.
        await store(url, await response.text()).catch(() => {});
    }

    return true;
}

async function store(url, html) {
    const page = new DOMParser().parseFromString(html, 'text/html');
    const files = [...page.querySelectorAll('link[rel="stylesheet"], link[rel="modulepreload"], script[src]')]
        .map((element) => new URL(element.getAttribute('href') ?? element.getAttribute('src'), window.location.origin))
        // What public/sw.js answers with.
        .filter(({ origin, pathname }) => origin === window.location.origin && pathname.startsWith('/assets/'))
        .map(({ href }) => href);
    const cache = await caches.open(COPY);
    const kept = (await cache.keys()).map((request) => request.url);
    // Their address changes with their content: those already there are right.
    await cache.addAll(files.filter((file) => !kept.includes(file)));
    const address = new URL(url, window.location.origin).href;
    await cache.put(address, new Response(html, { headers: { 'Content-Type': 'text/html; charset=utf-8', [COPIED_AT]: String(Date.now()) } }));
    await Promise.all(kept.filter((file) => file !== address && !files.includes(file)).map((file) => cache.delete(file)));
}

/** Whether leaving for the page without a network shows it. */
export async function hasCopy(url) {
    return 'caches' in window && !!navigator.serviceWorker?.controller && undefined !== (await caches.match(url, { cacheName: COPY }));
}

export async function forgetCopy() {
    if ('caches' in window) {
        await caches.delete(COPY);
    }
}

/** On the login page: what the next person on this browser must not find. The sets not sent yet stay, out of sight, for their athlete. */
export async function forget() {
    sessionStorage.removeItem(DRAFTS);
    sessionStorage.removeItem(NOTES);
    await forgetCopy();
}

// The sets validated without a network.

/** @returns {Array<{url: string, name: string, label: string, summary: string, at: number, set: object, refused?: boolean}>} */
export function keptSets() {
    return read(localStorage, key()) ?? [];
}

/** Throws when the browser refuses to store it: the row must then not be shown as validated. */
export function keepSet(entry) {
    const others = keptSets().filter(({ url, name }) => url !== entry.url || name !== entry.name);
    localStorage.setItem(key(), JSON.stringify([...others, { ...entry, at: Date.now() }]));
}

export function forgetRefused() {
    write(keptSets().filter(({ refused }) => !refused));
}

function write(entries) {
    if (entries.length > 0) {
        localStorage.setItem(key(), JSON.stringify(entries));
    } else {
        localStorage.removeItem(key());
    }
}

const key = () => `offline-sets-${settings()?.user}`;

// What was being typed.

/** @returns {{rows: Array<{name: string, values: object, submitted: boolean}>, focus?: string, move?: number}} */
export function readDrafts() {
    return read(sessionStorage, DRAFTS) ?? { rows: [] };
}

export function writeDrafts(drafts) {
    try {
        sessionStorage.setItem(DRAFTS, JSON.stringify(drafts));
    } catch {
        // Storage refused: what is typed stays on screen only.
    }
}

export function keepNotes(notes) {
    if (notes.length > 0) {
        sessionStorage.setItem(NOTES, JSON.stringify(notes));
    }
}

// A set row, on the session's page as without a network. Its fields are named `set_12_work_3[reps]`, those of its drops
// `set_12_work_3[drops][0][reps]`.

const DROP_FIELD = /\[drops\]\[(\d+)\]\[\w+\]$/;

/** @returns {object} what an athlete typed, by field, and in `drops` those of each drop not left empty */
export function rowValues(form) {
    return { ...valuesOf(rowFields(form)), drops: dropFields(form).filter((fields) => !isEmpty(fields)).map(valuesOf) };
}

/** The fields of the set itself. */
export function rowFields(form) {
    return typedFields(form).filter(({ name }) => !DROP_FIELD.test(name));
}

/** @returns {Array<Array<HTMLInputElement>>} the fields of each drop, in their order on the page */
export function dropFields(form) {
    const drops = new Map();
    for (const field of typedFields(form)) {
        const row = field.name.match(DROP_FIELD)?.[1];
        if (row) {
            drops.set(row, [...(drops.get(row) ?? []), field]);
        }
    }

    return [...drops.values()];
}

export const fieldName = ({ name }) => name.match(/\[(\w+)\]$/)[1];

export const valuesOf = (fields) => Object.fromEntries(fields.map((field) => [fieldName(field), field.value]));

export const isEmpty = (fields) => fields.every((field) => '' === field.value.trim() && !field.validity.badInput);

export const isRowEmpty = (form) => isEmpty(typedFields(form));

function typedFields(form) {
    return [...form.elements].filter(({ name, type }) => /\[\w+\]$/.test(name) && 'hidden' !== type);
}

function read(storage, name) {
    try {
        return JSON.parse(storage.getItem(name));
    } catch {
        return null;
    }
}

// Sending.

/**
 * Sends what is kept, oldest first, one tab at a time. A set leaves the browser only once the server has answered
 * for it, and the server stores the same set once, however often it comes. Then `offline-sets:sent` tells how many were stored.
 */
export async function send() {
    if (!settings()) {
        return;
    }
    const stored = navigator.locks ? await navigator.locks.request('offline-sets', sendAll) : await sendAll();
    document.dispatchEvent(new CustomEvent('offline-sets:sent', { detail: { stored } }));
}

async function sendAll() {
    let stored = 0;
    for (const entry of keptSets().filter(({ refused }) => !refused)) {
        const secondsAgo = Math.max(0, Math.round((Date.now() - entry.at) / 1000));
        const status = await post(entry.url, { ...entry.set, secondsAgo });
        if (204 !== status && !REFUSED.includes(status)) {
            return stored;
        }
        // Validated again meanwhile, it stays to be sent.
        const isSame = ({ url, name, at }) => url === entry.url && name === entry.name && at === entry.at;
        if (204 === status) {
            write(keptSets().filter((other) => !isSame(other)));
            stored++;
        } else {
            write(keptSets().map((other) => (isSame(other) ? { ...other, refused: true } : other)));
        }
    }
    await sendNotes();

    return stored;
}

async function sendNotes() {
    const left = [];
    for (const note of read(sessionStorage, NOTES) ?? []) {
        const status = await post(note.url, { exercise: note.exercise, note: note.note });
        if (204 !== status && !REFUSED.includes(status)) {
            left.push(note);
        }
    }
    sessionStorage.removeItem(NOTES);
    keepNotes(left);
}

/** @returns {Promise<number>} the status of the answer, 0 without one */
async function post(url, data) {
    const { tokenHeader, token } = settings();
    try {
        const response = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', [tokenHeader]: token },
            body: JSON.stringify(data),
            // Signed out: the answer is the login page.
            redirect: 'error',
            signal: AbortSignal.timeout(TIMEOUT),
        });

        return response.status;
    } catch {
        return 0;
    }
}

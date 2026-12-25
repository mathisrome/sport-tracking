// Runs in every page of the browser tests, before the page's own scripts (App\Tests\Support\Browser\Page):
// finds elements, says when the page is at rest, and records, holds or answers the requests made with
// fetch(), as Turbo and the Live Components all do.
(() => {
    if (window.browserTest) {
        return;
    }

    // Rules outlive a page load, like the browser tab's own sessionStorage. about:blank has none.
    const RULES = 'browser-test-rules';
    const load = () => {
        try {
            return JSON.parse(sessionStorage.getItem(RULES) ?? '[]');
        } catch {
            return [];
        }
    };
    let rules = load();
    const store = () => sessionStorage.setItem(RULES, JSON.stringify(rules));
    const waiting = new Map();
    const requests = [];
    let pending = 0;

    /** The body as one string, a file shown by its name only. */
    const readBody = (body) => {
        if (!(body instanceof FormData)) {
            return body == null ? '' : String(body);
        }

        return [...body.entries()].map(([name, value]) => `${name}=${value instanceof File ? `file:${value.name}` : value}`).join('\n');
    };

    const released = (rule) => new Promise((resolve) => {
        if (!rules.some(({ id, type }) => id === rule.id && type.startsWith('hold'))) {
            resolve();

            return;
        }
        waiting.set(rule.id, [...(waiting.get(rule.id) ?? []), resolve]);
    });

    const nativeFetch = window.fetch;
    window.fetch = async function (input, options = {}) {
        const url = new URL(input instanceof Request ? input.url : input, location.href);
        const headers = Object.fromEntries(new Headers(options.headers ?? (input instanceof Request ? input.headers : {})));
        const request = { url: url.href, path: url.pathname, method: (options.method ?? input.method ?? 'GET').toUpperCase(), headers, body: readBody(options.body), status: null };
        requests.push(request);
        const rule = rules.find(({ pattern }) => new RegExp(pattern).test(url.pathname));
        pending++;
        try {
            if (rule?.type === 'delay') {
                await new Promise((resolve) => nativeSetTimeout(resolve, rule.delay));
            }
            if (rule?.type === 'hold' || rule?.type === 'hold-then-abort') {
                await released(rule);
            }
            if (rule?.type === 'abort' || rule?.type === 'hold-then-abort') {
                throw new TypeError('Failed to fetch');
            }
            if (rule?.type === 'answer') {
                request.status = rule.status;

                return new Response(rule.body, { status: rule.status, headers: { 'Content-Type': 'text/html' } });
            }
            if (rule?.type === 'replace') {
                options.body.set('data', options.body.get('data').replace(new RegExp(rule.search), rule.replacement));
            }
            const response = await nativeFetch.call(window, input, options);
            if (rule?.type === 'hold-answer') {
                request.answered = true;
                await released(rule);
            }
            request.status = response.status;

            return response;
        } finally {
            pending--;
        }
    };
    const nativeSetTimeout = window.setTimeout.bind(window);

    const visible = (element) => {
        const { width, height } = element.getBoundingClientRect();

        return width > 0 && height > 0 && getComputedStyle(element).visibility === 'visible';
    };
    const text = (element) => (element.textContent ?? '').replace(/\s+/g, ' ').trim();
    const name = (element) => {
        const labelledBy = (element.getAttribute('aria-labelledby') ?? '').split(/\s+/).filter(Boolean)
            .map((id) => document.getElementById(id)).filter(Boolean);

        return element.getAttribute('aria-label')?.trim() || labelledBy.map(text).join(' ') || text(element);
    };
    const filters = {
        css: (elements, selector) => [...new Set(elements.flatMap((element) => [...element.querySelectorAll(selector)]))],
        has: (elements, selector) => elements.filter((element) => element.querySelector(selector)),
        text: (elements, part) => elements.filter((element) => text(element).includes(part)),
        named: (elements, expected) => elements.filter((element) => name(element) === expected),
        visible: (elements) => elements.filter(visible),
        nth: (elements, index) => elements.slice(index, index === -1 ? undefined : index + 1),
    };
    const find = (steps) => steps.reduce((elements, [filter, value]) => filters[filter](elements, value), [document]);

    const frame = () => new Promise((resolve) => nativeRequestFrame(resolve));
    const nativeRequestFrame = window.requestAnimationFrame.bind(window);

    window.browserTest = {
        requests,
        visible,
        text,
        name,
        find,
        one(steps) {
            const elements = find(steps);
            if (elements.length !== 1) {
                throw new Error(`${elements.length} elements for ${JSON.stringify(steps)}, one expected`);
            }

            return elements[0];
        },

        addRule(rule) {
            rules = [rule, ...rules];
            store();
        },
        removeRule(id) {
            rules = rules.filter((rule) => rule.id !== id);
            store();
            (waiting.get(id) ?? []).forEach((resolve) => resolve());
            waiting.delete(id);
        },

        /** What the page's activity amounts to: at rest once it stays the same for a while. */
        activity() {
            const live = [...document.querySelectorAll('[data-controller~="live"]')];
            const busy = document.readyState !== 'complete' || pending > 0
                || document.documentElement.hasAttribute('data-turbo-preview')
                || live.some((element) => !element.__component || element.__component.backendRequest);

            return busy ? null : `${location.href} ${requests.length} ${performance.getEntriesByType('resource').length}`;
        },

        /** Where to press an element, or what keeps it from being pressed. */
        async target(element, { position = null, force = false } = {}) {
            if (!visible(element)) {
                return { reason: 'not visible' };
            }
            const inside = () => {
                const { top, left, bottom, right } = element.getBoundingClientRect();

                return top >= 0 && left >= 0 && bottom <= innerHeight && right <= innerWidth;
            };
            if (!inside()) {
                element.scrollIntoView({ block: 'center', inline: 'nearest', behavior: 'instant' });
            }
            const before = element.getBoundingClientRect();
            await frame();
            await frame();
            const box = element.getBoundingClientRect();
            if (['x', 'y', 'width', 'height'].some((side) => before[side] !== box[side])) {
                return { reason: 'moving' };
            }
            const point = { x: box.x + (position?.x ?? box.width / 2), y: box.y + (position?.y ?? box.height / 2) };
            if (force) {
                return point;
            }
            if (element.disabled) {
                return { reason: 'disabled' };
            }
            const hit = document.elementFromPoint(point.x, point.y);
            if (!hit || !(element.contains(hit) || hit.closest('label')?.control === element || element.closest('label')?.contains(hit))) {
                // Behind a pinned bar: in the middle of the screen for the next try.
                element.scrollIntoView({ block: 'center', inline: 'nearest', behavior: 'instant' });

                return { reason: `covered by ${hit?.outerHTML.slice(0, 120)}` };
            }

            return point;
        },
    };

    // Symfony's debug toolbar (dev stack only) covers the bottom of the page.
    const style = new CSSStyleSheet();
    style.replaceSync('.sf-toolbar, .sf-minitoolbar { display: none !important; }');
    document.adoptedStyleSheets = [...document.adoptedStyleSheets, style];
})();

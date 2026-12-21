// Opens every GET page of the app in Chromium, logged in with a fixtures account, in French and in
// English, and fails on what no PHP test sees: a response >= 400 (page or asset), a console error, a
// JavaScript exception, a Live Component that doesn't connect, doesn't re-render or calls an action
// that doesn't exist, a serious accessibility violation (axe-core, WCAG 2.1 AA).
// Each role walks its pages again on touch screens, a 375 px phone and a 768 px tablet, where a control
// under 44 × 44 px (or squeezed to nothing) and a page wider than the screen fail too, and on the phone
// a text field under 16 px (TOUCH below).
//
// Routes come from `bin/console debug:router --format=json` (ROUTES_FILE): a new page is visited
// without changing anything here, by every role whose area (ROLES below) holds its path. Parameters
// ({id}, {number}…) are resolved through a link to that route found on a page already visited. A
// route that doesn't resolve fails: add the data to src/DataFixtures/BrowserWalkFixtures.php, or leave
// the route out in EXCLUDED with its reason.
import { readFileSync } from 'node:fs';
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';

// Accounts of src/DataFixtures/BrowserWalkFixtures.php (password UserFixtures::PASSWORD), the walk's
// own: browser.coach coaches browser.sportif, who follows a program and has a completed session and one in progress.
const PASSWORD = 'password';

// Each role walks the routes whose path starts with one of its areas, but those of its `without`
// rules (a page the role's account can't reach, walked by another role). A route of no area is never
// visited: the `unreached routes` test says so.
const ROLES = [
    { label: 'admin', email: 'browser.admin@sport-tracking.test', areas: ['/admin', '/exercises', '/profile', '/'] },
    { label: 'coach', email: 'browser.coach@sport-tracking.test', areas: ['/coaching', '/exercises', '/programs', '/sessions', '/profile', '/'] },
    {
        label: 'athlete',
        email: 'browser.sportif@sport-tracking.test',
        areas: ['/programs', '/sessions', '/profile', '/'],
        without: [
            { name: /^app_program_edit$/, reason: 'the program editor is its author\'s: browser.sportif follows their coach\'s program, the coach walks the editor' },
            { name: /^app_workout_session_recap$/, reason: 'no page of the athlete links a completed session yet (history, A6): the coach walks the summary from the athlete\'s sessions' },
        ],
    },
];
const LOCALES = ['fr', 'en'];

// Routes that don't render an HTML page for a logged-in user, with their reason. One rule by name or by path.
const EXCLUDED = [
    { name: /^_/, reason: 'internal Symfony route (profiler, debug toolbar, error page preview)' },
    { name: /^ux_live_component$/, reason: 'entry point of the Live Components, called by the pages' },
    { name: /^app_logout$/, reason: 'logs the walk\'s session out' },
    { name: /^app_login$/, reason: 'visited by each walk\'s login' },
    { name: /^app_locale_switch$/, reason: 'redirects; used by each walk to pick its language' },
    { name: /^app_profile_export$/, reason: 'downloads a JSON file, not a page (covered by ProfileControllerTest)' },
    { name: /^app_not_found$/, reason: 'catch-all route of unknown URLs: always a 404 page (covered by ErrorPageTest)' },
    { name: /^app_invitation_/, reason: 'invitation pages, reached with a secret token by a person who isn\'t logged in (covered by InvitationControllerTest)' },
];

const routes = JSON.parse(readFileSync(process.env.ROUTES_FILE ?? 'routes.json', 'utf8'));

/** JavaScript regular expression from debug:router's `pathRegex` (PCRE). */
function toRegExp(pathRegex) {
    const end = pathRegex.lastIndexOf('}');
    const source = pathRegex
        .slice(1, end)
        .replaceAll('(?P<', '(?<')
        .replace(/([+*?}])\+/g, '$1'); // possessive quantifiers, unknown to JavaScript

    return new RegExp(source); // without "u": PCRE escapes characters (\-) that this mode refuses
}

function inArea(path, area) {
    return area === '/' ? path === '/' : path === area || path.startsWith(`${area}/`);
}

function pageRoutes() {
    const result = [];
    for (const [name, route] of Object.entries(routes)) {
        if (!['GET', 'ANY'].some((method) => route.method.split('|').includes(method))) {
            continue;
        }
        if (EXCLUDED.some((rule) => rule.name?.test(name) || rule.path?.test(route.path))) {
            continue;
        }
        result.push({ name, path: route.path, regex: toRegExp(route.pathRegex), resolved: !route.path.includes('{') });
    }

    return result;
}

/**
 * Symfony's debug toolbar (dev env): it loads the page's profile right after it and sometimes gets a
 * 404 while it isn't written yet. A dev tool, not the app: ignored.
 */
function isDebugToolbar(url) {
    return /^\/(_wdt|_profiler)\//.test(url ? new URL(url).pathname : '');
}

/**
 * Errors of the current page, filled by the listeners of watch(). Two kinds of outside content are
 * replaced by empty answers, since they aren't the app:
 * - FrankenPHP's hot reload and its idiomorph (dev stack only, base.html.twig), whose open connection
 *   would keep the page from ever going idle;
 * - YouTube's embedded player (exercise videos), a third party whose own errors aren't the app's.
 */
async function watch(page) {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
    await page.route(/^https:\/\/www\.youtube(-nocookie)?\.com\//, (route) => route.fulfill({ contentType: 'text/html', body: '<!doctype html><title>video</title>' }));
    const errors = [];
    page.on('console', (message) => {
        if (message.type() === 'error' && !isDebugToolbar(message.location().url)) {
            errors.push(`console: ${message.text()}`);
        }
    });
    page.on('pageerror', (error) => errors.push(`JavaScript exception: ${error.message}`));
    page.on('response', (response) => {
        if (response.status() >= 400 && !isDebugToolbar(response.url())) {
            errors.push(`HTTP ${response.status()} on ${response.request().method()} ${response.url()}`);
        }
    });
    page.on('requestfailed', (request) => {
        const failure = request.failure()?.errorText ?? '';
        // A request cancelled by the next navigation isn't an error.
        if (!failure.includes('ERR_ABORTED') && !isDebugToolbar(request.url())) {
            errors.push(`request failed (${failure}): ${request.method()} ${request.url()}`);
        }
    });

    return errors;
}

// Accessibility rules checked by axe-core on each page (WCAG 2.1 A and AA), and the levels that fail:
// serious violations only, so that the check stays a clear signal.
const AXE_TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'];
const AXE_IMPACTS = ['serious', 'critical'];

// Known violations, to fix separately (none today): a node is left out when a
// rule has its axe id and its HTML matches. A rule hides the problem everywhere it shows up: remove
// it as soon as it is fixed. { id, html: /…/, reason: '…' }
const AXE_KNOWN = [];

/** Accessibility of the page with axe-core. Symfony's debug toolbar is left out. */
async function checkAccessibility(page, stats) {
    const problems = [];
    const { violations } = await new AxeBuilder({ page }).withTags(AXE_TAGS).exclude('.sf-toolbar').analyze();
    for (const violation of violations) {
        if (!AXE_IMPACTS.includes(violation.impact)) {
            continue;
        }
        const nodes = violation.nodes.filter((node) => {
            const rule = AXE_KNOWN.find((known) => known.id === violation.id && known.html.test(node.html));
            if (rule) {
                stats.axeKnown.add(rule);
            }

            return !rule;
        });
        if (nodes.length > 0) {
            const targets = nodes.slice(0, 3).map((node) => node.html.slice(0, 160)).join(' ; ');
            problems.push(`accessibility: ${violation.id}, ${violation.help} (${nodes.length} node(s): ${targets})`);
        }
    }

    return problems;
}

// Touch walks: each role walks its pages again on a phone (the smallest iPhone the app supports) and on a
// tablet in portrait (768 px: the sidebar is shown and the `md:` layouts begin, with a finger's targets),
// both touch screens, in French (the longer texts). Every control must be at least 44 × 44 px (Apple HIG,
// docs/ux-guidelines.md), a link inside running text being the only exception, and no page may scroll
// sideways.
const TOUCH = { locale: 'fr' };
// `phone`: Safari zooms into a text field under 16 px on an iPhone only (an iPad doesn't), so the field
// size is checked on the phone; the `md:` text-sm of fields is fine on the tablet.
const TOUCH_SCREENS = [
    { label: '375 px phone', viewport: { width: 375, height: 667 }, hasTouch: true, isMobile: true, phone: true },
    { label: '768 px tablet', viewport: { width: 768, height: 1024 }, hasTouch: true, isMobile: true, phone: false },
];
const TOUCH_MIN = 44;

/**
 * Visible controls smaller than TOUCH_MIN in either direction, measured where a finger lands. A control
 * squeezed to no width by its neighbours (a grid of fixed columns) is still visible: it fails as 0 px wide.
 */
async function checkTouchTargets(page) {
    const small = await page.evaluate((min) => {
        const selector = 'a[href], button, input:not([type="hidden"]), select, textarea, summary, [role="tab"], [role="menuitem"], [role="option"], [role="button"]';
        const visible = (el) => {
            const rect = el.getBoundingClientRect();
            const style = getComputedStyle(el);
            return (rect.width > 0 || rect.height > 0) && style.visibility !== 'hidden' && el.checkVisibility({ opacityProperty: true });
        };
        // A link in running text (other words around it in its parent): exempt (WCAG 2.5.8).
        const inText = (el) => el.tagName === 'A' && getComputedStyle(el).display === 'inline'
            && /\S/.test((el.parentElement?.textContent ?? '').replace(el.textContent, ''));
        // Where a finger lands: a checkbox or a radio with its label, a link stretched over its row
        // (an absolute ::after at inset 0, ProgramList) over that row.
        const area = (el) => {
            const rects = [el.getBoundingClientRect()];
            if (el.matches('input[type="checkbox"], input[type="radio"]')) {
                for (const label of el.labels ?? []) {
                    rects.push(label.getBoundingClientRect());
                }
            }
            const after = getComputedStyle(el, '::after');
            if (el.tagName === 'A' && after.position === 'absolute' && el.offsetParent
                && ['top', 'right', 'bottom', 'left'].every((side) => after[side] === '0px')) {
                rects.push(el.offsetParent.getBoundingClientRect());
            }
            const left = Math.min(...rects.map((r) => r.left));
            const top = Math.min(...rects.map((r) => r.top));
            return { width: Math.max(...rects.map((r) => r.right)) - left, height: Math.max(...rects.map((r) => r.bottom)) - top };
        };
        const controls = [...document.querySelectorAll(selector)].filter((el) => !el.closest('.sf-toolbar') && visible(el) && !inText(el));
        return controls
            // The outermost control only (a button inside a link is one target).
            .filter((el) => !controls.some((other) => other !== el && other.contains(el)))
            .map((el) => ({ el, size: area(el) }))
            .filter(({ size }) => Math.round(size.width) < min || Math.round(size.height) < min)
            .map(({ el, size }) => `${el.outerHTML.replace(/\s+/g, ' ').slice(0, 120)} (${Math.round(size.width)} × ${Math.round(size.height)} px)`);
    }, TOUCH_MIN);

    return small.length > 0 ? [`touch targets under ${TOUCH_MIN} × ${TOUCH_MIN} px (${small.length}): ${small.slice(0, 5).join(' ; ')}`] : [];
}

// A text field under this size makes Safari zoom the page in when it is touched (docs/ux-guidelines.md).
const FIELD_FONT_MIN = 16;

/**
 * The rest of the touch layout rules: no page wider than the screen and, on a phone, no table scrolling
 * sideways in its own container and no text field under FIELD_FONT_MIN.
 */
async function checkTouchLayout(page, phone) {
    return page.evaluate(({ fontMin, phone }) => {
        const problems = [];
        const width = document.documentElement.clientWidth;
        const visible = (el) => {
            const rect = el.getBoundingClientRect();
            return rect.width > 0 && rect.height > 0 && getComputedStyle(el).visibility !== 'hidden' && el.checkVisibility({ opacityProperty: true });
        };
        const describe = (el) => el.outerHTML.replace(/\s+/g, ' ').slice(0, 120);

        if (document.documentElement.scrollWidth > width) {
            // The innermost elements past the right edge: where to look.
            const past = (el) => el.getBoundingClientRect().right > width + 0.5;
            const wide = [...document.body.querySelectorAll('*')]
                .filter((el) => !el.closest('.sf-toolbar') && visible(el) && past(el) && ![...el.children].some(past))
                .slice(0, 3)
                .map(describe);
            problems.push(`page wider than the screen (${document.documentElement.scrollWidth} px for ${width} px), past the edge: ${wide.join(' ; ')}`);
        }

        // A list folds its secondary columns into a summary line on a phone (docs/ux-guidelines.md): its
        // table doesn't scroll sideways inside its container either.
        const tables = !phone ? [] : [...document.querySelectorAll('[data-slot="table-container"]')]
            .filter((el) => visible(el) && el.scrollWidth > el.clientWidth + 1)
            .map((el) => `${describe(el.querySelector('table') ?? el)} (${el.scrollWidth} px for ${el.clientWidth} px)`);
        if (tables.length > 0) {
            problems.push(`tables scrolling sideways (${tables.length}): ${tables.slice(0, 3).join(' ; ')}`);
        }

        const fields = !phone ? [] : [...document.querySelectorAll('input:not([type="hidden"], [type="checkbox"], [type="radio"], [type="range"], [type="color"], [type="file"], [type="submit"], [type="button"], [type="reset"], [type="image"]), select, textarea')]
            .filter((el) => !el.closest('.sf-toolbar') && visible(el) && parseFloat(getComputedStyle(el).fontSize) < fontMin)
            .map((el) => `${describe(el)} (${getComputedStyle(el).fontSize})`);
        if (fields.length > 0) {
            problems.push(`text fields under ${fontMin} px, Safari zooms in (${fields.length}): ${fields.slice(0, 5).join(' ; ')}`);
        }

        return problems;
    }, { fontMin: FIELD_FONT_MIN, phone });
}

async function settle(page) {
    await page.waitForLoadState('networkidle');
}

/**
 * Each Live Component of the page: controller connected, re-render successful, and each referenced
 * action (data-live-action-param) declared on the server.
 */
async function checkLiveComponents(page, stats) {
    if (await page.locator('[data-controller~="live"]').count() === 0) {
        return [];
    }

    const problems = [];
    const components = await page.evaluate(async () => {
        const result = [];
        // Gives Stimulus time to connect the controllers.
        for (let i = 0; i < 50 && [...document.querySelectorAll('[data-controller~="live"]')].some((el) => !el.__component); i++) {
            await new Promise((resolve) => setTimeout(resolve, 100));
        }
        for (const el of document.querySelectorAll('[data-controller~="live"]')) {
            const name = el.getAttribute('data-live-name-value');
            const url = (el.getAttribute('data-live-url-value') ?? '').split('?')[0];
            const actions = [...el.querySelectorAll('[data-live-action-param]')]
                .filter((node) => node.closest('[data-controller~="live"]') === el)
                .map((node) => node.getAttribute('data-live-action-param').split('|').pop().replace(/\(.*\)$/, '').trim());
            const entry = { name, url, actions: [...new Set(actions)], error: null };
            if (!el.__component) {
                entry.error = 'live controller not connected';
            } else {
                try {
                    const response = await el.__component.render();
                    const status = response.response.status;
                    const type = response.response.headers.get('Content-Type') ?? '';
                    if (status >= 400 || !type.includes('application/vnd.live-component+html')) {
                        entry.error = `re-render failed: HTTP ${status} (${type})`;
                    }
                } catch (error) {
                    entry.error = `re-render failed: ${error}`;
                }
            }
            result.push(entry);
        }

        return result;
    });
    await settle(page);

    stats.components += components.length;
    for (const component of components) {
        if (component.error) {
            problems.push(`Live Component ${component.name}: ${component.error}`);
        }
        // A probe with no effect, sent outside the page (page.request) so that it doesn't count as a
        // page error: without signed props, a real action (#[LiveAction]) fails at hydration (400
        // "Missing @checksum") before running; a method without #[LiveAction] answers 404 and a
        // missing method 500, before hydration.
        for (const action of component.actions) {
            stats.actions++;
            const response = await page.request.post(`${component.url}/${encodeURIComponent(action)}`, {
                headers: { Accept: 'application/vnd.live-component+html', 'X-Requested-With': 'XMLHttpRequest' },
                multipart: { data: JSON.stringify({ props: {}, updated: {} }) },
                maxRedirects: 0,
            });
            if (response.status() !== 400) {
                problems.push(`Live Component ${component.name}: action "${action}" (data-live-action-param) isn't a #[LiveAction] of the component (probe: HTTP ${response.status()}, 400 expected)`);
            }
        }
    }

    return problems;
}

async function visit(page, errors, url, testInfo, label, stats) {
    stats.pages++;
    errors.length = 0;
    const response = await page.goto(url, { waitUntil: 'load' });
    await settle(page);
    const problems = [...errors];
    if (!response || response.status() >= 400) {
        problems.unshift(`HTTP ${response?.status()} on the page`);
    }
    if (new URL(page.url()).pathname === '/login' && !url.endsWith('/login')) {
        problems.unshift('redirected to the login page');
    }
    errors.length = 0;
    problems.push(...await checkLiveComponents(page, stats), ...errors);
    problems.push(...await checkAccessibility(page, stats));
    if (stats.touch) {
        problems.push(...await checkTouchTargets(page), ...await checkTouchLayout(page, stats.touch.phone));
    }

    const links = await page.locator('a[href]').evaluateAll((anchors) => anchors.map((a) => a.href));
    if (problems.length > 0) {
        await testInfo.attach(`${label}.png`, { body: await page.screenshot({ fullPage: true }), contentType: 'image/png' });
    }

    return { problems: [...new Set(problems)], links };
}

/** Logs in through the form, after picking the language on the login page. */
async function login(page, errors, role, locale, testInfo, stats) {
    await page.goto(`/locale/${locale}`);
    const { problems } = await visit(page, errors, '/login', testInfo, 'login', stats);
    expect.soft(problems, 'page /login').toEqual([]);
    expect(await page.locator('html').getAttribute('lang'), 'language of the login page').toBe(locale);
    await page.locator('#email').fill(role.email);
    await page.locator('#password').fill(PASSWORD);
    // The language buttons of the login page are submit buttons too, in their own form.
    await page.locator('form:not([data-test="locale-switcher"]) button[type="submit"]').click();
    await page.waitForURL((url) => url.pathname !== '/login', { timeout: 15_000 }).catch(() => {});
    expect(new URL(page.url()).pathname, `login of ${role.email} failed: ${errors.join(' ; ')}`).not.toBe('/login');
}

/**
 * Visits the routes with no parameter left, then resolves the others through the links found, until
 * none resolves any more.
 */
async function crawl(page, errors, testInfo, list, stats) {
    const pending = list.filter((route) => !route.resolved);
    let queue = list.filter((route) => route.resolved).map((route) => ({ route, url: route.path }));
    const links = new Set();
    const origin = new URL(testInfo.project.use.baseURL).origin;

    for (;;) {
        for (const { route, url } of queue) {
            await test.step(`${route.name} ${url}`, async () => {
                const result = await visit(page, errors, url, testInfo, route.name, stats);
                result.links.forEach((link) => links.add(link));
                expect.soft(result.problems, `${route.name} (${url})`).toEqual([]);
            });
        }
        queue = [];
        for (const route of [...pending]) {
            const url = [...links].map((link) => new URL(link)).find((link) => link.origin === origin && route.regex.test(link.pathname));
            if (url) {
                queue.push({ route, url: url.pathname });
                pending.splice(pending.indexOf(route), 1);
            }
        }
        if (queue.length === 0) {
            break;
        }
    }

    console.log(`${testInfo.title}: ${stats.pages} pages, ${stats.components} Live Components re-rendered, ${stats.actions} Live actions checked.`);
    for (const rule of stats.axeKnown) {
        console.log(`  accessibility, known violation left out: ${rule.id} (${rule.reason})`);
    }
    for (const route of pending) {
        expect.soft(route.path, `${route.name}: no link to this route on the visited pages (add the data to src/DataFixtures/BrowserWalkFixtures.php, or leave the route out in EXCLUDED)`).toBe('resolved');
    }
}

/** Logs the role in and walks every page of its areas; `touch` (one of TOUCH_SCREENS) adds the touch checks. */
async function walk(page, testInfo, role, locale, touch = null) {
    const stats = { pages: 0, components: 0, actions: 0, axeKnown: new Set(), touch };
    const errors = await watch(page);
    await login(page, errors, role, locale, testInfo, stats);
    const list = pageRoutes().filter((route) => role.areas.some((area) => inArea(route.path, area))
        && !(role.without ?? []).some((rule) => rule.name.test(route.name)));
    await crawl(page, errors, testInfo, list, stats);
}

for (const role of ROLES) {
    for (const locale of LOCALES) {
        test(`${role.label} (${locale}): pages of ${role.areas.join(', ')}`, async ({ page }, testInfo) => {
            await walk(page, testInfo, role, locale);
        });
    }
}

for (const screen of TOUCH_SCREENS) {
    test.describe(`touch, ${screen.label}`, () => {
        test.use({ viewport: screen.viewport, hasTouch: screen.hasTouch, isMobile: screen.isMobile });

        for (const role of ROLES) {
            test(`${role.label} (${TOUCH.locale}, ${screen.label} touch screen): touch layout of ${role.areas.join(', ')}`, async ({ page }, testInfo) => {
                await walk(page, testInfo, role, TOUCH.locale, screen);
            });
        }
    });
}

test('unreached routes: every page belongs to a role\'s area', () => {
    const unreached = pageRoutes()
        .filter((route) => !ROLES.some((role) => role.areas.some((area) => inArea(route.path, area))))
        .map((route) => `${route.name} (${route.path})`);
    expect(unreached, 'add the path to a role\'s areas in ROLES, or leave the route out in EXCLUDED').toEqual([]);
});

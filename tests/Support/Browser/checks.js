// What every page has to respect whatever it shows (App\Tests\Support\Browser\PageChecks): each check gives the
// list of its problems. Symfony's debug toolbar is hidden (page.js), and left out here.
(() => {
    const TOOLBAR = '.sf-toolbar, .sf-minitoolbar';
    const shown = (element) => getComputedStyle(element).visibility !== 'hidden' && element.checkVisibility({ opacityProperty: true });
    const visible = (element) => {
        const { width, height } = element.getBoundingClientRect();

        return width > 0 && height > 0 && shown(element);
    };
    const describe = (element, length = 120) => element.outerHTML.replace(/\s+/g, ' ').slice(0, length);
    const fontSize = (element) => parseFloat(getComputedStyle(element).fontSize);
    const report = (problem, elements, shownOnes = 3) => (elements.length > 0 ? [`${problem} (${elements.length}): ${elements.slice(0, shownOnes).join(' ; ')}`] : []);

    /**
     * Waits for the colour transitions started by a change of appearance: axe would read a colour halfway. An endless
     * animation (a spinner) never finishes: only the others are awaited, and never longer than a second.
     */
    const animationsEnd = async () => {
        const finite = () => document.getAnimations().filter(({ effect }) => effect?.getComputedTiming().iterations !== Infinity);
        const deadline = performance.now() + 1000;
        // A transition can start another once it ends (a colour that follows a parent's).
        for (let running = finite(); running.length > 0 && performance.now() < deadline; running = finite()) {
            await Promise.race([
                Promise.all(running.map((animation) => animation.finished.catch(() => {}))),
                new Promise((resolve) => setTimeout(resolve, deadline - performance.now())),
            ]);
            await new Promise((resolve) => requestAnimationFrame(resolve));
        }
    };

    window.browserChecks = {
        /** WCAG 2.1 A and AA with axe-core, serious violations only so that the check stays a clear signal. */
        async accessibility(rules = null) {
            await animationsEnd();
            const { violations } = await axe.run({ exclude: [['.sf-toolbar'], ['.sf-minitoolbar']] }, {
                runOnly: rules ? { type: 'rule', values: rules } : { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] },
                resultTypes: ['violations'],
            });

            return violations.filter(({ impact }) => ['serious', 'critical'].includes(impact))
                .flatMap(({ id, help, nodes }) => report(`accessibility: ${id}, ${help}`, nodes.map(({ html }) => html.slice(0, 160))));
        },

        /** No page wider than its window. */
        sideScroll() {
            const width = document.documentElement.clientWidth;
            if (document.documentElement.scrollWidth <= width) {
                return [];
            }
            // The innermost elements past the right edge: where to look.
            const past = (element) => element.getBoundingClientRect().right > width + 0.5;
            const wide = [...document.body.querySelectorAll('*')]
                .filter((element) => !element.closest(TOOLBAR) && visible(element) && past(element) && ![...element.children].some(past))
                .map((element) => describe(element));

            return [`page wider than the window (${document.documentElement.scrollWidth} px for ${width} px), past the edge: ${wide.slice(0, 3).join(' ; ')}`];
        },

        /**
         * The design rules of docs/ux-guidelines.md ("Apple's Human Interface Guidelines") a browser sees: the system
         * font (or its monospace), no text under iOS's smallest size, and in the page itself the sizes of the type
         * scale only (a text without a size class falls back to the browser's 16 px). DesignTokensTest checks the
         * classes; this checks what they end up as, the kit's styles and the browser's own included.
         */
        design({ fonts, minFontSize, scale }) {
            // An element with text of its own, not only its children's.
            const texts = [...document.body.querySelectorAll('*')].filter((element) => !element.closest(`${TOOLBAR}, script, style, template, noscript, svg, .sr-only`)
                && [...element.childNodes].some((node) => node.nodeType === Node.TEXT_NODE && /\S/.test(node.textContent))
                && visible(element));
            const family = (element) => getComputedStyle(element).fontFamily;
            const first = (families) => families.split(',')[0].trim().replace(/^["']|["']$/g, '');
            const withSize = (element) => `${describe(element, 100)} (${getComputedStyle(element).fontSize})`;

            return [
                ...report('text off the type scale, add its text-* class', texts.filter((element) => element.closest('main') && !scale.includes(fontSize(element))).map(withSize)),
                ...report('text outside the system font', texts.filter((element) => !fonts.includes(first(family(element)))).map((element) => `${describe(element, 100)} (${family(element)})`)),
                ...report(`text under ${minFontSize} px, iOS's smallest size`, texts.filter((element) => fontSize(element) < minFontSize).map(withSize)),
            ];
        },

        /** Every signed-in page, its pinned header included, is on the grouped background (docs/ux-guidelines.md, "Page structure"). */
        background() {
            const inset = document.querySelector('[data-slot="sidebar-inset"]');
            if (!inset) {
                return []; // a page without an account
            }
            const probe = document.body.appendChild(document.createElement('div'));
            probe.style.backgroundColor = 'var(--grouped)';
            const grouped = getComputedStyle(probe).backgroundColor;
            probe.remove();

            return [inset, inset.querySelector(':scope > header')]
                .filter((element) => getComputedStyle(element).backgroundColor !== grouped)
                .map((element) => `${element.dataset.slot ?? 'the page header'} isn't on the grouped background: ${getComputedStyle(element).backgroundColor}, ${grouped} expected`);
        },

        /**
         * The visible controls smaller than `min` in either direction, measured where a finger lands. A control squeezed
         * to no width by its neighbours (a grid of fixed columns) is still visible: it fails as 0 px wide.
         */
        touchTargets(min) {
            const selector = 'a[href], button, input:not([type="hidden"]), select, textarea, summary, [role="tab"], [role="menuitem"], [role="option"], [role="button"]';
            // A link in running text (other words around it in its parent): exempt (WCAG 2.5.8).
            const inText = (element) => element.tagName === 'A' && getComputedStyle(element).display === 'inline'
                && /\S/.test((element.parentElement?.textContent ?? '').replace(element.textContent, ''));
            // Where a finger lands: a checkbox or a radio with its label, a link stretched over its row (an absolute
            // ::after at inset 0, ProgramList) over that row.
            const area = (element) => {
                const boxes = [element.getBoundingClientRect()];
                if (element.matches('input[type="checkbox"], input[type="radio"]')) {
                    boxes.push(...[...element.labels ?? []].map((label) => label.getBoundingClientRect()));
                }
                const after = getComputedStyle(element, '::after');
                if (element.tagName === 'A' && after.position === 'absolute' && element.offsetParent
                    && ['top', 'right', 'bottom', 'left'].every((side) => after[side] === '0px')) {
                    boxes.push(element.offsetParent.getBoundingClientRect());
                }
                const size = (start, end) => Math.round(Math.max(...boxes.map((box) => box[end])) - Math.min(...boxes.map((box) => box[start])));

                return { width: size('left', 'right'), height: size('top', 'bottom') };
            };
            const controls = [...document.querySelectorAll(selector)].filter((element) => {
                const { width, height } = element.getBoundingClientRect();

                return !element.closest(TOOLBAR) && (width > 0 || height > 0) && shown(element) && !inText(element);
            });

            return report(`touch targets under ${min} × ${min} px`, controls
                // The outermost control only (a button inside a link is one target).
                .filter((element) => !controls.some((other) => other !== element && other.contains(element)))
                .map((element) => ({ element, ...area(element) }))
                .filter(({ width, height }) => width < min || height < min)
                .map(({ element, width, height }) => `${describe(element)} (${width} × ${height} px)`), 5);
        },

        /**
         * On a phone: a list folds its secondary columns into a summary line, so no table scrolls sideways inside its
         * container, and no text field is small enough for Safari to zoom in when it is touched.
         */
        phoneLayout(minFieldFontSize) {
            const tables = [...document.querySelectorAll('[data-slot="table-container"]')]
                .filter((element) => visible(element) && element.scrollWidth > element.clientWidth + 1)
                .map((element) => `${describe(element.querySelector('table') ?? element)} (${element.scrollWidth} px for ${element.clientWidth} px)`);
            const notText = ['hidden', 'checkbox', 'radio', 'range', 'color', 'file', 'submit', 'button', 'reset', 'image'].map((type) => `[type="${type}"]`).join(', ');
            const fields = [...document.querySelectorAll(`input:not(${notText}), select, textarea`)]
                .filter((element) => !element.closest(TOOLBAR) && visible(element) && fontSize(element) < minFieldFontSize)
                .map((element) => `${describe(element)} (${fontSize(element)} px)`);

            return [
                ...report('tables scrolling sideways', tables),
                ...report(`text fields under ${minFieldFontSize} px, Safari zooms in`, fields, 5),
            ];
        },

        /** Each Live Component renders again when asked. */
        async liveComponents() {
            const problems = [];
            for (const element of document.querySelectorAll('[data-controller~="live"]')) {
                const name = `Live Component ${element.getAttribute('data-live-name-value')}`;
                try {
                    const { response } = await element.__component.render();
                    const type = response.headers.get('Content-Type') ?? '';
                    if (response.status >= 400 || !type.includes('application/vnd.live-component+html')) {
                        problems.push(`${name}: re-render failed: HTTP ${response.status} (${type})`);
                    }
                } catch (error) {
                    problems.push(`${name}: re-render failed: ${error}`);
                }
            }

            return problems;
        },

        /**
         * Each action the page's Live Components name (data-live-action-param) is a #[LiveAction]. Without signed props,
         * a real action fails at hydration (400, "Missing @checksum") before it runs; a method without the attribute
         * answers 404 and a missing one 500, before hydration.
         */
        async liveActions() {
            const actions = new Map();
            for (const element of document.querySelectorAll('[data-controller~="live"] [data-live-action-param]')) {
                const component = element.closest('[data-controller~="live"]');
                const action = element.getAttribute('data-live-action-param').split('|').pop().replace(/\(.*\)$/, '').trim();
                const url = `${component.getAttribute('data-live-url-value').split('?')[0]}/${encodeURIComponent(action)}`;
                actions.set(url, `Live Component ${component.getAttribute('data-live-name-value')}: action "${action}" (data-live-action-param)`);
            }
            const problems = await Promise.all([...actions].map(async ([url, action]) => {
                const body = new FormData();
                body.append('data', JSON.stringify({ props: {}, updated: {} }));
                const { status } = await fetch(url, {
                    method: 'POST',
                    headers: { Accept: 'application/vnd.live-component+html', 'X-Requested-With': 'XMLHttpRequest' },
                    body,
                    redirect: 'manual',
                });

                return status === 400 ? [] : [`${action} isn't a #[LiveAction] of the component (probe: HTTP ${status}, 400 expected)`];
            }));

            return problems.flat();
        },
    };
})();

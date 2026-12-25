import { Controller } from '@hotwired/stimulus';

/**
 * What shows while the next page is slow to answer, in place of Turbo's progress bar, on every page
 * (templates/base.html.twig). `data-page-loading` on <html> shows a skeleton (layout/_page_skeleton.html.twig)
 * over a signed-in page, whose content it only hides: the page keeps its height, so its scroll position, for
 * "Back". It dims the login, invitation and forgotten password pages. On <html> because Turbo keeps a copy of the <body>, which
 * must not come back still loading.
 *
 * The page that arrives, or its copy shown meanwhile, replaces the <body>: disconnect() ends the wait.
 */
export default class extends Controller {
    #timer;

    disconnect() {
        this.stop();
    }

    start({ detail }) {
        clearTimeout(this.#timer);
        // A link within the page (`#…`) is a visit for Turbo, but the reader stays on the page. A form has no url.
        const [page, anchor] = (detail.url ?? '').split('#');
        if (anchor !== undefined && page === window.location.href.split('#')[0]) {
            return;
        }
        // A fast page replaces the other directly: a skeleton seen for an instant would only flicker.
        this.#timer = setTimeout(() => document.documentElement.toggleAttribute('data-page-loading', true), 300);
    }

    stop() {
        clearTimeout(this.#timer);
        document.documentElement.removeAttribute('data-page-loading');
    }
}

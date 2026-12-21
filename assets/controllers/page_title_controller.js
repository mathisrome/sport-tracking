import { Controller } from '@hotwired/stimulus';

/*
 * The page header's title (layout/app.html.twig) stays hidden while the page's own <h1> is on screen, and
 * shows once it has scrolled under the header: the title reads once, like a large title collapsing into
 * the navigation bar (Apple HIG, Navigation bars). The layout renders it hidden, so it doesn't flash on
 * load; without an <h1> in <main> (or an IntersectionObserver), it shows at once.
 *
 * The copy Turbo keeps of a page holds it hidden again, as the layout renders it (reset, on turbo:before-cache):
 * shown at the top of the page on the next visit, it would flash there.
 */
export default class extends Controller {
    static targets = ['title'];

    connect() {
        const heading = document.querySelector('main h1');
        if (!heading || !('IntersectionObserver' in window)) {
            this.toggle(true);
            return;
        }

        this.observer = new IntersectionObserver(
            ([entry]) => this.toggle(!entry.isIntersecting),
            { rootMargin: `-${this.element.offsetHeight}px 0px 0px 0px` },
        );
        this.observer.observe(heading);
    }

    disconnect() {
        this.observer?.disconnect();
    }

    reset() {
        this.observer?.disconnect();
        this.toggle(false);
    }

    toggle(visible) {
        if (!this.hasTitleTarget) {
            return;
        }
        this.titleTarget.classList.toggle('opacity-0', !visible);
        if (visible) {
            this.titleTarget.removeAttribute('aria-hidden');
        } else {
            this.titleTarget.setAttribute('aria-hidden', 'true');
        }
    }
}

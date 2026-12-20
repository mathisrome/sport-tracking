import { Controller } from '@hotwired/stimulus';

/**
 * The YouTube player of an exercise, inside a drawer: the <iframe> is added when the <dialog> opens
 * and removed when it closes. Nothing reaches YouTube until the athlete asks for the video (§8,
 * RGPD), and closing the drawer stops it.
 *
 * The element carries `data-live-ignore`: a Live Component re-render (a note saved, a set logged)
 * leaves it and the player it holds alone. (`data-skip-morph` would not: it copies the server's
 * empty content in.)
 */
export default class extends Controller {
    static values = {
        src: String,
        title: String,
    };

    connect() {
        this.dialog = this.element.closest('dialog');
        if (!this.dialog) {
            return;
        }
        this.observer = new MutationObserver(() => this.#sync());
        this.observer.observe(this.dialog, { attributes: true, attributeFilter: ['open'] });
        this.#sync();
    }

    disconnect() {
        this.observer?.disconnect();
        this.element.replaceChildren();
    }

    #sync() {
        if (!this.dialog.open) {
            this.element.replaceChildren();

            return;
        }
        if (this.element.querySelector('iframe')) {
            return;
        }

        const iframe = document.createElement('iframe');
        iframe.src = this.srcValue;
        iframe.title = this.titleValue;
        iframe.className = 'size-full';
        iframe.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share';
        iframe.allowFullscreen = true;
        // Without a Referer, YouTube refuses the embed ("Error 153").
        iframe.referrerPolicy = 'strict-origin-when-cross-origin';
        this.element.append(iframe);
    }
}

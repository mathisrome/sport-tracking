import { Controller } from '@hotwired/stimulus';
import { visit } from '@hotwired/turbo';
import { sync } from '../push_device.js';
import { isReady } from '../rest_sound.js';

/**
 * On every signed-in page (PushSettings): a device whose notifications are on stays known to the server, and the
 * service worker (public/sw.js) learns which page is on screen.
 */
export default class extends Controller {
    initialize() {
        this.answer = this.answer.bind(this);
    }

    connect() {
        // Offline, or the push service is down: tried again on the next page.
        sync().catch(() => {});
        navigator.serviceWorker?.addEventListener('message', this.answer);
        navigator.serviceWorker?.startMessages();
    }

    disconnect() {
        navigator.serviceWorker?.removeEventListener('message', this.answer);
    }

    answer({ data, ports }) {
        if (data.path) {
            const here = data.path === window.location.pathname;
            ports[0].postMessage(here ? (isReady() ? 'ready' : 'here') : null);
        } else if (data.visit && data.visit !== window.location.pathname) {
            visit(data.visit);
        }
    }
}

import { Controller } from '@hotwired/stimulus';

/**
 * Keeps the screen on while the element is on the page (§8: a session at the gym), with the Screen
 * Wake Lock API. The browser releases the lock whenever the page is hidden: it is taken again when the
 * page comes back. Does nothing where the API is missing or refused (low battery, no HTTPS).
 */
export default class extends Controller {
    connect() {
        this.onVisibilityChange = () => {
            if ('visible' === document.visibilityState) {
                this.request();
            }
        };
        document.addEventListener('visibilitychange', this.onVisibilityChange);
        this.request();
    }

    disconnect() {
        document.removeEventListener('visibilitychange', this.onVisibilityChange);
        this.sentinel?.release().catch(() => {});
        this.sentinel = null;
    }

    async request() {
        if (!('wakeLock' in navigator) || (this.sentinel && !this.sentinel.released)) {
            return;
        }

        try {
            this.sentinel = await navigator.wakeLock.request('screen');
        } catch {
            // Refused: the screen simply follows the phone's settings.
        }
    }
}

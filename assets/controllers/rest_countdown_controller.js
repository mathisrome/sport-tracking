import { Controller } from '@hotwired/stimulus';

/**
 * Counts down to the end of a rest (RestTimerBar), an instant kept by the server: nothing is lost while the
 * phone freezes the page, the time left is computed again when it comes back. At the end, the label says so
 * (a live region) and what only serves a running rest is hidden.
 *
 * `ends-at` and `now` are the server's: their difference gives the end on the phone's own clock, which may
 * be wrong. It is kept on the element (`anchor`), since a copy of the page brought back by Turbo has an old
 * `now`, and computed again when "+15 s" moves the end.
 */
export default class extends Controller {
    static targets = ['label', 'whileRunning'];
    static values = { endsAt: Number, now: Number, anchor: Object, runningLabel: String, overLabel: String };

    #timeout;

    initialize() {
        this.update = this.update.bind(this);
    }

    connect() {
        document.addEventListener('visibilitychange', this.update);
        this.update();
    }

    disconnect() {
        document.removeEventListener('visibilitychange', this.update);
        clearTimeout(this.#timeout);
    }

    endsAtValueChanged() {
        if (this.anchorValue.endsAt !== this.endsAtValue) {
            this.anchorValue = { endsAt: this.endsAtValue, at: Date.now() + this.endsAtValue - this.nowValue };
        }
        this.update();
    }

    update() {
        clearTimeout(this.#timeout);
        const left = Math.max(0, this.anchorValue.at - Date.now());
        const seconds = Math.ceil(left / 1000);
        const label = left > 0 ? this.runningLabelValue : this.overLabelValue;
        if (this.labelTarget.textContent !== label) {
            this.labelTarget.textContent = label;
        }
        if (0 === left && this.whileRunningTargets.includes(document.activeElement)) {
            // The button in focus is about to hide: its group takes the focus, not <body>.
            this.element.closest('[role="group"]')?.focus();
        }
        // As large as the time it stands in for: read at a glance.
        this.labelTarget.classList.toggle('text-lg', 0 === left);
        this.labelTarget.classList.toggle('font-semibold', 0 === left);
        this.labelTarget.classList.toggle('text-sm', left > 0);
        for (const element of this.whileRunningTargets) {
            element.hidden = 0 === left;
            if ('timer' === element.getAttribute('role')) {
                element.textContent = `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
            }
        }
        if (left > 0) {
            this.#timeout = setTimeout(this.update, left % 1000 || 1000);
        }
    }
}

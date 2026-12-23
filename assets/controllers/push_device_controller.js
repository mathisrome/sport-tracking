import { Controller } from '@hotwired/stimulus';
import { CHOICE, STATE, disable, enable, getChoice, getState, setChoice, sync } from '../push_device.js';

/**
 * Notifications on this device: the profile's setting, or what asks for them at the first session (`prompt`).
 * The element shows once the browser has said where they stand, with the panels whose `data-states` names that
 * state. The prompt shows only while there is something to answer, until it is answered.
 */
export default class extends Controller {
    static targets = ['panel', 'switch', 'button', 'error'];
    static values = { prompt: Boolean };

    async connect() {
        const state = await getState();
        const asks = null === getChoice() && [STATE.off, STATE.install].includes(state);
        if (STATE.unavailable !== state && (!this.promptValue || asks)) {
            this.#show(state);
            this.element.hidden = false;
        }
        if (!this.promptValue) {
            // The browser may have lost its subscription, being renewed (push_sync_controller.js).
            await sync().catch(() => {});
            if ('true' !== this.element.getAttribute('aria-busy')) {
                this.#show(await getState());
            }
        }
    }

    toggle(event) {
        return this.#change(event.currentTarget.checked ? enable : disable);
    }

    enable() {
        return this.#change(enable);
    }

    /** The prompt, answered with "Later" or read: never again on this device; the profile keeps the setting. */
    dismiss() {
        if (null === getChoice()) {
            setChoice(CHOICE.later);
        }
        this.element.hidden = true;
        // The button pressed is gone: the page takes the focus, not <body>.
        document.getElementById('main')?.focus({ preventScroll: true });
    }

    async #change(action) {
        const focused = document.activeElement;
        this.#setBusy(true);
        this.errorTarget.hidden = true;
        let state;
        try {
            state = await action();
        } catch {
            this.errorTarget.hidden = false;
            state = await getState();
        }
        this.#setBusy(false);
        this.#show(state);
        this.#restoreFocus(focused);
        if (STATE.blocked === state && this.promptValue) {
            setChoice(CHOICE.later);
        }
    }

    #show(state) {
        for (const panel of this.panelTargets) {
            panel.hidden = !panel.dataset.states.split(' ').includes(state);
        }
        for (const element of this.switchTargets) {
            element.checked = STATE.on === state;
        }
    }

    /** Lost when the control pressed was disabled, or is now gone: then the button that took its place. */
    #restoreFocus(focused) {
        if (this.element.contains(focused) && document.activeElement === document.body) {
            [focused, ...this.element.querySelectorAll('button')].find((element) => element.checkVisibility())?.focus();
        }
    }

    #setBusy(busy) {
        for (const element of [...this.switchTargets, ...this.buttonTargets]) {
            element.disabled = busy;
        }
        this.element.setAttribute('aria-busy', String(busy));
    }
}

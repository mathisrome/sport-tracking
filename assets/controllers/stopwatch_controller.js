import { Controller } from '@hotwired/stimulus';

/** What the two fields can hold: 99 min 59. */
const MAX_SECONDS = 5999;
/** "Start" and "Stop" take each other's place: the second tap of a double one is ignored, for this long (ms). */
const DOUBLE_TAP = 500;

/**
 * Times a set done as fast as possible (SetLogForm): "Start", then "Stop" writes the time in the minutes and seconds
 * fields, where it can be corrected. Until then they are hidden: "Enter the time" shows them, to type it instead. "Validate" pressed while it runs stops it first. "Cancel" gives the run up and
 * leaves the fields as they were.
 *
 * What is kept is the instant it started, in the phone's storage: reloading the page, closing the app or losing the
 * network changes nothing to the time. A time stopped but not validated yet is kept too, until it is corrected by
 * hand or its set is logged. Without storage (private browsing), it runs as long as the page.
 */
export default class extends Controller {
    static targets = ['idle', 'running', 'fields', 'type', 'readout', 'start', 'stop', 'minutes', 'seconds'];
    // live: false on the page used without a network, which has no Live Component.
    static values = { key: String, logged: Boolean, live: { type: Boolean, default: true } };

    #timeout;
    /** { startedAt } while it runs, { seconds } once stopped, null otherwise. */
    #state = null;
    /** The fields stay shown once there was something in them, even emptied. */
    #typing = false;
    #pressedAt = -Infinity;

    initialize() {
        this.update = this.update.bind(this);
        this.onClick = (event) => {
            if (event.target.closest('[type="submit"]') && this.#state?.startedAt) {
                this.stop();
            }
        };
        this.onInput = (event) => {
            if (this.minutesTargets.includes(event.target) || this.secondsTargets.includes(event.target)) {
                this.#keep(null);
            }
        };
    }

    connect() {
        // Before the form is sent, so that the time goes with it.
        this.element.addEventListener('click', this.onClick, true);
        this.element.addEventListener('input', this.onInput);
        document.addEventListener('visibilitychange', this.update);
        if (this.loggedValue) {
            // Without a network, the row of a stored set keeps its fields.
            this.update();

            return;
        }
        this.#state = this.#read();
        this.update();
        this.#restore();
    }

    disconnect() {
        this.element.removeEventListener('click', this.onClick, true);
        this.element.removeEventListener('input', this.onInput);
        document.removeEventListener('visibilitychange', this.update);
        clearTimeout(this.#timeout);
    }

    /** The set was logged: its time is in it. Deleted since, it starts again from nothing. */
    loggedValueChanged(logged) {
        if (logged) {
            this.#keep(null);
            this.#typing = false;
            clearTimeout(this.#timeout);
        }
    }

    start() {
        if (this.#isDoubleTap()) {
            return;
        }
        this.#keep({ startedAt: Date.now() });
        this.update();
        this.stopTarget.focus();
    }

    /** "Enter the time": no stopwatch for this set. */
    type() {
        this.#typing = true;
        this.update();
        this.minutesTarget.focus();
    }

    /** The "Stop" button. "Validate" stops it too, whenever it is pressed. */
    pressStop() {
        if (!this.#isDoubleTap()) {
            this.stop();
        }
    }

    stop() {
        this.#fill(this.#elapsed());
        this.update();
        this.startTarget.focus();
    }

    /** The time the fields still show, stopped before, is kept again: "Start" had replaced it. */
    cancel() {
        const seconds = 60 * Number(this.minutesTarget.value) + Number(this.secondsTarget.value);
        this.#keep(seconds > 0 ? { seconds } : null);
        this.update();
        this.startTarget.focus();
    }

    update() {
        clearTimeout(this.#timeout);
        const running = Boolean(this.#state?.startedAt);
        this.idleTargets.forEach((element) => (element.hidden = running));
        this.runningTargets.forEach((element) => (element.hidden = !running));
        // Without that button, on a stored set being corrected, the fields always show.
        if (this.hasTypeTarget) {
            this.#typing ||= [...this.minutesTargets, ...this.secondsTargets].some((field) => '' !== field.value);
            this.fieldsTargets.forEach((element) => (element.hidden = running || !this.#typing));
            this.typeTarget.hidden = running || this.#typing;
        }
        if (running && this.hasReadoutTarget) {
            const seconds = this.#elapsed();
            this.readoutTarget.textContent = `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
            this.#timeout = setTimeout(this.update, 1000 - ((Date.now() - this.#state.startedAt) % 1000));
        }
    }

    /** Puts back a time stopped before the page was reloaded, once Live listens: it would not know of it otherwise. */
    async #restore() {
        if (this.liveValue) {
            const { getComponent } = await import('@symfony/ux-live-component');
            await getComponent(this.element);
        }
        if (this.#state?.seconds && this.hasMinutesTarget && '' === this.minutesTarget.value && '' === this.secondsTarget.value) {
            this.#fill(this.#state.seconds);
            this.update();
        }
    }

    #isDoubleTap() {
        const now = performance.now();
        const isDoubleTap = now - this.#pressedAt < DOUBLE_TAP;
        if (!isDoubleTap) {
            this.#pressedAt = now;
        }

        return isDoubleTap;
    }

    /** Whole seconds, as shown. */
    #elapsed() {
        return Math.min(MAX_SECONDS, Math.max(0, Math.floor((Date.now() - this.#state.startedAt) / 1000)));
    }

    #fill(elapsed) {
        // The server refuses a time of 0.
        const seconds = Math.max(1, elapsed);
        this.#typing = true;
        const fields = [[this.minutesTarget, Math.floor(seconds / 60)], [this.secondsTarget, seconds % 60]];
        fields.forEach(([field, value]) => (field.value = value));
        // As if typed: the row counts as not saved yet (unsaved_sets_controller.js) and Live reads the fields.
        for (const type of ['input', 'change']) {
            fields.forEach(([field]) => field.dispatchEvent(new Event(type, { bubbles: true })));
        }
        this.#keep({ seconds });
    }

    #read() {
        try {
            return JSON.parse(localStorage.getItem(this.keyValue));
        } catch {
            return null;
        }
    }

    #keep(state) {
        this.#state = state;
        try {
            if (null === state) {
                localStorage.removeItem(this.keyValue);
            } else {
                localStorage.setItem(this.keyValue, JSON.stringify(state));
            }
        } catch {
            // Storage refused (private browsing): the page keeps it.
        }
    }
}

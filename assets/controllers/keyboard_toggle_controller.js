import { Controller } from '@hotwired/stimulus';

/** Longest wait for iOS to draw the new keyboard, when the visual viewport doesn't signal it. */
const KEYBOARD_SWITCH_MAX_WAIT = 400;

/**
 * Switches a field between the numeric keyboard and the full one on a phone (`inputmode`), e.g. a load
 * typed as a number ("82,5") or as a label ("PDC"), and keeps the field focused.
 *
 * iOS Safari keeps the keyboard it opened while the field keeps the focus: a new `inputmode`, even after
 * blur() and focus(), only shows on the next focus coming from elsewhere. So the focus goes, within the
 * tap, to a temporary field that already asks for the new keyboard (the keyboard stays open and switches),
 * then comes back to the field once the keyboard has changed: the visual viewport resizes (the two
 * keyboards differ in height), or KEYBOARD_SWITCH_MAX_WAIT at the latest. What is typed meanwhile goes
 * to the field too.
 *
 * Leaving the field for the temporary one sends its value (`change`), and the Live Component's re-render
 * gives back the server's keyboard (numeric unless the value is a label): the athlete's choice wins
 * over it for as long as the field lives.
 *
 * The button names the keyboard it brings, as iOS's own key does: "ABC" from the numeric one, "123" from
 * the full one (`label` target, `letters` / `numbers` values).
 */
export default class extends Controller {
    static targets = ['input', 'label'];
    static values = { letters: String, numbers: String };

    /** The keyboard the athlete chose with the button, kept through re-renders; null until then. */
    #chosenMode = null;
    #observer = null;

    inputTargetConnected(input) {
        this.#observer = new MutationObserver(() => {
            if (null !== this.#chosenMode && input.inputMode !== this.#chosenMode) {
                input.inputMode = this.#chosenMode;
            }
            this.#updateLabel();
        });
        this.#observer.observe(input, { attributes: true, attributeFilter: ['inputmode'] });
        this.#updateLabel();
    }

    labelTargetConnected() {
        this.#updateLabel();
    }

    inputTargetDisconnected() {
        this.#observer?.disconnect();
        this.#observer = null;
        this.#chosenMode = null;
    }

    /** Keeps the focus in the field while the button is pressed: without it, the tap blurs the field. */
    keep(event) {
        event.preventDefault();
    }

    toggle() {
        const input = this.inputTarget;
        this.#chosenMode = 'text' === input.inputMode ? 'decimal' : 'text';
        input.inputMode = this.#chosenMode;
        this.#updateLabel();

        const proxy = document.createElement('input');
        proxy.type = 'text';
        proxy.inputMode = input.inputMode;
        proxy.tabIndex = -1;
        proxy.setAttribute('aria-hidden', 'true');
        proxy.dataset.keyboardToggleProxy = '';
        // Over the field, invisible; 16 px so that iOS doesn't zoom in on it.
        proxy.style.cssText = 'position:absolute;inset:0;width:100%;height:100%;opacity:0;font-size:16px;border:0;padding:0;pointer-events:none';
        input.parentElement.append(proxy);
        proxy.focus({ preventScroll: true });

        this.#afterKeyboardSwitch(() => {
            if ('' !== proxy.value) {
                const end = input.value.length;
                input.setRangeText(proxy.value, end, end, 'end');
                // A value set by script fires no `change` when the field is left: the Live model
                // (`on(change)`) gets it now.
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }
            input.focus({ preventScroll: true });
            proxy.remove();
        });
    }

    #updateLabel() {
        if (!this.hasInputTarget || !this.hasLabelTarget) {
            return;
        }
        const label = 'text' === this.inputTarget.inputMode ? this.numbersValue : this.lettersValue;
        if (label && this.labelTarget.textContent !== label) {
            this.labelTarget.textContent = label;
        }
    }

    #afterKeyboardSwitch(callback) {
        const viewport = window.visualViewport;
        let done = false;
        const finish = () => {
            if (done) {
                return;
            }
            done = true;
            viewport?.removeEventListener('resize', finish);
            clearTimeout(timer);
            callback();
        };
        const timer = setTimeout(finish, KEYBOARD_SWITCH_MAX_WAIT);
        viewport?.addEventListener('resize', finish);
    }
}

import { Controller } from '@hotwired/stimulus';

/**
 * Switches a field between the numeric keyboard and the full one on a phone (`inputmode`), e.g. a load
 * typed as a number ("82,5") or as a label ("PDC"), then gives it the focus back.
 */
export default class extends Controller {
    static targets = ['input'];

    toggle() {
        const input = this.inputTarget;
        input.inputMode = 'text' === input.inputMode ? 'decimal' : 'text';
        input.blur();
        input.focus();
    }
}

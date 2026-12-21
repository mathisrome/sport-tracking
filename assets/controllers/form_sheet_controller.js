import { Controller } from '@hotwired/stimulus';

/**
 * A form sheet opened by its own address (templates/components/FormSheet.html.twig):
 *
 * - closing it (X, Escape, outside) with something typed asks first, so a stray tap loses nothing. Its
 *   "Cancel" link says what it does and isn't held;
 * - once closed, the address goes back to the page's, which is already there behind the sheet, and the
 *   focus to the button that opens the sheet.
 *
 * `data-controller="form-sheet" data-form-sheet-url-value="/admin/users" data-form-sheet-opener-value="[data-test=user-new]"
 * data-action="input->form-sheet#typed dialog:before-close->form-sheet#confirm"` around the sheet,
 * `data-action="close->form-sheet#closed"` on its <dialog>.
 */
export default class extends Controller {
    static values = { url: String, opener: String, message: String };

    #typed = false;

    typed() {
        this.#typed = true;
    }

    confirm(event) {
        if (this.#typed && !window.confirm(this.messageValue)) {
            event.preventDefault();
        }
    }

    closed(event) {
        // Also closed when Turbo leaves the page (the address is the next page's), or reopened right away.
        if (!event.target.isConnected || event.target.open) {
            return;
        }

        // Taken out of the page: a validation still on its way would put the sheet's address back
        // (live_controller.js), and the copy Turbo keeps of the page ("Back") would open it again.
        this.element.remove();
        window.history.replaceState(window.history.state, '', this.urlValue);
        document.querySelector(this.openerValue)?.focus();
    }
}

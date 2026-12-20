import { Controller } from '@hotwired/stimulus';

/**
 * Opens a Dialog, Sheet or Drawer of the kit from a button outside it, such as a menu item:
 * `command="show-modal" commandfor="<dialog id>"` with `data-controller="dialog-invoker"` and
 * `data-action="click->dialog-invoker#open"`.
 *
 * Browsers with Invoker Commands open it themselves (the dialog controller handles the command); for
 * the others (Safari before 26.2, for one), this asks the dialog's own controller, as a Trigger inside
 * it would.
 */
export default class extends Controller {
    open() {
        if ('commandForElement' in HTMLButtonElement.prototype) {
            return;
        }

        const dialog = document.getElementById(this.element.getAttribute('commandfor'));
        const owner = dialog?.closest('[data-controller~="dialog"]');
        if (owner) {
            this.application.getControllerForElementAndIdentifier(owner, 'dialog')?.open();
        }
    }
}

import { Controller } from '@hotwired/stimulus';

/**
 * Keeps the focus in the field being edited while the submit button of its Live Component's form is
 * pressed, and moves it to the button on the click. On <body> (base.html.twig), for every such form.
 *
 * Without it the press leaves the field, whose validation re-renders the form before the button is
 * released: an error that goes away moves the button from under the pointer, the browser sends no click,
 * and nothing is saved, without a word. Left on the click instead, the field's value (`change`) goes in
 * the same request as the save.
 */
export default class extends Controller {
    #pressed = null;

    connect() {
        this.onMouseDown = (event) => {
            const button = event.target.closest('[data-controller~="live"] form button[type="submit"]');
            this.#pressed = 0 === event.button && button?.form.contains(document.activeElement) ? button : null;
            if (this.#pressed) {
                event.preventDefault();
            }
        };
        // Enter in a field also clicks the button, without a press: the focus stays in the field.
        this.onClick = (event) => {
            if (this.#pressed?.contains(event.target)) {
                this.#pressed.focus({ preventScroll: true, focusVisible: false });
            }
            this.#pressed = null;
        };
        document.addEventListener('mousedown', this.onMouseDown);
        document.addEventListener('click', this.onClick, true);
    }

    disconnect() {
        document.removeEventListener('mousedown', this.onMouseDown);
        document.removeEventListener('click', this.onClick, true);
    }
}

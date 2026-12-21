import { Controller } from '@hotwired/stimulus';

/**
 * Asks before leaving the sets on screen with values typed but not validated (§8: nothing lost): a set
 * row form changed since its last "Validate" is dirty. Elements that leave the block carry
 * `data-workout-leave` (previous / next block, "Pause"); their click is held in the capture phase, before the
 * Live action or the link runs.
 */
export default class extends Controller {
    static values = { message: String };

    connect() {
        this.dirty = new Set();
        this.onInput = (event) => {
            const form = event.target.closest('form[name^="set_"]');
            if (form) {
                this.dirty.add(form.getAttribute('name'));
            }
        };
        this.onSubmit = (event) => {
            this.dirty.delete(event.target.getAttribute('name'));
        };
        this.onClick = (event) => {
            if (!event.target.closest('[data-workout-leave]')) {
                return;
            }
            // Rows of the block on screen only: a block left already took its rows with it.
            for (const name of this.dirty) {
                if (!this.element.querySelector(`form[name="${CSS.escape(name)}"]`)) {
                    this.dirty.delete(name);
                }
            }
            if (this.dirty.size > 0 && !window.confirm(this.messageValue)) {
                event.preventDefault();
                event.stopImmediatePropagation();
            } else {
                this.dirty.clear();
            }
        };
        this.element.addEventListener('input', this.onInput);
        this.element.addEventListener('submit', this.onSubmit, true);
        this.element.addEventListener('click', this.onClick, true);
    }

    disconnect() {
        this.element.removeEventListener('input', this.onInput);
        this.element.removeEventListener('submit', this.onSubmit, true);
        this.element.removeEventListener('click', this.onClick, true);
    }
}

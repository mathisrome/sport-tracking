import { Controller } from '@hotwired/stimulus';

/**
 * Says what a slider's position means ("4/5, good"), beside its label and to screen readers
 * (aria-valuetext), and tells the form about each change: the slider only fires its events on its root, while a Live
 * Component listens to the field that has the name.
 *
 * @value  texts   What each position says, from the slider's minimum on.
 * @target output  The element showing the current text.
 * @action update  On the slider's `change`.
 */
export default class extends Controller {
    static targets = ['output'];
    static values = { texts: Array };

    connect() {
        this._show();
    }

    update(event) {
        // The field's own event, dispatched below, bubbles through the slider too.
        if (event.target === this._field) {
            return;
        }
        this._show();
        this._field.dispatchEvent(new Event('change', { bubbles: true }));
    }

    _show() {
        const text = this.textsValue[Number(this._field.value)] ?? '';
        this.outputTarget.textContent = text;
        this.element.querySelector('[role="slider"]').setAttribute('aria-valuetext', text);
    }

    get _field() {
        return this.element.querySelector('[data-slider-target="input"]');
    }
}

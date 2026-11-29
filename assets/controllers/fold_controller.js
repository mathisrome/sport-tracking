import { Controller } from '@hotwired/stimulus';

/**
 * Folds the `Collapsible` it sits on (next to the kit's `collapsible` controller), e.g. on a browser
 * event sent by a Live Component: `data-action="program:first-day@window->fold#fold"`.
 */
export default class extends Controller {
    fold() {
        this.element.setAttribute('data-collapsible-open-value', 'false');
    }
}

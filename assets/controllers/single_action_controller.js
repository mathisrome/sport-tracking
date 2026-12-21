import { Controller } from '@hotwired/stimulus';

/**
 * Drops a second click on a Live action's button while the first one still waits for another request: both
 * would leave together, and "Add a day" would add two. Once the action has left, `data-loading` disables the
 * button (docs/live-components.md, "Forms"). On <body> (base.html.twig), for the buttons with `data-loading`
 * only: where each click counts ("Move down", a sort, a toggle), the button has none.
 */
export default class extends Controller {
    #clicked = null;

    connect() {
        this.onClick = (event) => {
            const button = event.target.closest('button[data-live-action-param][data-loading]');
            if (!button) {
                return;
            }
            const component = button.closest('[data-controller~="live"]')?.__component;
            const waiting = component?.pendingActions.some(({ name }) => name === button.dataset.liveActionParam);
            if (waiting && button === this.#clicked) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
            this.#clicked = button;
        };
        document.addEventListener('click', this.onClick, true);
    }

    disconnect() {
        document.removeEventListener('click', this.onClick, true);
    }
}

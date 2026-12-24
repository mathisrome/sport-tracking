import { Controller } from '@hotwired/stimulus';
import { getComponent } from '@symfony/ux-live-component';

const LIVE = '[data-controller~="live"]';

/**
 * Gives the focus back after a Live Component re-render that removed the focused element (a row's
 * "Delete"): the component renders `data-focus-after-render` on the element to focus, and this
 * controller, on an element inside it, focuses that element once the render is done. Without it, the
 * focus falls back to <body> and a keyboard user starts again from the top of the page.
 *
 * The focus is left alone when the user moved it since the request left (a field, another component, another
 * button or menu of this one), and the page does not scroll: on a phone, they may already be at the next set.
 *
 * @value scroll Brings the element into view when the focus shows (the keyboard is used), for a list longer
 *               than the screen.
 */
export default class extends Controller {
    static values = { scroll: Boolean };

    async connect() {
        const root = this.element.closest(LIVE);
        this.component = await getComponent(root);
        this.onRequest = () => {
            this.pressed = document.activeElement;
        };
        this.onRender = () => {
            const active = document.activeElement;
            if (active && active !== document.body && (active !== this.pressed || active.closest(LIVE) !== root || active.matches('input, select, textarea'))) {
                return;
            }
            // Not the target of a component inside this one (a set row in its card), left from its own last render.
            const targets = [...this.element.querySelectorAll('[data-focus-after-render]')];
            const target = targets.find((target) => target.closest(LIVE) === root);
            target?.focus({ preventScroll: true });
            if (this.scrollValue && target?.matches(':focus-visible')) {
                target.scrollIntoView({ block: 'nearest' });
            }
        };
        this.component.on('loading.state:started', this.onRequest);
        this.component.on('render:finished', this.onRender);
    }

    disconnect() {
        this.component?.off('loading.state:started', this.onRequest);
        this.component?.off('render:finished', this.onRender);
    }
}

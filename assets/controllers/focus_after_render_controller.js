import { Controller } from '@hotwired/stimulus';
import { getComponent } from '@symfony/ux-live-component';

/**
 * Gives the focus back after a Live Component re-render that removed the focused element (a row's
 * "Delete"): the component renders `data-focus-after-render` on the element to focus, and this
 * controller, on an element inside it, focuses that element once the render is done. Without it, the
 * focus falls back to <body> and a keyboard user starts again from the top of the page.
 */
export default class extends Controller {
    async connect() {
        this.component = await getComponent(this.element.closest('[data-controller~="live"]'));
        this.onRender = () => this.element.querySelector('[data-focus-after-render]')?.focus();
        this.component.on('render:finished', this.onRender);
    }

    disconnect() {
        this.component?.off('render:finished', this.onRender);
    }
}

import { Controller } from '@hotwired/stimulus';
import { getComponent } from '@symfony/ux-live-component';

/**
 * Drag and drop reordering of a list's items, grabbed by a handle, then handed to the Live Component
 * around them: its `action` receives `{order: [ids]}` (the items' `data-sortable-id-param`, in their
 * new order). The rows move in the page while dragging; the server's re-render has the final word.
 *
 * Only the handle is draggable: a draggable row would keep its inputs from selecting text.
 *
 * @value  action The LiveAction called with the new order.
 * @target item   A sortable item, carrying `data-sortable-id-param`.
 * @action start  On the handle's `dragstart`.
 * @action over   On an item's `dragover`: moves the dragged item before or after it.
 * @action end    On the handle's `dragend`: sends the order if it changed.
 */
export default class extends Controller {
    static targets = ['item'];
    static values = { action: String };

    #dragged = null;
    #initialOrder = '';

    start(event) {
        const item = event.currentTarget.closest('[data-sortable-target="item"]');
        if (null === item) {
            return;
        }

        this.#dragged = item;
        this.#initialOrder = this.#order().join(',');
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', item.dataset.sortableIdParam);
        event.dataTransfer.setDragImage(item, 0, 0);
        item.dataset.dragging = 'true';
    }

    over(event) {
        if (null === this.#dragged) {
            return;
        }

        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';

        const target = event.currentTarget;
        if (target === this.#dragged) {
            return;
        }

        const { top, height } = target.getBoundingClientRect();
        const after = event.clientY > top + height / 2;
        target.parentNode.insertBefore(this.#dragged, after ? target.nextSibling : target);
    }

    async end() {
        if (null === this.#dragged) {
            return;
        }

        delete this.#dragged.dataset.dragging;
        this.#dragged = null;

        const order = this.#order();
        if (order.join(',') === this.#initialOrder) {
            return;
        }

        const component = await getComponent(this.element.closest('[data-controller~="live"]'));
        component.action(this.actionValue, { order });
    }

    #order() {
        return this.itemTargets.map((item) => item.dataset.sortableIdParam);
    }
}

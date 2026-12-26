import { Controller } from '@hotwired/stimulus';
import { forgetRefused, keptSets, send } from '../offline_sets.js';

/**
 * On every page of an athlete (App\Twig\Components\OfflineSets): sends the sets kept without a network as soon as
 * there is one, and lists those the server refused until the athlete has read them (§8: nothing lost in silence).
 */
export default class extends Controller {
    static targets = ['refused', 'list'];

    initialize() {
        this.send = () => send();
        this.showRefused = this.showRefused.bind(this);
    }

    connect() {
        window.addEventListener('online', this.send);
        document.addEventListener('offline-sets:sent', this.showRefused);
        this.showRefused();
        this.send();
    }

    disconnect() {
        window.removeEventListener('online', this.send);
        document.removeEventListener('offline-sets:sent', this.showRefused);
    }

    showRefused() {
        const refused = keptSets().filter((entry) => entry.refused);
        this.listTarget.replaceChildren(...refused.map(({ label, summary }) => {
            const item = document.createElement('li');
            item.textContent = `${label}, ${summary}`;

            return item;
        }));
        this.refusedTarget.hidden = 0 === refused.length;
    }

    dismiss() {
        forgetRefused();
        this.showRefused();
    }
}

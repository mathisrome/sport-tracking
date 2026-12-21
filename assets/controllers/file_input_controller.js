import { Controller } from '@hotwired/stimulus';
import { getComponent } from '@symfony/ux-live-component';

/**
 * File field (templates/components/FileInput.html.twig): writes the name of the chosen file beside its
 * button, with a button to give it up.
 *
 * In a Live Component, also keeps the file: once a "files|save" has sent it, live_controller empties the
 * input at each response, before the action that was waiting leaves. A photo would be lost, without a
 * word, when the save is refused for another field, or when it is sent (Enter) while a field's validation
 * is under way. The file is therefore added to each request that carries an action, and to those only: a
 * field's validation doesn't upload it. When the file itself is refused, or the server fails on it (too
 * big for PHP), it is dropped: the next save goes without it. The name is written again after each
 * render, which knows nothing of it.
 */
export default class extends Controller {
    static targets = ['input', 'selection', 'name'];

    connect() {
        if (this.chosen) {
            return; // Moved by a re-render: still listening, see disconnect().
        }
        // A file or a name kept by the browser (reload) or by Turbo (back) without the other.
        this.#drop();
    }

    disconnect() {
        // Only moved by a re-render: a request leaving before connect() must still find the listeners.
        if (this.element.isConnected) {
            return;
        }
        this.component?.off('request:started', this.onRequest);
        this.component?.off('response:error', this.onError);
        this.component?.off('render:finished', this.onRendered);
        this.component = null;
        this.chosen = null;
    }

    async choose() {
        this.chosen = [...this.inputTarget.files];
        this.#showName();

        const root = this.element.closest('[data-controller~="live"]');
        if (!root || this.component) {
            return;
        }
        // Not in connect(): getComponent() gives up after 50 ms, before a slow page has started them all.
        const component = await getComponent(root);
        if (!this.element.isConnected || this.component) {
            return;
        }
        this.component = component;
        this.onRequest = ({ actions, files }) => {
            const key = this.inputTarget.name;
            delete files[key];
            this.sent = actions.length > 0 && this.chosen.length > 0 ? this.chosen : null;
            if (this.sent) {
                files[key] = this.sent;
            }
        };
        this.onError = () => this.#dropSent();
        this.onRendered = () => {
            if (this.inputTarget.getAttribute('aria-invalid') === 'true') {
                this.#dropSent();
            }
            this.#showName();
        };
        component.on('request:started', this.onRequest);
        component.on('response:error', this.onError);
        component.on('render:finished', this.onRendered);
    }

    clear() {
        this.#drop();
        this.inputTarget.focus();
    }

    /** Not a file chosen since, while the refused one was uploading. */
    #dropSent() {
        if (this.sent && this.sent === this.chosen) {
            this.#drop();
        }
    }

    #drop() {
        this.inputTarget.value = '';
        this.chosen = [];
        this.#showName();
    }

    #showName() {
        this.nameTarget.textContent = this.chosen.map((file) => file.name).join(', ');
        this.selectionTarget.hidden = this.chosen.length === 0;
    }
}

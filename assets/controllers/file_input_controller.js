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
 *
 * A file over the `maxSize` value (bytes) is refused at once, under the button: over PHP's post_max_size,
 * the whole request would come back as a raw error page. The server still checks what it receives. The
 * file's name stays, and the form doesn't leave until it is given up or replaced: it would be saved
 * without the photo, without a word.
 */
export default class extends Controller {
    static targets = ['input', 'selection', 'name', 'error'];
    static values = { maxSize: Number, maxSizeMessage: String };

    connect() {
        if (this.chosen) {
            return; // Moved by a re-render: still listening, see disconnect().
        }
        // A file or a name kept by the browser (reload) without the other.
        this.#drop();
    }

    /** Before Turbo copies the page (back): in the copy, Live would keep a later reset over its own renders. */
    forget() {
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
        const files = [...this.inputTarget.files];
        const tooBig = this.maxSizeValue > 0 && files.some((file) => file.size > this.maxSizeValue);
        if (tooBig) {
            this.inputTarget.value = '';
        }
        this.names = files.map((file) => file.name).join(', ');
        this.chosen = tooBig ? [] : files;
        this.error = tooBig ? this.maxSizeMessageValue : '';
        this.#show();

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
            this.#show();
        };
        component.on('request:started', this.onRequest);
        component.on('response:error', this.onError);
        component.on('render:finished', this.onRendered);
    }

    /** On the window, in the capture phase: before the Live action and focus_invalid_controller.js. */
    hold(event) {
        if (!this.error || !event.target.contains(this.element)) {
            return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        this.inputTarget.focus({ preventScroll: true });
        this.element.scrollIntoView({ block: 'center' });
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
        this.names = '';
        this.error = '';
        this.#show();
    }

    #show() {
        this.errorTarget.textContent = this.error;
        this.errorTarget.hidden = this.error === '';
        // Only over the server's "false", and back to it: a refusal by the server stays the server's.
        if (this.error !== '' && this.inputTarget.getAttribute('aria-invalid') !== 'true') {
            this.#flag(true);
        } else if (this.error === '' && this.flagged) {
            this.#flag(false);
        }
        this.nameTarget.textContent = this.names;
        this.selectionTarget.hidden = this.names === '';
    }

    #flag(invalid) {
        this.flagged = invalid;
        this.inputTarget.setAttribute('aria-invalid', String(invalid));
        // The row's label turns red with it, as for the server's errors (form theme).
        this.element.closest('[data-slot="field"]')?.setAttribute('data-invalid', String(invalid));
    }
}

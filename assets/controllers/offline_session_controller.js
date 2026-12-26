import { Controller } from '@hotwired/stimulus';
import { visit } from '@hotwired/turbo';
import { copyPage, hasCopy, keepNotes, rowValues, writeDrafts } from '../offline_sets.js';

const COPY_DELAY = 1000;

/**
 * On a session being played: keeps a copy of its offline page up to date, and goes there once a request finds no
 * network (`live:lost`, or Turbo's), with what was typed and not stored yet.
 */
export default class extends Controller {
    static values = { url: String, noteUrl: String };

    initialize() {
        this.copyLater = ({ detail }) => {
            // An action changes what the copy shows, a field left doesn't.
            if (detail.actions.length > 0) {
                clearTimeout(this.timer);
                this.timer = setTimeout(() => copyPage(this.urlValue), COPY_DELAY);
            }
        };
        this.onLost = ({ detail }) => this.leave(detail.actions ?? []);
        this.onSubmit = ({ target }) => this.submitted.add(target.getAttribute('name'));
        this.onInput = ({ target }) => this.submitted.delete(target.form?.getAttribute('name'));
        this.onUnload = () => {
            this.unloading = true;
        };
        this.refresh = ({ detail }) => {
            if (detail.stored > 0) {
                visit(window.location.href, { action: 'replace' });
            }
        };
    }

    connect() {
        this.submitted = new Set();
        this.unloading = false;
        document.addEventListener('live:answered', this.copyLater);
        document.addEventListener('live:lost', this.onLost);
        document.addEventListener('turbo:fetch-request-error', this.onLost);
        document.addEventListener('offline-sets:sent', this.refresh);
        window.addEventListener('beforeunload', this.onUnload);
        this.element.addEventListener('submit', this.onSubmit, true);
        this.element.addEventListener('input', this.onInput);
        navigator.serviceWorker?.register('/sw.js').catch(() => {});
        copyPage(this.urlValue);
    }

    disconnect() {
        clearTimeout(this.timer);
        document.removeEventListener('live:answered', this.copyLater);
        document.removeEventListener('live:lost', this.onLost);
        document.removeEventListener('turbo:fetch-request-error', this.onLost);
        document.removeEventListener('offline-sets:sent', this.refresh);
        window.removeEventListener('beforeunload', this.onUnload);
        this.element.removeEventListener('submit', this.onSubmit, true);
        this.element.removeEventListener('input', this.onInput);
    }

    /** Without a copy, the page stays: what was typed is still on it. */
    async leave(actions) {
        // A page being left drops its requests too.
        if (this.unloading || !(await hasCopy(this.urlValue)) || this.unloading) {
            return;
        }
        this.unloading = true;
        const forms = [...this.element.querySelectorAll('form[name^="set_"]')];
        writeDrafts({
            rows: forms
                .map((form) => ({ name: form.getAttribute('name'), values: rowValues(form), submitted: this.submitted.has(form.getAttribute('name')) }))
                .filter(({ values }) => Object.values(values).some((value) => '' !== value.trim())),
            focus: document.activeElement?.name,
            move: actions.includes('next') ? 1 : actions.includes('previous') ? -1 : 0,
        });
        keepNotes([...this.element.querySelectorAll('textarea[data-session-exercise]')]
            .filter((field) => field.value !== field.defaultValue)
            .map((field) => ({ url: this.noteUrlValue, exercise: Number(field.dataset.sessionExercise), note: field.value })));
        window.location.assign(this.urlValue);
    }
}

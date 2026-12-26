import { Controller } from '@hotwired/stimulus';
import { copyPage, keepSet, keptSets, readDrafts, rowFields, rowValues, send, writeDrafts } from '../offline_sets.js';

const RETRY_DELAY = 20_000;

/**
 * The session without a network (workout_session/offline.html.twig): its blocks are moved through and its sets
 * validated in the browser, kept there and sent once the server answers. Then "Resume" leads back to the session;
 * by itself when the page was opened with a network and nothing is being typed.
 */
export default class extends Controller {
    static targets = ['block', 'previous', 'next', 'offline', 'online', 'waiting', 'count', 'storage'];
    static values = { url: String, sessionUrl: String, setUrl: String, block: Number, unit: String };

    connect() {
        this.onOnline = () => this.sync();
        this.onVisible = () => 'visible' === document.visibilityState && !this.reachable && this.sync();
        window.addEventListener('online', this.onOnline);
        document.addEventListener('visibilitychange', this.onVisible);
        this.reachable = false;
        this.restore();
        this.start();
    }

    disconnect() {
        clearTimeout(this.timer);
        window.removeEventListener('online', this.onOnline);
        document.removeEventListener('visibilitychange', this.onVisible);
    }

    async start() {
        await this.sync();
        if (this.reachable && 0 === this.waiting().length && 0 === readDrafts().rows.length) {
            this.resume();
        }
    }

    // What this browser kept, over the page as the server last gave it.

    restore() {
        for (const { name, set } of this.kept()) {
            const form = this.form(name);
            if (form) {
                this.fill(form, set.values);
                this.lock(form, true);
            }
        }
        const { rows, focus, move = 0 } = readDrafts();
        this.show(this.blockValue + move);
        for (const { name, values, submitted } of rows) {
            const form = this.form(name);
            if (form) {
                this.fill(form, values);
                this.lock(form, false);
                if (submitted) {
                    this.validate(form);
                }
            }
        }
        this.keepDrafts();
        const field = focus && this.element.querySelector(`[name="${CSS.escape(focus)}"]`);
        if (field && !field.readOnly) {
            field.focus();
        }
        this.showWaiting();
    }

    fill(form, values) {
        for (const field of rowFields(form)) {
            field.value = values[field.name.match(/\[(\w+)\]$/)[1]] ?? '';
        }
        this.reveal(form);
    }

    keepDrafts() {
        writeDrafts({
            rows: this.forms()
                .filter((form) => 'offlineLocked' in form.dataset === false && 'offlineTyped' in form.dataset)
                .map((form) => ({ name: form.getAttribute('name'), values: rowValues(form), submitted: false })),
        });
    }

    // The blocks.

    previous() {
        this.show(this.blockValue - 1);
        window.scrollTo(0, 0);
    }

    next() {
        this.show(this.blockValue + 1);
        window.scrollTo(0, 0);
    }

    show(number) {
        this.blockValue = Math.max(1, Math.min(number, this.blockTargets.length));
        this.blockTargets.forEach((block, index) => {
            block.hidden = index + 1 !== this.blockValue;
        });
        this.previousTarget.hidden = 1 === this.blockValue;
        this.nextTarget.hidden = this.blockValue >= this.blockTargets.length;
    }

    /** "Add a set": the page has a few rows more than prescribed, hidden. */
    add({ currentTarget }) {
        const spare = this.spares(currentTarget.dataset.offlineAdd);
        spare[0].hidden = false;
        currentTarget.hidden = 1 === spare.length;
    }

    reveal(form) {
        const row = form.closest('[data-offline-spare]');
        const adder = row && this.element.querySelector(`[data-offline-add="${row.dataset.offlineSpare}"]`);
        while (row?.hidden) {
            this.add({ currentTarget: adder });
        }
    }

    spares(name) {
        return [...this.element.querySelectorAll(`[data-offline-spare="${name}"][hidden]`)];
    }

    // The sets.

    typed({ target }) {
        const form = target.closest('form');
        form.toggleAttribute('data-offline-typed', true);
        this.showErrors(form, false);
        this.keepDrafts();
    }

    submit(event) {
        event.preventDefault();
        if (this.validate(event.target)) {
            this.sync();
        }
    }

    edit({ currentTarget }) {
        const { form } = currentTarget;
        this.lock(form, false);
        form.querySelector('[data-offline-validate]').focus();
    }

    validate(form) {
        const fields = rowFields(form);
        const invalid = fields.find((field) => !field.validity.valid || (field.required && '' === field.value.trim()));
        this.showErrors(form, true);
        if (invalid) {
            invalid.focus();

            return false;
        }
        const { exercise, type, number, label } = form.dataset;
        try {
            keepSet({
                url: this.setUrlValue,
                name: form.getAttribute('name'),
                label,
                summary: fields.filter(({ value }) => '' !== value.trim()).map((field) => `${field.labels[0].textContent.trim()} ${field.value}`).join(', '),
                set: { exercise: Number(exercise), type, number: Number(number), unit: this.unitValue, values: rowValues(form) },
            });
        } catch {
            this.storageTarget.hidden = false;

            return false;
        }
        this.storageTarget.hidden = true;
        this.lock(form, true);
        form.closest('[data-offline-row]').querySelector('[aria-live]').textContent = form.dataset.saved;
        this.keepDrafts();
        this.showWaiting();

        return true;
    }

    showErrors(form, checked) {
        for (const field of rowFields(form)) {
            const empty = '' === field.value.trim() && !field.validity.badInput;
            const invalid = checked && (empty ? field.required : !field.validity.valid);
            field.setAttribute('aria-invalid', String(invalid));
            for (const message of form.querySelectorAll(`[data-offline-error^="${field.name.match(/\[(\w+)\]$/)[1]}-"]`)) {
                message.hidden = !invalid || message.dataset.offlineError.endsWith('-required') !== empty;
            }
        }
    }

    lock(form, locked) {
        form.toggleAttribute('data-offline-locked', locked);
        form.toggleAttribute('data-offline-typed', !locked && Object.values(rowValues(form)).some((value) => '' !== value.trim()));
        rowFields(form).forEach((field) => {
            field.readOnly = locked;
        });
        form.querySelector('[data-offline-validate]').hidden = locked;
        form.querySelector('[data-offline-edit]').hidden = !locked;
    }

    // The network.

    async sync() {
        clearTimeout(this.timer);
        await send();
        // Read after the sets are sent, the copy has them: they are no longer kept here.
        this.reachable = await copyPage(this.urlValue);
        this.showWaiting();
        this.onlineTarget.hidden = !this.reachable;
        this.offlineTarget.hidden = this.reachable;
        if (!this.reachable && this.element.isConnected) {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.sync(), RETRY_DELAY);
        }
    }

    leave(event) {
        const typed = readDrafts().rows.length > 0;
        if (typed && !window.confirm(event.params.message)) {
            return;
        }
        this.resume();
    }

    resume() {
        writeDrafts({ rows: [] });
        window.location.replace(this.sessionUrlValue);
    }

    showWaiting() {
        const { length } = this.waiting();
        this.waitingTarget.hidden = 0 === length;
        this.countTarget.textContent = String(length);
    }

    waiting() {
        return this.kept().filter(({ refused }) => !refused);
    }

    kept() {
        return keptSets().filter(({ url }) => url === this.setUrlValue);
    }

    form(name) {
        return this.element.querySelector(`form[name="${CSS.escape(name)}"]`);
    }

    forms() {
        return [...this.element.querySelectorAll('form[name^="set_"]')];
    }
}

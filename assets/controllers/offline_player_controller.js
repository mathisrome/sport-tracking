import { Controller } from '@hotwired/stimulus';
import { copyPage, dropFields, fieldName, isEmpty, isRowEmpty, keepSet, keptSets, readDrafts, rowFields, rowValues, send, valuesOf, writeDrafts } from '../offline_sets.js';

const RETRY_DELAY = 20_000;

/**
 * The session without a network (workout_session/offline.html.twig): its blocks are moved through and its sets
 * validated in the browser, kept there and sent once the server answers. Then "Resume" leads back to the session;
 * by itself when the page was opened with a network and nothing is being typed.
 */
export default class extends Controller {
    static targets = ['block', 'nav', 'previous', 'next', 'offline', 'online', 'waiting', 'count', 'storage'];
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
        this.fillFields(rowFields(form), values);
        this.fillDrops(form, values.drops ?? []);
        this.reveal(form);
    }

    fillFields(fields, values = {}) {
        fields.forEach((field) => {
            field.value = values[fieldName(field)] ?? '';
        });
    }

    /** All the rows a set can have for its drops are on the page: the first ones take the values, the others hide. */
    fillDrops(form, drops, shown = drops.length) {
        dropFields(form).forEach((fields, index) => {
            this.fillFields(fields, drops[index]);
            fields[0].closest('[data-offline-drop]').hidden = index >= shown;
        });
        const adder = form.querySelector('[data-offline-add-drop]');
        if (adder) {
            adder.hidden = shown >= dropFields(form).length;
        }
    }

    shownDrops(form) {
        return dropFields(form).filter(([field]) => !field.closest('[data-offline-drop]').hidden);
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
        const { activeElement } = document;
        this.previousTarget.hidden = 1 === this.blockValue;
        this.nextTarget.hidden = this.blockValue >= this.blockTargets.length;
        // The button pressed is gone: the other one takes the focus.
        if (this.nextTarget === activeElement && this.nextTarget.hidden) {
            this.previousTarget.focus();
        } else if (this.previousTarget === activeElement && this.previousTarget.hidden) {
            this.nextTarget.focus();
        }
    }

    /** "Add a set": the page has a few rows more than prescribed, hidden. */
    add({ currentTarget }) {
        const [row, ...others] = this.spares(currentTarget.dataset.offlineAdd);
        const isPressed = currentTarget === document.activeElement;
        row.hidden = false;
        currentTarget.hidden = 0 === others.length;
        if (isPressed && currentTarget.hidden) {
            row.querySelector('form').focus();
        }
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
        this.showErrors(form);
        this.keepDrafts();
    }

    submit(event) {
        event.preventDefault();
        if (this.validate(event.target)) {
            this.sync();
        }
    }

    addDrop({ currentTarget }) {
        const { form } = currentTarget;
        const drops = this.shownDrops(form).map(valuesOf);
        this.fillDrops(form, drops, drops.length + 1);
        if (currentTarget.hidden) {
            form.focus();
        }
    }

    removeDrop({ currentTarget }) {
        const { form } = currentTarget;
        const removed = currentTarget.closest('[data-offline-drop]');
        const drops = this.shownDrops(form).filter(([field]) => !removed.contains(field)).map(valuesOf);
        this.fillDrops(form, drops);
        this.typed({ target: form });
        form.querySelector('[data-offline-add-drop]').focus();
    }

    edit({ currentTarget }) {
        const { form } = currentTarget;
        this.lock(form, false);
        form.querySelector('[data-offline-validate]').focus();
    }

    validate(form) {
        const errors = this.errors(form);
        this.showErrors(form, errors);
        if (errors.size > 0) {
            errors.keys().next().value.focus();

            return false;
        }
        const { exercise, type, number, label } = form.dataset;
        try {
            keepSet({
                url: this.setUrlValue,
                name: form.getAttribute('name'),
                label,
                summary: this.summary(form),
                set: { exercise: Number(exercise), type, number: Number(number), unit: this.unitValue, values: rowValues(form) },
            });
        } catch {
            this.storageTarget.hidden = false;

            return false;
        }
        this.storageTarget.hidden = true;
        const isFocused = form.contains(document.activeElement);
        this.lock(form, true);
        if (isFocused) {
            form.querySelector('[data-offline-edit]').focus();
        }
        form.closest('[data-offline-row]').querySelector('[aria-live]').textContent = form.dataset.saved;
        this.keepDrafts();
        this.showWaiting();

        return true;
    }

    /** What SetLogData refuses. @returns {Map<HTMLInputElement, string>} by field, the message to show */
    errors(form) {
        const errors = new Map();
        const check = (field, prefix, required) => {
            const empty = isEmpty([field]);
            if (empty ? required : !field.validity.valid) {
                errors.set(field, `${prefix}${fieldName(field)}-${empty ? 'required' : 'invalid'}`);
            }
        };
        const fields = rowFields(form);
        fields.forEach((field) => check(field, '', field.required));
        const time = fields.filter((field) => ['minutes', 'seconds'].includes(fieldName(field)));
        if (!isEmpty(time) && time.every((field) => !errors.has(field) && 0 === Number(field.value))) {
            errors.set(time.at(-1), 'seconds-zero');
        }
        const isRpeRequired = fields.some((field) => 'rpe' === fieldName(field) && field.required);
        dropFields(form).filter((drop) => !isEmpty(drop)).flat().forEach((field) => check(field, 'drop-', 'rpe' !== fieldName(field) || isRpeRequired));

        return errors;
    }

    showErrors(form, errors = new Map()) {
        [...rowFields(form), ...dropFields(form).flat()].forEach((field) => field.setAttribute('aria-invalid', String(errors.has(field))));
        const shown = [...errors.values()];
        form.querySelectorAll('[data-offline-error]').forEach((message) => {
            message.hidden = !shown.includes(message.dataset.offlineError);
        });
    }

    /** "Reps 8, Load 80, D1 Reps 5, Load 30" */
    summary(form) {
        const list = (fields) => fields.filter((field) => !isEmpty([field])).map((field) => `${field.labels[0].textContent.trim()} ${field.value}`).join(', ');
        const drops = dropFields(form).filter((drop) => !isEmpty(drop));

        return [list(rowFields(form)), ...drops.map((drop) => `${drop[0].closest('[data-offline-drop]').dataset.offlineDrop} ${list(drop)}`)].join(', ');
    }

    lock(form, locked) {
        form.toggleAttribute('data-offline-locked', locked);
        form.toggleAttribute('data-offline-typed', !locked && !isRowEmpty(form));
        if (locked) {
            // No drop left empty.
            this.fillDrops(form, rowValues(form).drops);
        }
        [...rowFields(form), ...dropFields(form).flat()].forEach((field) => {
            field.readOnly = locked;
        });
        form.querySelector('[data-offline-validate]').hidden = locked;
        form.querySelector('[data-offline-edit]').hidden = !locked;
        this.lockTime(form, locked);
    }

    /** The time taken from the stopwatch, or typed; its row goes when a locked set has none. */
    lockTime(form, locked) {
        const row = form.querySelector('[data-stopwatch-timing]');
        if (row) {
            const watch = form.closest('[data-controller~="stopwatch"]');
            watch?.setAttribute('data-stopwatch-logged-value', String(locked));
            watch && this.application.getControllerForElementAndIdentifier(watch, 'stopwatch')?.update();
            row.hidden = locked && isEmpty([...row.querySelectorAll('input')]);
        }
    }

    // The network.

    async sync() {
        clearTimeout(this.timer);
        await send();
        // Read after the sets are sent, the copy has them: they are no longer kept here.
        this.reachable = await copyPage(this.urlValue);
        this.showWaiting();
        this.onlineTargets.forEach((element) => {
            element.hidden = !this.reachable;
        });
        this.navTarget.hidden = !this.reachable && this.blockTargets.length < 2;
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

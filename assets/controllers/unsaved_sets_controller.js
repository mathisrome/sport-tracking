import { Controller } from '@hotwired/stimulus';

// "Delete", in the row of a stored set being corrected only.
const REMOVE = '[data-live-action-param="remove"]';
const REMOVE_DROP = '[data-live-action-param="removeDrop"]';
// "Stop", shown while the stopwatch of a timed set runs (stopwatch_controller.js).
const RUNNING = '[data-stopwatch-target~="stop"]:not([hidden])';

/**
 * Asks before leaving the sets on screen with values typed but not validated (§8: nothing lost): a set
 * row form changed is dirty until its set is stored, which takes its fields away: a "Validate" refused (an
 * invalid value) leaves it dirty. A row without a stored set and left empty has nothing to lose: its set was
 * deleted, or what was typed erased.
 * While the answer to "Validate" or "Delete" is awaited, nothing is asked. Elements that leave the block carry
 * `data-workout-leave` (previous / next block, "Pause"); their click is held in the capture phase, before the
 * Live action or the link runs. All the rows are lost, or only those whose name starts with
 * `data-workout-leave-rows` ("Skip" in a grouped block takes the exercise's work sets out of the rounds:
 * `set_12_work_`). A link of the app outside the element (tab bar, sidebar, shown while a session is
 * corrected) is asked about as Turbo is about to follow it.
 * A stopwatch that runs goes on when its page is left, but not after the end of the session: "End session"
 * (`data-workout-leave="end"`) asks about its set too.
 */
export default class extends Controller {
    static values = { message: String };

    connect() {
        this.dirty = new Set();
        this.submitted = new Set();
        this.onInput = (event) => {
            const form = event.target.closest('form[name^="set_"]');
            if (form) {
                this.dirty.add(form.getAttribute('name'));
                this.submitted.delete(form.getAttribute('name'));
            }
        };
        this.onSubmit = (event) => {
            this.submitted.add(event.target.getAttribute('name'));
        };
        this.onClick = (event) => {
            // On every click, so that "Edit" opens a stored set clean.
            this.forgetRowsWithNothingToLose();
            const removed = event.target.closest(REMOVE)?.closest('form[name^="set_"]');
            if (removed) {
                this.submitted.add(removed.getAttribute('name'));
            }
            // A drop taken away counts as a value changed: its set still has it until "Validate".
            const changed = event.target.closest(REMOVE_DROP)?.closest('form[name^="set_"]');
            if (changed) {
                this.dirty.add(changed.getAttribute('name'));
                this.submitted.delete(changed.getAttribute('name'));
            }
            const leave = event.target.closest('[data-workout-leave]');
            if (!leave) {
                return;
            }
            if ('end' === leave.dataset.workoutLeave) {
                this.element.querySelectorAll(RUNNING).forEach((button) => this.dirty.add(button.closest('form').getAttribute('name')));
            }
            if (!this.confirmLosing(leave.dataset.workoutLeaveRows ?? '')) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
        };
        this.onVisit = (event) => {
            this.forgetRowsWithNothingToLose();
            if (!this.confirmLosing()) {
                event.preventDefault();
            }
        };
        this.element.addEventListener('input', this.onInput);
        this.element.addEventListener('submit', this.onSubmit, true);
        this.element.addEventListener('click', this.onClick, true);
        document.addEventListener('turbo:before-visit', this.onVisit);
    }

    /**
     * Keeps only the rows with a value on screen: a set stored since, or a block left, took the fields away; a
     * prescribed set deleted keeps its row, emptied. A stored set being corrected, its fields cleared, still counts.
     */
    forgetRowsWithNothingToLose() {
        for (const name of this.dirty) {
            const form = this.form(name);
            if (!form || (!form.querySelector(REMOVE) && this.isEmpty(form))) {
                this.dirty.delete(name);
            }
        }
    }

    /**
     * Asks once about the values typed in the rows whose name starts with `prefix`; true when they may go.
     */
    confirmLosing(prefix = '') {
        const lost = [...this.dirty].filter((name) => name.startsWith(prefix) && !this.isBeingSaved(name));
        if (lost.length > 0 && !window.confirm(this.messageValue)) {
            return false;
        }
        lost.forEach((name) => this.dirty.delete(name));

        return true;
    }

    /**
     * A number field holding something that isn't one ("1e") has an empty value: it isn't empty for the athlete.
     */
    isEmpty(form) {
        return [...form.querySelectorAll('input:not([type="hidden"])')].every((field) => '' === field.value.trim() && !field.validity.badInput);
    }

    form(name) {
        return this.element.querySelector(`form[name="${CSS.escape(name)}"]`);
    }

    /**
     * "Validate" or "Delete" was pressed and its request has not answered yet: Live marks the row as busy.
     */
    isBeingSaved(name) {
        return this.submitted.has(name) && null !== this.form(name).closest('[data-controller~="live"][aria-busy="true"]');
    }

    disconnect() {
        this.element.removeEventListener('input', this.onInput);
        this.element.removeEventListener('submit', this.onSubmit, true);
        this.element.removeEventListener('click', this.onClick, true);
        document.removeEventListener('turbo:before-visit', this.onVisit);
    }
}

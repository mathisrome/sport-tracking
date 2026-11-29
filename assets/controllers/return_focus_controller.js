import { Controller } from '@hotwired/stimulus';

/**
 * Moves the focus to another element of the page when an action runs, e.g. when a <dialog> closes:
 * `data-action="close->return-focus#focus"` with `data-return-focus-selector-value="[data-add-exercise]"`.
 *
 * Done at once, in the browser: an input focused before a Live Component re-render keeps what the user
 * types meanwhile (a later focus, after the server round-trip, lost those keys).
 */
export default class extends Controller {
    static values = { selector: String };

    focus() {
        document.querySelector(this.selectorValue)?.focus();
    }
}

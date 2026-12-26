import { Controller } from '@hotwired/stimulus';
import { forget, forgetCopy } from '../offline_sets.js';

/**
 * On a session's summary, the copy kept for the gym is no longer needed; on the login page (`typed`), nor is what
 * was being typed.
 */
export default class extends Controller {
    static values = { typed: Boolean };

    connect() {
        (this.typedValue ? forget() : forgetCopy()).catch(() => {});
    }
}

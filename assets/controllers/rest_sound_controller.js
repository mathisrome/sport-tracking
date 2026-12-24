import { Controller } from '@hotwired/stimulus';
import { isMuted, setMuted } from '../rest_sound.js';

/**
 * The profile's switch for the sound and vibration at the end of a rest, on this device.
 */
export default class extends Controller {
    static targets = ['switch'];

    connect() {
        this.switchTarget.checked = !isMuted();
        this.element.hidden = false;
    }

    toggle() {
        setMuted(!this.switchTarget.checked);
        // What the browser kept: it may refuse to.
        this.switchTarget.checked = !isMuted();
    }
}

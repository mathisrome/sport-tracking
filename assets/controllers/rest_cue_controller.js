import { Controller } from '@hotwired/stimulus';
import { isMuted, play, resume, suspend, unlock } from '../rest_sound.js';

/**
 * A sound and a vibration when a rest is nearly over, then over, while the session is on screen: public/sw.js
 * then shows no notification. An iPhone has no vibration for web pages, only the sound. Silent once the user
 * turned the sound off in their profile.
 */
export default class extends Controller {
    connect() {
        resume();
    }

    disconnect() {
        suspend();
    }

    /** Any tap on the page: the sound needs one to be allowed. */
    unlock() {
        unlock();
    }

    remind() {
        this.#cue([0]);
    }

    end() {
        this.#cue([0, 0.25, 0.5]);
    }

    #cue(beeps) {
        if (isMuted()) {
            return;
        }
        navigator.vibrate?.(beeps.flatMap(() => [150, 100]));
        play(beeps);
    }
}

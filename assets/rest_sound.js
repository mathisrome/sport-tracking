/**
 * The sound of a rest that ends on screen. One for the document, which Turbo keeps from page to page: a page may
 * play a sound only after a tap, which must not be asked again when the athlete comes back to their session.
 */
let audio = null;

/** The user's choice on this device (the profile): the sound and the vibration together. */
const MUTED_KEY = 'rest-sound-muted';

export function isMuted() {
    try {
        return null !== localStorage.getItem(MUTED_KEY);
    } catch {
        return false;
    }
}

export function setMuted(muted) {
    try {
        muted ? localStorage.setItem(MUTED_KEY, '1') : localStorage.removeItem(MUTED_KEY);
    } catch {
        // Storage refused (private browsing): the sound stays on.
    }
}

/** To call from a tap. */
export function unlock() {
    const AudioContext = window.AudioContext ?? window.webkitAudioContext;
    if (!AudioContext) {
        return;
    }
    if (!audio) {
        // Over the athlete's music, lowered for an instant rather than stopped (Safari).
        if ('audioSession' in navigator) {
            navigator.audioSession.type = 'transient';
        }
        audio = new AudioContext();
    }
    resume();
}

export function resume() {
    if (audio && 'running' !== audio.state) {
        audio.resume().catch(() => {});
    }
}

/** Off the session page: nothing to play, nothing kept awake. */
export function suspend() {
    audio?.suspend().catch(() => {});
}

/** Whether the page can say a rest is over: if not, the service worker shows the notification. */
export function isReady() {
    return !isMuted() && 'running' === audio?.state;
}

/** @param {number[]} beeps their starts, in seconds */
export function play(beeps) {
    if (!audio) {
        return;
    }
    resume();
    for (const start of beeps) {
        const at = audio.currentTime + start;
        const oscillator = audio.createOscillator();
        const gain = audio.createGain();
        oscillator.frequency.value = 880;
        gain.gain.setValueAtTime(0.4, at);
        // Faded out: cut short, it would click.
        gain.gain.exponentialRampToValueAtTime(0.001, at + 0.18);
        oscillator.connect(gain).connect(audio.destination);
        oscillator.start(at);
        oscillator.stop(at + 0.2);
    }
}

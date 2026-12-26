/**
 * Tells the page when a request of a Live Component gets no answer (`live:lost`: no network, or nothing for 10 s) or
 * gets one (`live:answered`). Live itself waits for ever, without a word: offline_session_controller.js takes over.
 *
 * A module imported before Stimulus starts, not a controller, for the same reason as live_error.js.
 */
const TIMEOUT = 10_000;

document.addEventListener('live:connect', ({ detail }) => detail.component.on('loading.state:started', (element, { promise, actions }) => {
    const tell = (name) => document.dispatchEvent(new CustomEvent(name, { detail: { actions } }));
    const timer = setTimeout(() => tell('live:lost'), TIMEOUT);
    promise.then(() => tell('live:answered'), () => tell('live:lost')).finally(() => clearTimeout(timer));
}));

import { Controller } from '@hotwired/stimulus';
import { getComponent } from '@symfony/ux-live-component';

const INVALID = '[aria-invalid="true"]:not([type="hidden"])';

/**
 * After a form is sent and refused, the focus goes to its first invalid field, scrolled into view: the
 * error under it is then on screen and read by VoiceOver, even at the bottom of a long form on a phone
 * (Apple HIG, Entering data). On <body> (base.html.twig), for every form:
 *
 * - a Live Component's form: once the render that follows the submit is done. The validation of a field
 *   as it is left re-renders too, but no submit preceded it: the focus stays where the user moved it;
 * - a classic form, answered with its errors (422): when the page loads, unless something already has
 *   the focus.
 */
export default class extends Controller {
    connect() {
        this.onSubmit = (event) => this.#afterSubmit(event.target);
        document.addEventListener('submit', this.onSubmit, true);

        if (document.activeElement === document.body || null === document.activeElement) {
            this.#focusFirstInvalid(document.querySelector('main') ?? document.body);
        }
    }

    disconnect() {
        document.removeEventListener('submit', this.onSubmit, true);
    }

    async #afterSubmit(form) {
        if (!(form instanceof HTMLFormElement)) {
            return;
        }
        const root = form.closest('[data-controller~="live"]');
        if (!root) {
            return;
        }
        const component = await getComponent(root);
        // Not the render of a field's validation still under way, which the action waits for. The action may
        // also have left already: getComponent() answers a few milliseconds later.
        let sent = component.backendRequest?.actions.length > 0;
        const onRequest = ({ actions }) => {
            sent ||= actions.length > 0;
        };
        const onRender = () => {
            if (!sent) {
                return;
            }
            component.off('request:started', onRequest);
            component.off('render:finished', onRender);
            this.#focusFirstInvalid(root);
        };
        component.on('request:started', onRequest);
        component.on('render:finished', onRender);
    }

    #focusFirstInvalid(container) {
        const field = container.querySelector(INVALID);
        if (!field) {
            return;
        }
        field.focus({ preventScroll: true });
        field.scrollIntoView({ block: 'center', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    }
}

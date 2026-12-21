import { Controller } from '@hotwired/stimulus';

/**
 * Carries a list's filters and order to a link or a form of the page outside the list's Live Component
 * ("New exercise", the cancel of an invitation), so that the form or the action comes back to the list
 * as the user left it (docs/ux-guidelines.md, §3).
 *
 * The list renders them, already validated, in its root's data-list-query on every re-render; they are
 * copied into the link's href (on click) or the form's action (on submit) at that moment, so a filter
 * changed after the page loaded is carried too. The server reads them back with
 * App\ValueResolver\ListQueryValueResolver.
 *
 * `data-controller="list-query" data-action="list-query#carry auxclick->list-query#carry contextmenu->list-query#carry"`
 * on a link (a middle click and "open in a new tab" carry them too),
 * `data-controller="list-query" data-action="submit->list-query#carry"` on a form.
 */
export default class extends Controller {
    carry() {
        const query = document.querySelector('[data-list-query]')?.dataset.listQuery ?? '';
        // getAttribute: a form field named "action" would shadow form.action.
        const attribute = this.element instanceof HTMLFormElement ? 'action' : 'href';
        const url = new URL(this.element.getAttribute(attribute), window.location.href);
        url.search = query;
        this.element.setAttribute(attribute, url.pathname + url.search);
    }
}

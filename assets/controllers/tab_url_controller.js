import { Controller } from '@hotwired/stimulus';

/*
 * Keeps the open tab of a `<twig:Tabs>` in the URL (?tab=), next to the filters its Live Components put
 * there: a reload, a shared link or a way back opens the tab the user was on. The history entry is replaced,
 * its state kept (Turbo's).
 */
export default class extends Controller {
    keep(event) {
        const tab = event.target.closest('[data-tab-id][role="tab"]')?.dataset.tabId;
        if (!tab) {
            return;
        }

        const url = new URL(window.location.href);
        url.searchParams.set('tab', tab);
        window.history.replaceState(window.history.state, '', url);
    }
}

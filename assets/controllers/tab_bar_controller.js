import { Controller } from '@hotwired/stimulus';

/**
 * A phone's tab bar (templates/components/AppTabBar.html.twig), or the bar of a session (WorkoutPlayer): an element the keyboard reaches behind it
 * scrolls into view above it. `scroll-padding-bottom` (assets/styles/app.css) says how far, and is enough
 * in Chromium; Safari ignores it when the focus moves, but not in scrollIntoView(). Not for a tap or a
 * click (the button would move away from under the finger), nor in a menu or a dialog, drawn over the bar.
 */
export default class extends Controller {
    reveal({ target }) {
        const bar = this.element.getBoundingClientRect();
        // No height: hidden, from 768 px or on a focus page.
        if (bar.height > 0 && !this.element.contains(target) && target.matches(':focus-visible') && target.closest('main') && !target.closest('[popover], dialog')
            && target.getBoundingClientRect().bottom > bar.top) {
            target.scrollIntoView({ block: 'nearest' });
        }
    }
}

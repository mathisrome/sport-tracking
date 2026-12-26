import { Controller } from '@hotwired/stimulus';

/**
 * A switch saved by its Live Component as soon as it is changed (AthleteRpeSetting): says where the save is, and
 * puts the switch back when it failed, so that it never shows a choice the server doesn't have. On the component's
 * element; one `state` target per state (`data-state`: saving, saved, unsaved), all hidden at first.
 *
 * A refused request also opens the dialog of live_error.js. One the network lost says nothing by itself, and
 * Live waits for its answer forever: it is dropped here, for the next change to be sent.
 */
export default class extends Controller {
    static targets = ['input', 'state'];

    connect() {
        this.savedValue = this.inputTarget.checked;
        this.onLiveConnect = ({ detail }) => this.follow(detail.component);
        this.element.addEventListener('live:connect', this.onLiveConnect);
        if (this.element.__component) {
            this.follow(this.element.__component);
        }
    }

    follow(component) {
        if (this.component === component) {
            return;
        }
        this.component = component;
        component.on('loading.state:started', (element, request) => {
            this.show('saving');
            request.promise.catch(() => {
                component.backendRequest = null;
                this.element.removeAttribute('aria-busy');
                this.putBack();
            });
        });
        component.on('response:error', () => this.putBack());
        component.on('render:finished', () => {
            this.savedValue = this.inputTarget.checked;
            this.show('saved');
        });
    }

    putBack() {
        this.inputTarget.checked = this.savedValue;
        this.component.set(this.inputTarget.name, this.savedValue);
        this.show('unsaved');
    }

    show(state) {
        this.stateTargets.forEach((target) => {
            target.hidden = target.dataset.state !== state;
        });
    }

    disconnect() {
        this.element.removeEventListener('live:connect', this.onLiveConnect);
    }
}

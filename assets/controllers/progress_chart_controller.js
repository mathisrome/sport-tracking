import { Controller } from '@hotwired/stimulus';

/*
 * The curves of an exercise's progression (templates/progress/_chart.html.twig): the line above them shows
 * the values of one week, the nearest to the pointer or the one the arrow keys reach (role="slider"), which
 * a vertical line marks on both plots. Every text comes translated and formatted from the server, on the
 * `week` targets.
 */
export default class extends Controller {
    static targets = ['plot', 'cursor', 'week', 'date', 'load', 'volume'];

    point(event) {
        const { left, width } = this.plotTarget.getBoundingClientRect();
        const x = (100 * (event.clientX - left)) / width;
        const distances = this.weekTargets.map((week) => Math.abs(Number(week.dataset.x) - x));
        this.show(distances.indexOf(Math.min(...distances)));
    }

    move(event) {
        const last = this.weekTargets.length - 1;
        const current = Number(this.plotTarget.getAttribute('aria-valuenow')) - 1;
        const index = {
            ArrowLeft: current - 1,
            ArrowDown: current - 1,
            ArrowRight: current + 1,
            ArrowUp: current + 1,
            Home: 0,
            End: last,
        }[event.key];
        if (index === undefined) {
            return;
        }

        event.preventDefault();
        this.show(Math.max(0, Math.min(last, index)));
    }

    show(index) {
        const { x, date, load, volume, text } = this.weekTargets[index].dataset;
        this.cursorTarget.style.left = `${x}%`;
        this.plotTarget.setAttribute('aria-valuenow', String(index + 1));
        this.plotTarget.setAttribute('aria-valuetext', text);
        this.dateTarget.textContent = date;
        this.loadTarget.textContent = load;
        this.volumeTarget.textContent = volume;
    }
}

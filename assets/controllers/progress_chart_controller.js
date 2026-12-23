import { Controller } from '@hotwired/stimulus';

/*
 * The curves of an exercise's progression (templates/progress/_chart.html.twig), around the Chart.js chart that
 * symfony/ux-chartjs draws: the colours and the font of the design tokens, which a canvas doesn't inherit,
 * and the line above the chart, with the values of one week: the nearest to the pointer, or the one the arrow
 * keys reach (role="slider"). Every text comes translated and formatted from the server, on the `week` targets.
 */
export default class extends Controller {
    static targets = ['plot', 'week', 'date', 'load', 'volume'];

    connect() {
        this.appearance = window.matchMedia('(prefers-color-scheme: dark)');
        this.repaint = () => {
            if (this.chart) {
                this.paint(this.chart.config.options);
                this.chart.update();
            }
        };
        this.appearance.addEventListener('change', this.repaint);
    }

    disconnect() {
        this.appearance.removeEventListener('change', this.repaint);
        this.chart = null;
    }

    /** Before Chart.js draws. */
    prepare({ detail: { options } }) {
        this.paint(options);
    }

    ready({ detail: { chart } }) {
        this.chart = chart;
        this.show(this.current);
    }

    paint(options) {
        const style = getComputedStyle(this.element);
        const token = (name) => style.getPropertyValue(name).trim();
        const [line, bar] = [token('--primary'), token('--chart-2')];
        // text-xs, 0.75rem: follows the browser's text size, like the rest of the page.
        const rem = parseFloat(getComputedStyle(document.documentElement).fontSize);
        options.font = { family: style.fontFamily, size: 0.75 * rem };
        for (const scale of Object.values(options.scales)) {
            for (const [part, name] of [['ticks', '--muted-foreground'], ['grid', '--border'], ['border', '--border']]) {
                scale[part] = { ...scale[part], color: token(name) };
            }
        }
        options.datasets = {
            line: { borderColor: line, backgroundColor: line, hoverBorderColor: line, hoverBackgroundColor: line },
            bar: { backgroundColor: bar, hoverBackgroundColor: line },
        };
    }

    point(event) {
        if (!this.chart) {
            return;
        }
        const pixel = event.clientX - this.chart.canvas.getBoundingClientRect().left;
        const distances = this.weekTargets.map((week) => Math.abs(this.chart.scales.x.getPixelForValue(Number(week.dataset.index)) - pixel));
        this.show(distances.indexOf(Math.min(...distances)));
    }

    move(event) {
        const last = this.weekTargets.length - 1;
        const week = {
            ArrowLeft: this.current - 1,
            ArrowDown: this.current - 1,
            ArrowRight: this.current + 1,
            ArrowUp: this.current + 1,
            Home: 0,
            End: last,
        }[event.key];
        if (week === undefined) {
            return;
        }

        event.preventDefault();
        this.show(Math.max(0, Math.min(last, week)));
    }

    get current() {
        return Number(this.plotTarget.getAttribute('aria-valuenow')) - 1;
    }

    show(position) {
        const { index, date, load, volume, text } = this.weekTargets[position].dataset;
        this.plotTarget.setAttribute('aria-valuenow', String(position + 1));
        this.plotTarget.setAttribute('aria-valuetext', text);
        this.dateTarget.textContent = date;
        this.loadTarget.textContent = load;
        this.volumeTarget.textContent = volume;
        if (this.chart) {
            this.chart.setActiveElements([0, 1].map((datasetIndex) => ({ datasetIndex, index: Number(index) })));
            this.chart.update();
        }
    }
}

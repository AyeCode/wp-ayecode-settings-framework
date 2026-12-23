/**
 * The chart library for dashboard `chart` widgets, built to its own file
 * (assets/js/chart.min.js) so only a page with a chart widget loads it.
 *
 * Only the parts the widget draws with are registered: line, bar and doughnut.
 * The legend is drawn by the widget in HTML, so the legend plugin is left out.
 * The library is published as AyeCode.Chart, never as a global Chart, which
 * other plugins load in versions of their own.
 */
import {
    Chart,
    LineController,
    BarController,
    DoughnutController,
    LineElement,
    PointElement,
    BarElement,
    ArcElement,
    CategoryScale,
    LinearScale,
    Tooltip,
    Filler,
} from 'chart.js';

Chart.register(
    LineController,
    BarController,
    DoughnutController,
    LineElement,
    PointElement,
    BarElement,
    ArcElement,
    CategoryScale,
    LinearScale,
    Tooltip,
    Filler
);

window.AyeCode = window.AyeCode || {};
window.AyeCode.Chart = Chart;

document.dispatchEvent(new CustomEvent('ayecode-chart-ready'));

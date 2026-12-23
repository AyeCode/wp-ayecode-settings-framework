/**
 * Drawing for dashboard `chart` widgets.
 *
 * The chart library is not part of this bundle. The page loads it as its own
 * script (handle `ayecode-chart`) only when a dashboard has a chart widget, and
 * it publishes itself as window.AyeCode.Chart.
 */

/**
 * Series colors, in a fixed order: the first series is always the first color,
 * so a series keeps its color when another one is filtered away. Each mode has
 * its own steps of the same hues, checked for color blind separation against
 * that mode's surface.
 */
const SERIES_COLORS = {
    light: ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'],
    dark: ['#338ced', '#e76624', '#00a888', '#d28e05', '#e24d8b', '#0aac23', '#9887ef', '#eb6263'],
};

// A doughnut with more slices than colors folds the rest into one slice.
export const MAX_SLICES = SERIES_COLORS.light.length;

// The chart drawn on each canvas. Kept out of Alpine's reactive data on purpose:
// a proxied chart instance breaks the library's own property checks.
const charts = new WeakMap();

/**
 * The color mode of the page around an element.
 * @param {Element} element An element inside the framework's container.
 * @returns {string} 'light' or 'dark'.
 */
export function colorMode(element) {
    return element?.closest?.('[data-bs-theme]')?.getAttribute('data-bs-theme') === 'dark' ? 'dark' : 'light';
}

/**
 * The color of a series.
 * @param {number} index The series position.
 * @param {string} mode  'light' or 'dark'.
 */
export function seriesColor(index, mode) {
    const colors = SERIES_COLORS[mode] || SERIES_COLORS.light;

    return colors[index % colors.length];
}

/**
 * Whether a widget's answer has nothing to plot.
 * @param {object} data The answer of the widget's route.
 */
export function isEmpty(data) {
    const datasets = data?.datasets || [];

    return !datasets.some(dataset => !dataset.compare && (dataset.data || []).some(value => Number(value) !== 0));
}

/**
 * A number as the answer asks for it to be shown.
 * @param {object} data  The answer of the widget's route: `prefix`, `suffix`, `decimals`.
 * @param {number} value The number.
 */
export function formatValue(data, value) {
    const decimals = Number.isInteger(data?.decimals) ? data.decimals : null;
    const options = decimals === null ? { maximumFractionDigits: 2 } : { minimumFractionDigits: decimals, maximumFractionDigits: decimals };
    const number = new Intl.NumberFormat(document.documentElement.lang || undefined, options).format(Number(value) || 0);

    return (data?.prefix || '') + number + (data?.suffix || '');
}

/**
 * A doughnut's slices: the biggest first is the route's job, folding the tail is ours.
 * @param {object} data       The answer of the widget's route.
 * @param {string} otherLabel The label of the folded slice.
 * @returns {{labels: string[], values: number[]}}
 */
export function slices(data, otherLabel) {
    const labels = [...(data?.labels || [])];
    const values = (data?.datasets?.[0]?.data || []).map(value => Number(value) || 0);

    if (labels.length <= MAX_SLICES) {
        return { labels, values };
    }

    const kept = MAX_SLICES - 1;
    const rest = values.slice(kept).reduce((sum, value) => sum + value, 0);

    return {
        labels: [...labels.slice(0, kept), otherLabel],
        values: [...values.slice(0, kept), rest],
    };
}

/**
 * Removes the chart on a canvas, if there is one.
 * @param {HTMLCanvasElement} canvas The canvas.
 */
export function destroy(canvas) {
    charts.get(canvas)?.destroy();
    charts.delete(canvas);
}

/**
 * Draws a widget's chart on its canvas, replacing the one that was there.
 *
 * @param {HTMLCanvasElement} canvas     The canvas.
 * @param {object}            widget     The widget definition.
 * @param {object}            data       The answer of the widget's route.
 * @param {string}            otherLabel The label of a doughnut's folded slice.
 */
export function draw(canvas, widget, data, otherLabel) {
    const Chart = window.AyeCode?.Chart;

    destroy(canvas);

    if (!Chart || !canvas || isEmpty(data)) {
        return;
    }

    const mode = colorMode(canvas);
    const style = getComputedStyle(canvas);
    const ink = style.getPropertyValue('--bs-secondary-color').trim() || '#6c757d';
    const line = style.getPropertyValue('--bs-border-color').trim() || '#dee2e6';
    const surface = style.getPropertyValue('--bs-body-bg').trim() || '#ffffff';
    // The answer can ask for bars where it has too few points for a line. A
    // doughnut is a different widget layout, so that is never switched.
    const asked = widget.chart !== 'doughnut' && ['line', 'bar'].includes(data.chart) ? data.chart : widget.chart;
    const type = ['bar', 'doughnut'].includes(asked) ? asked : 'line';
    const format = value => formatValue(data, value);

    const tooltip = {
        callbacks: {
            label: context => {
                const label = type === 'doughnut' ? context.label : context.dataset.label;

                return (label ? label + ': ' : '') + format(context.parsed?.y ?? context.parsed);
            },
        },
    };

    let config;

    if (type === 'doughnut') {
        const parts = slices(data, otherLabel);

        config = {
            type,
            data: {
                labels: parts.labels,
                datasets: [{
                    data: parts.values,
                    backgroundColor: parts.labels.map((label, index) => seriesColor(index, mode)),
                    // A gap in the surface color keeps neighboring slices apart.
                    borderColor: surface,
                    borderWidth: 2,
                    hoverOffset: 4,
                }],
            },
            options: {
                cutout: '65%',
                plugins: { tooltip },
            },
        };
    } else {
        const points = (data.labels || []).length;
        let slot = 0;

        const datasets = (data.datasets || []).map((dataset) => {
            // What the main series is compared with is drawn as a quiet dashed line,
            // so it never takes a series color.
            const color = dataset.compare ? ink : seriesColor(slot++, mode);

            return {
                label: dataset.label || '',
                data: (dataset.data || []).map(value => Number(value) || 0),
                borderColor: color,
                backgroundColor: color,
                borderWidth: 2,
                borderDash: dataset.compare ? [5, 5] : [],
                // A marker on every point only while there is room for them.
                pointRadius: type === 'line' && points <= 14 && !dataset.compare ? 4 : 0,
                pointHoverRadius: 5,
                pointBorderColor: surface,
                pointBorderWidth: 2,
                // Monotone: a smoothed line that never dips below a zero or over a peak.
                cubicInterpolationMode: 'monotone',
                borderRadius: 4,
                maxBarThickness: 32,
                order: dataset.compare ? 1 : 0,
            };
        });

        config = {
            type,
            data: { labels: data.labels || [], datasets },
            options: {
                interaction: { mode: 'index', intersect: false },
                scales: {
                    x: {
                        grid: { display: false },
                        border: { color: line },
                        ticks: { color: ink, maxRotation: 0, autoSkip: true, maxTicksLimit: 8 },
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: line },
                        border: { display: false },
                        ticks: { color: ink, maxTicksLimit: 6, callback: value => format(value) },
                    },
                },
                plugins: { tooltip },
            },
        };
    }

    config.options.responsive = true;
    config.options.maintainAspectRatio = false;
    config.options.animation = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ? false : { duration: 300 };

    charts.set(canvas, new Chart(canvas, config));
}

/**
 * A widget's chart as CSV text.
 * @param {object} widget The widget definition.
 * @param {object} data   The answer of the widget's route.
 */
export function toCsv(widget, data) {
    // A leading =, +, - or @ would be run as a formula by a spreadsheet.
    const cell = (value) => {
        let text = String(value ?? '');

        if (/^[=+\-@]/.test(text) && Number.isNaN(Number(text))) {
            text = "'" + text;
        }

        return /[",\n]/.test(text) ? '"' + text.replace(/"/g, '""') + '"' : text;
    };
    const datasets = data?.datasets || [];
    const rows = [[widget.label_heading || '', ...datasets.map(dataset => dataset.label || '')]];

    (data?.labels || []).forEach((label, index) => {
        rows.push([label, ...datasets.map(dataset => dataset.data?.[index] ?? '')]);
    });

    return rows.map(row => row.map(cell).join(',')).join('\r\n');
}

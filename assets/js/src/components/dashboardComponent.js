/**
 * A reusable Alpine.js component for a Dashboard page.
 *
 * A widget with a `source` reads its data from that REST route through the shared
 * client (window.AyeCode.api). A widget with an `ajax_action` uses the older
 * admin-ajax tool action, which is kept for dashboards written before `source`.
 *
 * @param {object} config The configuration object for this specific dashboard page.
 */

import * as chart from '@/components/dashboardChart';

const DISMISS_ROUTE = 'ayecode/v3/dashboard/dismissals';

/**
 * Resolves with the shared REST client once it is on the page, or with null when
 * the page does not load it. The client is a deferred script, so it can arrive
 * after this component starts.
 */
function whenApiReady() {
    if (window.AyeCode?.api) {
        return Promise.resolve(window.AyeCode.api);
    }

    return new Promise((resolve) => {
        const done = () => resolve(window.AyeCode?.api || null);

        document.addEventListener('ayecode-api-ready', done, { once: true });
        window.addEventListener('load', done, { once: true });
    });
}

export default function dashboardComponent(config) {

    // Prepare the initial state for every widget that loads data BEFORE the component
    // is created, so the structure exists immediately and nothing races it.
    const initialWidgetData = {};
    const initialIsLoading = {};
    const initialDismissed = {};
    const initialPeriod = {};
    const initialMetric = {};

    config?.widgets?.forEach(widget => {
        initialDismissed[widget.id] = !!widget.dismissed;

        if (widget.periods?.length) {
            initialPeriod[widget.id] = widget.default_period || widget.periods[0].value;
        }

        if (widget.metrics?.length) {
            initialMetric[widget.id] = widget.default_metric || widget.metrics[0].value;
        }

        if ((widget.source || widget.ajax_action) && !widget.dismissed) {
            initialWidgetData[widget.id] = {};
            initialIsLoading[widget.id] = true;
        }
    });

    return {
        config,
        widgetData: initialWidgetData,
        isLoading: initialIsLoading,
        dismissed: initialDismissed,
        period: initialPeriod,
        metric: initialMetric,

        // The period of the whole page, when the section defines `periods`.
        pagePeriod: config?.periods?.length ? (config.default_period || config.periods[0].value) : '',
        rangeAfter: '',
        rangeBefore: '',

        // Counts up when the chart library arrives, so waiting charts draw.
        chartLibrary: 0,

        /**
         * Component initialization: start every widget's own request.
         */
        init() {
            if (this.config?.widgets?.some(widget => widget.type === 'chart') && !window.AyeCode?.Chart) {
                document.addEventListener('ayecode-chart-ready', () => this.chartLibrary++, { once: true });
            }

            this.config?.widgets?.forEach((widget) => {
                if (widget.dismissed) {
                    return;
                }

                if (widget.source) {
                    this.load_widget(widget);
                } else if (widget.ajax_action) {
                    this.fetch_widget_data(widget.id, widget.ajax_action, widget.params || {});
                }
            });
        },

        /**
         * True when any widget names a column, which switches the page from the
         * width grid to the main and side layout.
         */
        get hasColumns() {
            return !!this.config?.widgets?.some(widget => widget.column);
        },

        /**
         * The widgets of one column. Anything without a column goes in the main one.
         * @param {string} column 'main' or 'side'.
         */
        columnWidgets(column) {
            return (this.config?.widgets || []).filter(widget => (widget.column || 'main') === column);
        },

        /**
         * Loads a widget from its REST route.
         * @param {object} widget The widget definition.
         */
        async load_widget(widget) {
            this.isLoading[widget.id] = true;

            try {
                const api = await whenApiReady();

                if (!api) {
                    this._set_widget_data(widget.id, { error: this._string('widget_load_failed') });
                    return;
                }

                const query = { ...(widget.params || {}) };

                if (this.period[widget.id]) {
                    query.period = this.period[widget.id];
                } else if (this.pagePeriod) {
                    query.period = this.pagePeriod;

                    if (this.isCustomRange) {
                        query.after = this.rangeAfter;
                        query.before = this.rangeBefore;
                    }
                }

                if (this.metric[widget.id]) {
                    query.metric = this.metric[widget.id];
                }

                // A newer request for the same widget makes this answer stale.
                const request = (this._requests[widget.id] || 0) + 1;
                this._requests[widget.id] = request;

                const data = await api.get(widget.source, query);

                if (this._requests[widget.id] !== request) {
                    return;
                }

                this._set_widget_data(widget.id, data && typeof data === 'object' ? data : {});
            } catch (error) {
                this._set_widget_data(widget.id, { error: this._string('widget_load_failed') });
            } finally {
                this.isLoading[widget.id] = false;
            }
        },

        /**
         * Switches a widget to another period and reads it again.
         * @param {object} widget The widget definition.
         * @param {string} value  The period's value.
         */
        setPeriod(widget, value) {
            if (this.period[widget.id] === value) {
                return;
            }

            this.period = { ...this.period, [widget.id]: value };
            this.load_widget(widget);
        },

        /**
         * True when the page's period is the one that takes two dates.
         */
        get isCustomRange() {
            return !!(this.config?.periods || []).find(option => option.value === this.pagePeriod)?.custom;
        },

        /**
         * Switches the whole page to another period. Every widget that reads a route
         * and has no period switch of its own is read again. The custom period waits
         * for its dates.
         * @param {string} value The period's value.
         */
        setPagePeriod(value) {
            this.pagePeriod = value;

            if (!this.isCustomRange) {
                this.reloadPage();
            }
        },

        /**
         * Reads the page's widgets again, for the custom period once it has both dates.
         */
        reloadPage() {
            if (this.isCustomRange && (!this.rangeAfter || !this.rangeBefore)) {
                return;
            }

            (this.config?.widgets || []).forEach((widget) => {
                if (widget.source && !widget.dismissed && !widget.periods?.length) {
                    this.load_widget(widget);
                }
            });
        },

        /**
         * Switches a chart to another metric and reads it again.
         * @param {object} widget The widget definition.
         * @param {string} value  The metric's value.
         */
        setMetric(widget, value) {
            if (this.metric[widget.id] === value) {
                return;
            }

            this.metric = { ...this.metric, [widget.id]: value };
            this.load_widget(widget);
        },

        /**
         * Draws a chart widget. Called from the canvas's x-effect, so it runs again
         * when the data, the color mode or the chart library changes.
         * @param {object}            widget The widget definition.
         * @param {HTMLCanvasElement} canvas The canvas.
         */
        drawChart(widget, canvas) {
            const data = this.widgetData[widget.id];

            // Read for the effect: a change of either redraws.
            void this.chartLibrary;
            void this.theme;

            // After the page has painted, so the color mode is on the container.
            this.$nextTick(() => chart.draw(canvas, widget, data, this._string('chart_other')));
        },

        /**
         * True when a loaded chart has nothing to plot.
         * @param {object} widget The widget definition.
         */
        chartIsEmpty(widget) {
            return this.isLoaded(widget) && !this.widgetData[widget.id]?.error && chart.isEmpty(this.widgetData[widget.id]);
        },

        /**
         * The legend of a chart: every slice of a doughnut with its share, or the
         * series of a line or bar chart when there is more than one.
         * @param {object} widget The widget definition.
         * @returns {Array<{label: string, color: string, value: string, share: string, compare: boolean}>}
         */
        chartLegend(widget) {
            const data = this.widgetData[widget.id];
            const mode = this.theme === 'dark' ? 'dark' : 'light';

            if (!data?.datasets?.length) {
                return [];
            }

            if (widget.chart === 'doughnut') {
                const parts = chart.slices(data, this._string('chart_other'));
                const total = parts.values.reduce((sum, value) => sum + value, 0);

                return parts.labels.map((label, index) => ({
                    label,
                    color: chart.seriesColor(index, mode),
                    value: chart.formatValue(data, parts.values[index]),
                    share: total ? Math.round((parts.values[index] / total) * 100) + '%' : '',
                    compare: false,
                }));
            }

            if (data.datasets.length < 2) {
                return [];
            }

            let slot = 0;

            return data.datasets.map(dataset => ({
                label: dataset.label || '',
                color: dataset.compare ? '' : chart.seriesColor(slot++, mode),
                value: '',
                share: '',
                compare: !!dataset.compare,
            }));
        },

        /**
         * Saves what a chart shows as a CSV file.
         * @param {object} widget The widget definition.
         */
        downloadChart(widget) {
            const blob = new Blob([chart.toCsv(widget, this.widgetData[widget.id])], { type: 'text/csv;charset=utf-8' });
            const link = document.createElement('a');

            link.href = URL.createObjectURL(blob);
            link.download = widget.id + (this.pagePeriod ? '-' + this.pagePeriod : '') + '.csv';
            link.click();
            URL.revokeObjectURL(link.href);
        },

        /**
         * The class of a stat's change line: green or red when the route gave it a
         * tone, the plain accent otherwise.
         * @param {object} stat One stat of a stats widget.
         */
        changeClass(stat) {
            const tones = { success: 'text-success-emphasis', danger: 'text-danger-emphasis' };

            return tones[stat.change_tone] || 'text-primary-emphasis';
        },

        /**
         * A checklist's progress, from the items it loaded.
         * @param {object} widget The widget definition.
         * @returns {{done: number, total: number, percent: number, label: string}}
         */
        progress(widget) {
            const items = this.widgetData[widget.id]?.items || [];
            const done = items.filter(item => item.done).length;
            const total = items.length;

            return {
                done,
                total,
                percent: total ? Math.round((done / total) * 100) : 0,
                label: this._string('checklist_progress').replace('%1$d', done).replace('%2$d', total),
            };
        },

        /**
         * True once a widget has loaded.
         * @param {object} widget The widget definition.
         */
        isLoaded(widget) {
            return !this.isLoading[widget.id];
        },

        /**
         * True when a checklist is finished: dismissed, or loaded with every item done.
         * @param {object} widget The checklist widget.
         */
        isComplete(widget) {
            if (this.dismissed[widget.id]) {
                return true;
            }

            if (!this.isLoaded(widget) || this.widgetData[widget.id]?.error) {
                return false;
            }

            const items = this.widgetData[widget.id]?.items || [];

            return items.every(item => item.done);
        },

        /**
         * Whether a widget's card is on the page right now.
         * @param {object} widget The widget definition.
         */
        isVisible(widget) {
            if (this.dismissed[widget.id]) {
                return false;
            }

            // A checklist waits for its answer, so a finished one never flashes up.
            if (widget.type === 'checklist') {
                return this.isLoaded(widget) && !this.isComplete(widget);
            }

            // News that could not be read is left out, not reported.
            if (widget.type === 'news') {
                return !this.isLoaded(widget) || !!this.widgetData[widget.id]?.items?.length;
            }

            // A promo can wait until a checklist is out of the way.
            if (widget.show_after) {
                const target = (this.config?.widgets || []).find(other => other.id === widget.show_after);

                if (target) {
                    return this.isComplete(target);
                }
            }

            return true;
        },

        /**
         * Hides a widget for this user and stores the choice.
         * @param {object} widget The widget definition.
         */
        async dismiss(widget) {
            this.dismissed = { ...this.dismissed, [widget.id]: true };

            try {
                const api = await whenApiReady();

                if (api) {
                    await api.post(DISMISS_ROUTE, {
                        page: window?.ayecodeSettingsFramework?.page_slug || '',
                        widget: widget.id,
                    });
                }
            } catch (error) {
                // The card is already gone for this visit. It comes back on the next
                // one if the choice could not be stored, which is the honest result.
            }
        },

        /**
         * Bootstrap classes for a tone: 'warning', 'danger', 'success', 'info' or none.
         * @param {string} tone The tone a route gave an item.
         */
        toneClass(tone) {
            const tones = {
                warning: 'bg-warning-subtle text-warning-emphasis',
                danger: 'bg-danger-subtle text-danger-emphasis',
                success: 'bg-success-subtle text-success-emphasis',
                info: 'bg-primary-subtle text-primary-emphasis',
            };

            return tones[tone] || 'bg-secondary-subtle text-secondary-emphasis';
        },

        /**
         * A date as "3 hours ago", in the admin's language.
         * @param {string} value An ISO 8601 date.
         */
        relativeTime(value) {
            const then = Date.parse(value);

            if (Number.isNaN(then)) {
                return '';
            }

            const seconds = Math.round((then - Date.now()) / 1000);
            const steps = [
                ['year', 31536000],
                ['month', 2592000],
                ['day', 86400],
                ['hour', 3600],
                ['minute', 60],
            ];
            const format = new Intl.RelativeTimeFormat(document.documentElement.lang || undefined, { numeric: 'auto' });

            for (const [unit, size] of steps) {
                if (Math.abs(seconds) >= size) {
                    return format.format(Math.round(seconds / size), unit);
                }
            }

            return format.format(0, 'minute');
        },

        /**
         * A date as the admin's locale writes it, for a news item.
         * @param {string} value An ISO 8601 date.
         */
        shortDate(value) {
            const then = Date.parse(value);

            if (Number.isNaN(then)) {
                return '';
            }

            return new Date(then).toLocaleDateString(document.documentElement.lang || undefined, { year: 'numeric', month: 'short', day: 'numeric' });
        },

        /**
         * Fetches data for a specific widget via AJAX. For widgets written before `source`.
         * @param {string} widgetId The unique ID of the widget.
         * @param {string} ajaxAction The specific tool action to run.
         * @param {object} params Optional parameters to send with the request.
         */
        async fetch_widget_data(widgetId, ajaxAction, params = {}) {
            try {
                const ajaxUrl = window?.ayecodeSettingsFramework?.ajax_url;
                const action = window?.ayecodeSettingsFramework?.tool_ajax_action;
                const nonce = window?.ayecodeSettingsFramework?.tool_nonce;

                if (!ajaxUrl || !action || !nonce) {
                    this._set_widget_data(widgetId, { error: 'Missing AJAX configuration.' });
                    return;
                }

                const response = await fetch(ajaxUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams({
                        action: action,
                        nonce: nonce,
                        tool_action: ajaxAction,
                        params: JSON.stringify(params),
                    }),
                });

                const data = await response.json();
                if (data?.success) {
                    this._set_widget_data(widgetId, data.data || {});
                } else {
                    this._set_widget_data(widgetId, { error: data?.data?.message || 'Failed to load.' });
                }
            } catch (error) {
                this._set_widget_data(widgetId, { error: 'A network error occurred.' });
            } finally {
                this.isLoading[widgetId] = false;
            }
        },

        // The number of the newest request of each widget.
        _requests: {},

        /**
         * Helper to set widget data in a way that guarantees Alpine reactivity.
         */
        _set_widget_data(widgetId, payload) {
            this.widgetData = {
                ...this.widgetData,
                [widgetId]: payload,
            };
        },

        /**
         * A translated string the page was given.
         * @param {string} key The string's key.
         */
        _string(key) {
            return window?.ayecodeSettingsFramework?.strings?.[key] || '';
        },
    };
}

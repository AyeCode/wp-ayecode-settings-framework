/**
 * A reusable Alpine.js component for a Dashboard page.
 *
 * A widget with a `source` reads its data from that REST route through the shared
 * client (window.AyeCode.api). A widget with an `ajax_action` uses the older
 * admin-ajax tool action, which is kept for dashboards written before `source`.
 *
 * @param {object} config The configuration object for this specific dashboard page.
 */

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

    config?.widgets?.forEach(widget => {
        initialDismissed[widget.id] = !!widget.dismissed;

        if (widget.periods?.length) {
            initialPeriod[widget.id] = widget.default_period || widget.periods[0].value;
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

        /**
         * Component initialization: start every widget's own request.
         */
        init() {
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
                }

                const data = await api.get(widget.source, query);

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

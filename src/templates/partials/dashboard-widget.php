<?php
/**
 * Template Partial: one dashboard widget card.
 *
 * Included inside an Alpine loop that names the widget `widget`, within a
 * dashboardComponent. `$asf_card_class` adds classes to the card.
 *
 * @package AyeCode\SettingsFramework
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

$asf_card_class = isset( $asf_card_class ) ? (string) $asf_card_class : '';
?>
<?php // overflow-hidden: wp-admin styles .card too, and the header would poke out of the rounded corners. ?>
<div class="card mw-100 p-0 overflow-hidden <?php echo esc_attr( $asf_card_class ); ?>" :class="widget.type === 'promo' ? 'text-bg-primary border-0 shadow' : ''">
    <?php // x-if, not x-show: .d-flex is !important and would keep a hidden header on the page. ?>
    <template x-if="widget.title && !widget.hide_header && widget.type !== 'promo'">
    <div class="card-header bg-light-subtle d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h6 class="fw-bold mb-0" x-text="widget.title"></h6>
        <div class="d-flex align-items-center gap-3">
            <template x-if="widget.type === 'checklist' && isLoaded(widget) && !widgetData[widget.id]?.error">
                <span class="small text-muted" x-text="progress(widget).label"></span>
            </template>
            <template x-if="widget.metrics && widget.metrics.length">
                <select class="form-select form-select-sm w-auto" :aria-label="widget.title" @change="setMetric(widget, $event.target.value)">
                    <template x-for="option in widget.metrics" :key="option.value">
                        <option :value="option.value" :selected="metric[widget.id] === option.value" x-text="option.label"></option>
                    </template>
                </select>
            </template>
            <template x-if="widget.type === 'chart' && widget.download && isLoaded(widget) && !chartIsEmpty(widget) && !widgetData[widget.id]?.error">
                <button type="button" class="btn btn-link btn-sm text-muted p-0" @click="downloadChart(widget)"><i class="fa-solid fa-download me-1"></i><?php esc_html_e( 'CSV', 'ayecode-connect' ); ?></button>
            </template>
            <template x-if="widget.periods && widget.periods.length">
                <div class="btn-group btn-group-sm" role="group">
                    <?php // btn-check: the template stays in the DOM as the first child, and Bootstrap would square off the first button after it. ?>
                    <template x-for="option in widget.periods" :key="option.value" class="btn-check">
                        <button type="button" class="btn" :class="period[widget.id] === option.value ? 'btn-primary' : 'btn-outline-secondary'" :aria-pressed="period[widget.id] === option.value ? 'true' : 'false'" @click="setPeriod(widget, option.value)" x-text="option.label"></button>
                    </template>
                </div>
            </template>
            <template x-if="widget.dismissible">
                <button type="button" class="btn btn-link btn-sm text-muted p-0" @click="dismiss(widget)"><?php esc_html_e( 'Dismiss', 'ayecode-connect' ); ?></button>
            </template>
        </div>
    </div>
    </template>
    <div class="card-body">

        <div x-show="isLoading[widget.id] && !Object.keys(widgetData[widget.id] || {}).length" class="text-center p-4" x-cloak>
            <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
        </div>

        <div x-show="!isLoading[widget.id] || Object.keys(widgetData[widget.id] || {}).length" :class="isLoading[widget.id] ? 'opacity-50' : ''" x-cloak>
            <template x-if="widget.type === 'custom_html'">
                <div x-html="widget.content"></div>
            </template>

            <template x-if="widget.type === 'quick_links'">
                <ul class="list-group list-group-flush">
                    <template x-for="link in widget.links" :key="link.label">
                        <li class="list-group-item px-0">
                            <a :href="link.url ? link.url : '#'"
                               @click.prevent="link.search ? searchModal.show() : (link.section ? goToSection(link.section) : (link.external ? window.open(link.url, '_blank') : (link.url ? window.location.href = link.url : null)))"
                               class="text-decoration-none text-body d-flex align-items-center">
                                <i :class="link.icon" class="fa-fw me-3 text-muted"></i>
                                <span x-text="link.label"></span>
                                <i x-show="link.external" class="fa-solid fa-up-right-from-square fa-xs ms-auto text-muted"></i>
                                <span x-show="link.shortcut" class="ms-auto small text-muted border rounded px-2" x-text="link.shortcut"></span>
                            </a>
                        </li>
                    </template>
                </ul>
            </template>

            <template x-if="widget.type === 'attention'">
                <div>
                    <ul class="list-group list-group-flush">
                        <template x-for="item in (widgetData[widget.id]?.items || [])" :key="item.id">
                            <li class="list-group-item px-0 d-flex align-items-center gap-3">
                                <span class="badge rounded-pill fs-6 fw-semibold" :class="toneClass(item.tone)" x-text="item.count"></span>
                                <div class="flex-grow-1">
                                    <div class="fw-semibold" x-text="item.label"></div>
                                    <div class="small text-muted" x-show="item.description" x-text="item.description"></div>
                                </div>
                                <template x-if="item.url">
                                    <a :href="item.url" class="text-nowrap text-decoration-none" x-text="item.action || item.label"></a>
                                </template>
                            </li>
                        </template>
                    </ul>
                    <template x-if="isLoaded(widget) && !widgetData[widget.id]?.error && !(widgetData[widget.id]?.items || []).length">
                        <div class="d-flex align-items-center gap-2 text-muted">
                            <i class="fa-solid fa-circle-check text-success"></i>
                            <span x-text="widgetData[widget.id]?.empty_message || widget.empty_message"></span>
                        </div>
                    </template>
                </div>
            </template>

            <template x-if="widget.type === 'checklist'">
                <div>
                    <div class="progress mb-2" role="progressbar" :aria-valuenow="progress(widget).percent" aria-valuemin="0" aria-valuemax="100" style="height: .375rem;">
                        <div class="progress-bar bg-success" :style="'width: ' + progress(widget).percent + '%'"></div>
                    </div>
                    <ul class="list-group list-group-flush">
                        <template x-for="item in (widgetData[widget.id]?.items || [])" :key="item.id">
                            <li class="list-group-item px-0 d-flex align-items-center gap-3">
                                <i class="fa-fw fa-lg" :class="item.done ? 'fa-solid fa-circle-check text-success' : 'fa-regular fa-circle text-muted'"></i>
                                <div class="flex-grow-1">
                                    <div class="fw-semibold" x-text="item.label"></div>
                                    <div class="small text-muted" x-show="item.description" x-text="item.description"></div>
                                </div>
                                <template x-if="item.url && item.action">
                                    <a :href="item.url" class="text-nowrap text-decoration-none" x-text="item.action"></a>
                                </template>
                            </li>
                        </template>
                    </ul>
                </div>
            </template>

            <template x-if="widget.type === 'stats'">
                <div class="row g-3">
                    <template x-for="stat in (widgetData[widget.id]?.stats || [])" :key="stat.id || stat.label">
                        <div class="col-sm-6 col-12" :class="widget.column === 'main' ? 'col-lg-4 col-xxl-3' : ''">
                            <a :href="stat.url || null" class="d-flex align-items-center h-100 bg-light-subtle border rounded p-3 text-decoration-none text-body">
                                <template x-if="stat.icon">
                                    <i :class="stat.icon" class="fa-2x fa-fw text-primary me-3"></i>
                                </template>
                                <div>
                                    <div class="small text-muted" x-text="stat.label"></div>
                                    <div class="fs-4 fw-bold" x-text="stat.value"></div>
                                    <div class="small text-muted" x-show="stat.description" x-text="stat.description"></div>
                                    <div class="small" :class="changeClass(stat)" x-show="stat.change" x-text="stat.change"></div>
                                </div>
                            </a>
                        </div>
                    </template>
                </div>
            </template>

            <template x-if="widget.type === 'chart'">
                <div>
                    <template x-if="chartIsEmpty(widget)">
                        <div class="text-muted" x-text="widgetData[widget.id]?.empty_message || widget.empty_message || _string('chart_empty')"></div>
                    </template>
                    <?php // A doughnut sits beside its legend, or above it in the narrow side column. ?>
                    <div x-show="!chartIsEmpty(widget)" :class="widget.chart === 'doughnut' ? 'row g-3 align-items-center' : ''">
                        <div :class="widget.chart === 'doughnut' ? (widget.column === 'side' ? 'col-12' : 'col-sm-5 col-12') : ''">
                            <div class="position-relative" :style="'height: ' + (widget.height || (widget.chart === 'doughnut' ? 180 : 320)) + 'px'">
                                <canvas role="img" :aria-label="widget.title" x-effect="drawChart(widget, $el)"></canvas>
                            </div>
                        </div>
                        <template x-if="chartLegend(widget).length">
                            <ul class="list-unstyled mb-0 small" :class="widget.chart === 'doughnut' ? (widget.column === 'side' ? 'col-12' : 'col-sm-7 col-12') : 'd-flex flex-row flex-wrap justify-content-center gap-3 mt-3'">
                                <template x-for="entry in chartLegend(widget)" :key="entry.label">
                                    <li class="d-flex align-items-center gap-2" :class="widget.chart === 'doughnut' ? 'py-1' : ''">
                                        <?php // The swatch carries the series color; the words stay in the text colors. ?>
                                        <span class="flex-shrink-0 rounded-1" :class="entry.compare ? 'border-top border-2 border-secondary' : ''" :style="entry.compare ? 'width: .75rem; height: 0; border-top-style: dashed !important;' : 'width: .75rem; height: .75rem; background-color: ' + entry.color"></span>
                                        <span class="text-truncate" :title="entry.label" x-text="entry.label"></span>
                                        <span class="ms-auto fw-semibold text-nowrap" x-show="entry.value" x-text="entry.value"></span>
                                        <span class="text-muted text-end" style="min-width: 2.5rem;" x-show="entry.share" x-text="entry.share"></span>
                                    </li>
                                </template>
                            </ul>
                        </template>
                    </div>
                </div>
            </template>

            <template x-if="widget.type === 'activity'">
                <div>
                    <ul class="list-group list-group-flush">
                        <template x-for="item in (widgetData[widget.id]?.items || [])" :key="item.id">
                            <li class="list-group-item px-0 d-flex flex-wrap align-items-center gap-2">
                                <span class="badge" :class="toneClass(item.tone)" x-show="item.kind" x-text="item.kind"></span>
                                <div class="flex-grow-1">
                                    <a :href="item.url || null" class="fw-semibold text-decoration-none" x-text="item.title"></a>
                                    <span class="text-muted" x-show="item.meta" x-text="item.meta"></span>
                                </div>
                                <span class="small text-muted text-nowrap" x-text="relativeTime(item.time)"></span>
                            </li>
                        </template>
                    </ul>
                    <div x-show="isLoaded(widget) && !widgetData[widget.id]?.error && !(widgetData[widget.id]?.items || []).length" class="text-muted" x-text="widgetData[widget.id]?.empty_message || widget.empty_message"></div>
                </div>
            </template>

            <template x-if="widget.type === 'promo'">
                <div>
                    <div class="d-flex align-items-start justify-content-between gap-2">
                        <h5 class="fw-bold mb-2 text-white" x-text="widget.title"></h5>
                        <template x-if="widget.dismissible">
                            <button type="button" class="btn-close btn-close-white" @click="dismiss(widget)" aria-label="<?php esc_attr_e( 'Dismiss', 'ayecode-connect' ); ?>"></button>
                        </template>
                    </div>
                    <div x-html="widget.content"></div>
                    <div class="d-flex flex-wrap align-items-center gap-3 mt-3">
                        <template x-for="button in (widget.buttons || [])" :key="button.label">
                            <a :href="button.url" :class="button.style === 'link' ? 'link-light' : 'btn btn-light fw-semibold'" :target="button.external ? '_blank' : null" :rel="button.external ? 'noopener noreferrer' : null" x-text="button.label"></a>
                        </template>
                    </div>
                </div>
            </template>

            <template x-if="widget.type === 'news'">
                <ul class="list-group list-group-flush">
                    <template x-for="item in (widgetData[widget.id]?.items || [])" :key="item.url">
                        <li class="list-group-item px-0">
                            <a :href="item.url" target="_blank" rel="noopener noreferrer" class="d-flex align-items-center gap-3 text-decoration-none">
                                <template x-if="item.image">
                                    <img :src="item.image" alt="" loading="lazy" width="64" height="64" class="rounded flex-shrink-0 object-fit-cover" @error="item.image_full && $el.src !== item.image_full ? $el.src = item.image_full : $el.remove()">
                                </template>
                                <span>
                                    <span class="d-block fw-semibold" x-text="item.title"></span>
                                    <small class="text-muted" x-text="shortDate(item.date)"></small>
                                </span>
                            </a>
                        </li>
                    </template>
                </ul>
            </template>

            <template x-if="widget.type === 'system_status'">
                <ul class="list-group list-group-flush">
                    <template x-for="item in (widgetData[widget.id]?.status || [])" :key="item.label">
                        <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                            <div>
                                <i class="fa-solid fa-circle me-2" :class="{ 'text-success': item.status === 'good', 'text-warning': item.status === 'warning', 'text-danger': item.status === 'error' }"></i>
                                <span x-text="item.label"></span>
                            </div>
                            <span class="badge bg-secondary-subtle text-body-secondary" x-text="item.value"></span>
                        </li>
                    </template>
                </ul>
            </template>

            <template x-if="widget.type === 'rss_feed'">
                <ul class="list-group list-group-flush">
                    <template x-for="item in (widgetData[widget.id]?.items || [])" :key="item.url">
                        <li class="list-group-item px-0">
                            <a :href="item.url" target="_blank" rel="noopener noreferrer" class="text-decoration-none d-flex align-items-center">
                                <template x-if="item.image">
                                    <img :src="item.image" class="me-3 rounded" style="width: 64px; height: 64px; object-fit: cover;">
                                </template>
                                <div>
                                    <div class="fw-bold" x-text="item.title"></div>
                                    <small class="text-muted" x-text="item.date"></small>
                                </div>
                            </a>
                        </li>
                    </template>
                    <li x-show="!widgetData[widget.id]?.items?.length" class="list-group-item px-0 text-muted">
                        <?php esc_html_e( 'Could not load feed.', 'ayecode-connect' ); ?>
                    </li>
                </ul>
            </template>

            <template x-if="widgetData[widget.id]?.error && !widget.source">
                <div class="alert alert-warning" x-text="widgetData[widget.id].error"></div>
            </template>
            <template x-if="widgetData[widget.id]?.error && widget.source">
                <div class="small text-muted" x-text="widgetData[widget.id].error"></div>
            </template>

        </div>
    </div>
</div>

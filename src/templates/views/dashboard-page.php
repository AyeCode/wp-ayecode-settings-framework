<?php
/**
 * Template View: Dashboard Page
 *
 * Renders the content for a page of type 'dashboard'. Widgets that name a
 * `column` are laid out as a main and a side column; a dashboard where none
 * does keeps the width grid.
 *
 * @package AyeCode\SettingsFramework
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

$asf_widget_partial = __DIR__ . '/../partials/dashboard-widget.php';
?>
<div x-data="dashboardComponent(activePageConfig)">

    <?php // One period for the whole page: every widget that reads a route follows it. ?>
    <template x-if="config.periods && config.periods.length">
        <form class="d-flex flex-wrap align-items-center justify-content-end gap-2 mb-4" @submit.prevent="reloadPage()">
            <select class="form-select form-select-sm w-auto" aria-label="<?php esc_attr_e( 'Period', 'ayecode-connect' ); ?>" @change="setPagePeriod($event.target.value)">
                <template x-for="option in config.periods" :key="option.value">
                    <option :value="option.value" :selected="pagePeriod === option.value" x-text="option.label"></option>
                </template>
            </select>
            <template x-if="isCustomRange">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <input type="date" class="form-control form-control-sm w-auto" required x-model="rangeAfter" :max="rangeBefore || null" aria-label="<?php esc_attr_e( 'From', 'ayecode-connect' ); ?>">
                    <span class="text-muted"><?php esc_html_e( 'to', 'ayecode-connect' ); ?></span>
                    <input type="date" class="form-control form-control-sm w-auto" required x-model="rangeBefore" :min="rangeAfter || null" aria-label="<?php esc_attr_e( 'To', 'ayecode-connect' ); ?>">
                    <button type="submit" class="btn btn-primary btn-sm"><?php esc_html_e( 'Apply', 'ayecode-connect' ); ?></button>
                </div>
            </template>
        </form>
    </template>

    <template x-if="hasColumns">
        <div class="row g-4">
            <div class="col-xl-8 col-12">
                <div class="vstack gap-4">
                    <template x-for="widget in columnWidgets('main')" :key="widget.id">
                        <div x-show="isVisible(widget)" x-cloak>
                            <?php
                            $asf_card_class = '';
                            include $asf_widget_partial;
                            ?>
                        </div>
                    </template>
                </div>
            </div>
            <div class="col-xl-4 col-12">
                <div class="vstack gap-4">
                    <template x-for="widget in columnWidgets('side')" :key="widget.id">
                        <div x-show="isVisible(widget)" x-cloak>
                            <?php include $asf_widget_partial; ?>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </template>

    <template x-if="!hasColumns">
        <div class="row g-4">
            <template x-for="widget in activePageConfig.widgets" :key="widget.id">
                <div x-show="isVisible(widget)" x-cloak :class="{
                    'col-12': widget.width === 'full',
                    'col-lg-6 col-12': widget.width === 'half',
                    'col-lg-4 col-12': widget.width === 'third'
                }">
                    <?php
                    $asf_card_class = 'h-100';
                    include $asf_widget_partial;
                    ?>
                </div>
            </template>
        </div>
    </template>
</div>

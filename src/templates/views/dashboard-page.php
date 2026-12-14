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

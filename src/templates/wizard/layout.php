<?php
/**
 * Wizard Layout Template - Bootstrap 5.3+ Only
 *
 * This template provides the full-page wizard layout using only Bootstrap 5.3+ classes.
 * No custom CSS - all styling via Bootstrap and AlpineJS.
 *
 * @package AyeCode\SettingsFramework
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}


?>

<!-- Full-height container with gradient background using Bootstrap utilities -->
<div class="bsui">
    <!-- Shown until the script starts, which then removes it -->
    <div class="d-flex align-items-center justify-content-center vh-100" x-data x-init="$el.remove()">
        <div class="spinner-border text-secondary" role="status">
            <span class="visually-hidden"><?php esc_html_e( 'Loading...', 'ayecode-connect' ); ?></span>
        </div>
    </div>
    <div class="d-flex flex-column vh-100 bg-dotted overflow-hidden"
         style="--bs-bg-color: var(--bs-warning-bg-subtle); --bs-dot-color: var(--bs-warning)"
         x-data="setupWizardComponent(window.ayecodeWizardFramework)"
         :data-bs-theme="theme"
         x-cloak>

        <?php include __DIR__ . '/partials/header.php'; ?>

        <!--
            Content area. flex-fill claims the height the header leaves, which is what gives
            the card something to centre within; the card centres itself with m-auto rather
            than align-items-center here, so that a step taller than the viewport stays
            scrollable to its top instead of overflowing above the scroll origin.
        -->
        <div class="flex-fill d-flex overflow-auto p-4">
            <?php include __DIR__ . '/partials/content-area.php'; ?>
        </div>

    </div>
</div>

<?php include __DIR__ . '/partials/takeover-style.php'; ?>


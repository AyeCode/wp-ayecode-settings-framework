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

<style>
    html.wp-toolbar,
    body.wp-admin {
        padding: 0 !important;
        margin: 0 !important;
    }
    #wpcontent,
    #wpbody-content,
    #wpbody,
    #wpwrap {
        margin: 0 !important;
        padding: 0 !important;
        height: 100vh !important;
        width: 100vw !important;
    }
    #adminmenumain,
    #wpadminbar,
    #wpfooter,
    #screen-meta,
    #screen-meta-links {
        display: none !important;
    }

    /*
     * The wizard owns the whole viewport, so nothing else may render beside it. Notices
     * hooked into admin_notices are already removed in PHP; this catches the ones plugins
     * inject with JS after load, which would otherwise stack above the layout and push it
     * down the page.
     */
    #wpbody-content > *:not(.bsui) {
        display: none !important;
    }
</style>


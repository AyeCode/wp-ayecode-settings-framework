<?php
/**
 * Full-page takeover styles, shared by the wizard and builder layouts.
 *
 * @package AyeCode\SettingsFramework
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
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
     * The page owns the whole viewport, so nothing else may render beside it. Notices
     * hooked into admin_notices are already removed in PHP; this catches the ones plugins
     * inject with JS after load, which would otherwise stack above the layout and push it
     * down the page.
     */
    #wpbody-content > *:not(.bsui) {
        display: none !important;
    }

    /*
     * Hiding the WordPress menu and toolbar is not enough where something replaces
     * them with its own (a host's admin shell, for one): its bar and sidebar are not
     * ours to name. Pinning the page to the viewport covers whatever is there. It
     * stays under the Bootstrap modal layers so dialogs still open on top.
     */
    #wpbody-content > .bsui {
        position: fixed !important;
        inset: 0 !important;
        z-index: 1040 !important;
    }
</style>

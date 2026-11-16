<?php
/**
 * Header Identity Block
 *
 * The icon, product name and page title badge. Shared by the settings header and the wizard
 * header so the two cannot drift apart - they differ in their surrounding chrome, not in how
 * the product is named.
 *
 * @var \AyeCode\SettingsFramework\Settings_Framework $framework The page instance.
 *
 * @package AyeCode\SettingsFramework
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $framework ) ) {
	return;
}

$plugin_name = $framework->get_plugin_name();
$page_title  = $framework->get_page_title();
$header_icon = $framework->get_header_icon();
$icon_tags   = $framework->get_allowed_header_icon_html();
?>
<h1 class="h6 mb-0 fw-bold d-flex align-items-center">
	<?php if ( ! empty( $header_icon ) ) : ?>
		<span class="asf-header-icon d-inline-flex align-items-center me-1"><?php echo wp_kses( $header_icon, $icon_tags ); ?></span>
	<?php endif; ?>
	<?php echo wp_kses_post( $plugin_name ); ?>
	<?php if ( ! empty( $page_title ) ) : ?>
		<span class="badge ms-2 text-info bg-primary-subtle mt-1"><?php echo wp_kses_post( $page_title ); ?></span>
	<?php endif; ?>
</h1>

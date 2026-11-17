<?php
/**
 * Blueprint Pages Section
 *
 * Creates the blueprint's extra pages. A page whose slug already exists is reused
 * and its content is left alone.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Blueprint_Pages_Section extends Abstract_Blueprint_Section {

	protected $key      = 'pages';
	protected $priority = 30;

	/**
	 * @inheritdoc
	 */
	public function get_label(): string {
		return __( 'Creating pages', 'ayecode-connect' );
	}

	/**
	 * @inheritdoc
	 */
	protected function apply_item( Blueprint_Context $context, array $item, int $index ): void {
		$title = sanitize_text_field( (string) $item['title'] );
		$slug  = sanitize_title( (string) ( $item['slug'] ?? $title ) );
		$found = get_page_by_path( $slug );

		if ( $found ) {
			$context->set_ref( 'page', (string) $item['ref'], (int) $found->ID );
			return;
		}

		$page_id = wp_insert_post(
			[
				'post_type'    => 'page',
				'post_title'   => $title,
				'post_name'    => $slug,
				// Always filtered, whoever is applying: the markup may have been
				// written by another system.
				'post_content' => wp_kses_post( (string) ( $item['content'] ?? '' ) ),
				'post_status'  => 'draft' === ( $item['status'] ?? '' ) ? 'draft' : 'publish',
				'post_author'  => $context->get_user_id(),
			],
			true
		);

		if ( is_wp_error( $page_id ) ) {
			/* translators: %s: page title. */
			$context->skip( sprintf( __( 'Page %s', 'ayecode-connect' ), $title ), $page_id->get_error_message() );
			return;
		}

		$context->record( 'post', (int) $page_id );
		$context->set_ref( 'page', (string) $item['ref'], (int) $page_id );
	}
}

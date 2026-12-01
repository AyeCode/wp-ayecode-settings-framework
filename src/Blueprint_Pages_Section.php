<?php
/**
 * Blueprint Pages Section
 *
 * Creates the blueprint's extra pages. A page whose slug already exists is reused
 * and its content is left alone.
 *
 * A page with `design_page` gets its content from the design, which runs earlier and
 * creates the page itself. Such a page is found here by its slug and only its ref is
 * set. When the design was not applied there is nothing to put in the page, so it is
 * not created.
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
	 * A design page is looked up by its slug, so the two have to agree.
	 *
	 * @inheritdoc
	 */
	public function check( Blueprint_Context $context ): array {
		$problems = [];

		foreach ( $this->get_items( $context ) as $item ) {
			if ( ! is_array( $item ) || empty( $item['design_page'] ) || ! isset( $item['slug'] ) ) {
				continue;
			}

			if ( (string) $item['slug'] !== (string) $item['design_page'] ) {
				/* translators: 1: page ref, 2: the design page name. */
				$problems[] = sprintf( __( 'Page %1$s: its slug must be "%2$s", the name of its design page.', 'ayecode-connect' ), (string) ( $item['ref'] ?? '' ), (string) $item['design_page'] );
			}
		}

		return $problems;
	}

	/**
	 * @inheritdoc
	 */
	protected function item_label( array $item ): string {
		return isset( $item['title'] ) ? sanitize_text_field( (string) $item['title'] ) : '';
	}

	/**
	 * @inheritdoc
	 */
	protected function apply_item( Blueprint_Context $context, array $item, int $index ): void {
		$title  = sanitize_text_field( (string) $item['title'] );
		$design = isset( $item['design_page'] ) ? sanitize_title( (string) $item['design_page'] ) : '';
		$slug   = sanitize_title( (string) ( $item['slug'] ?? ( '' !== $design ? $design : $title ) ) );
		$found  = get_page_by_path( $slug );

		// A media file with no parent answers to the same path as a page ("about.jpg"
		// has the slug "about"). Only a real page counts as the page being there.
		if ( $found && 'page' !== $found->post_type ) {
			$found = null;
		}

		if ( $found ) {
			$context->set_ref( 'page', (string) $item['ref'], (int) $found->ID );
			return;
		}

		// The design owns this page's content. It was declined, or nothing on this
		// site applies it, so there is nothing to create: an empty page would be
		// worse than none. Menu items pointing at the ref are left out with it.
		if ( '' !== $design && '' === trim( (string) ( $item['content'] ?? '' ) ) ) {
			/* translators: %s: page title. */
			$context->skip( sprintf( __( 'Page %s', 'ayecode-connect' ), $title ), __( 'Its content comes with the design, which was not applied.', 'ayecode-connect' ) );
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

<?php
/**
 * Blueprint Site Section
 *
 * Writes the site title, tagline and a fixed list of core options. Every change
 * records the previous value, so undo puts the site back as it was.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Blueprint_Site_Section extends Abstract_Blueprint_Section {

	protected $key = 'site';

	/**
	 * After pages, because front_page and posts_page point at them.
	 *
	 * @var int
	 */
	protected $priority = 40;

	/**
	 * @inheritdoc
	 */
	public function get_label(): string {
		return __( 'Updating site settings', 'ayecode-connect' );
	}

	/**
	 * One unit per option that will be written.
	 *
	 * @inheritdoc
	 */
	protected function get_items( Blueprint_Context $context ): array {
		$site    = (array) $context->get( 'site', [] );
		$options = isset( $site['options'] ) && is_array( $site['options'] ) ? $site['options'] : [];
		$items   = [];

		if ( isset( $site['title'] ) ) {
			$items[] = [ 'blogname', sanitize_text_field( (string) $site['title'] ) ];
		}

		if ( isset( $site['tagline'] ) ) {
			$items[] = [ 'blogdescription', sanitize_text_field( (string) $site['tagline'] ) ];
		}

		if ( isset( $options['timezone_string'] ) && in_array( $options['timezone_string'], timezone_identifiers_list(), true ) ) {
			$items[] = [ 'timezone_string', (string) $options['timezone_string'] ];
		}

		foreach ( [ 'date_format', 'time_format' ] as $name ) {
			if ( isset( $options[ $name ] ) ) {
				$items[] = [ $name, sanitize_text_field( (string) $options[ $name ] ) ];
			}
		}

		if ( isset( $options['start_of_week'] ) ) {
			$items[] = [ 'start_of_week', min( 6, max( 0, (int) $options['start_of_week'] ) ) ];
		}

		if ( isset( $options['blog_public'] ) ) {
			$items[] = [ 'blog_public', $options['blog_public'] ? '1' : '0' ];
		}

		// A whole number of 1 or more, or nothing is written: a page of 0 posts
		// is not something to round a bad value to.
		if ( isset( $options['posts_per_page'] ) && is_numeric( $options['posts_per_page'] ) ) {
			$per_page = (int) $options['posts_per_page'];

			if ( $per_page >= 1 && $per_page == $options['posts_per_page'] ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- "12" is 12, 12.5 is not.
				$items[] = [ 'posts_per_page', $per_page ];
			}
		}

		if ( isset( $options['permalink_structure'] ) ) {
			$items[] = [ 'permalink_structure', sanitize_option( 'permalink_structure', (string) $options['permalink_structure'] ) ];
		}

		foreach ( [
			'front_page' => 'page_on_front',
			'posts_page' => 'page_for_posts',
		] as $key => $name ) {
			if ( isset( $options[ $key ] ) ) {
				// Resolved in apply_item(): the page may not exist when this is counted.
				$items[] = [ $name, [ 'page_ref' => (string) $options[ $key ] ] ];
			}
		}

		return $items;
	}

	/**
	 * @inheritdoc
	 */
	protected function apply_item( Blueprint_Context $context, array $item, int $index ): void {
		list( $name, $value ) = $item;

		if ( is_array( $value ) ) {
			$page_id = (int) $context->get_ref( 'page', (string) $value['page_ref'] );

			if ( ! $page_id ) {
				$context->skip( $name, __( 'The page it points at was not created.', 'ayecode-connect' ) );
				return;
			}

			// A posts page only works beside a static front page. Switching to one
			// with no front page set would take the theme's front page template
			// off the home page, so the option is left alone. The front page is
			// written first, so by now it is in place if the blueprint names one.
			if ( 'page_for_posts' === $name && ! ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) ) ) {
				$context->skip( $name, __( 'A posts page needs a static front page, and this site has none.', 'ayecode-connect' ) );
				return;
			}

			$value = $page_id;

			// A static front page only takes effect with show_on_front set to match.
			$this->write( $context, 'show_on_front', 'page' );
		}

		$this->write( $context, (string) $name, $value );

		if ( 'permalink_structure' === $name ) {
			flush_rewrite_rules();
		}
	}

	/**
	 * Writes one option and records what was there, unless nothing would change.
	 *
	 * @param Blueprint_Context $context The run context.
	 * @param string            $name    The option name.
	 * @param mixed             $value   The new value.
	 *
	 * @return void
	 */
	private function write( Blueprint_Context $context, string $name, $value ): void {
		$missing  = new \stdClass();
		$previous = get_option( $name, $missing );

		// Loose on purpose: WordPress stores 1 as '1'.
		if ( $missing !== $previous && $previous == $value ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
			return;
		}

		update_option( $name, $value );

		$context->record(
			'option',
			0,
			[
				'name'     => $name,
				'existed'  => $missing !== $previous,
				'previous' => $missing !== $previous ? $previous : null,
			]
		);
	}
}

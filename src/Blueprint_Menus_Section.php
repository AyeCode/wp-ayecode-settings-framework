<?php
/**
 * Blueprint Menus Section
 *
 * Creates the blueprint's navigation menus. Runs last, because menu items point at
 * pages and at things the product sections create. A menu whose name already
 * exists is left alone.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Blueprint_Menus_Section extends Abstract_Blueprint_Section {

	protected $key        = 'menus';
	protected $priority   = 90;
	protected $batch_size = 1;

	/**
	 * How deep menu items may nest.
	 */
	const MAX_DEPTH = 3;

	/**
	 * @inheritdoc
	 */
	public function get_label(): string {
		return __( 'Building menus', 'ayecode-connect' );
	}

	/**
	 * @inheritdoc
	 */
	protected function apply_item( Blueprint_Context $context, array $item, int $index ): void {
		$name = sanitize_text_field( (string) $item['name'] );

		if ( wp_get_nav_menu_object( $name ) ) {
			/* translators: %s: menu name. */
			$context->skip( sprintf( __( 'Menu %s', 'ayecode-connect' ), $name ), __( 'A menu with that name already exists.', 'ayecode-connect' ) );
			return;
		}

		$menu_id = wp_create_nav_menu( $name );

		if ( is_wp_error( $menu_id ) ) {
			/* translators: %s: menu name. */
			$context->skip( sprintf( __( 'Menu %s', 'ayecode-connect' ), $name ), $menu_id->get_error_message() );
			return;
		}

		$context->record( 'nav_menu', (int) $menu_id );
		$this->add_items( $context, (int) $menu_id, (array) $item['items'], 0, 1 );

		$location = isset( $item['location'] ) ? sanitize_key( (string) $item['location'] ) : '';

		// Only an empty location is filled: a menu someone already placed there is theirs.
		if ( '' !== $location && array_key_exists( $location, get_registered_nav_menus() ) ) {
			$locations = (array) get_theme_mod( 'nav_menu_locations', [] );

			if ( empty( $locations[ $location ] ) ) {
				$locations[ $location ] = (int) $menu_id;
				set_theme_mod( 'nav_menu_locations', $locations );
				$context->record( 'menu_location', $location, [ 'menu_id' => (int) $menu_id ] );
			}
		}
	}

	/**
	 * Adds a level of items to a menu, then their children.
	 *
	 * @param Blueprint_Context $context   The run context.
	 * @param int               $menu_id   The menu.
	 * @param array             $items     The items at this level.
	 * @param int               $parent_id The parent menu item, 0 at the top.
	 * @param int               $depth     The current depth, 1 at the top.
	 *
	 * @return void
	 */
	private function add_items( Blueprint_Context $context, int $menu_id, array $items, int $parent_id, int $depth ): void {
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || empty( $item['title'] ) ) {
				continue;
			}

			$args = $this->resolve_item( $context, $item );

			if ( ! $args ) {
				/* translators: %s: menu item title. */
				$context->skip( sprintf( __( 'Menu item %s', 'ayecode-connect' ), $item['title'] ), __( 'Its target could not be found.', 'ayecode-connect' ) );
				continue;
			}

			$args['menu-item-title']     = sanitize_text_field( (string) $item['title'] );
			$args['menu-item-parent-id'] = $parent_id;
			$args['menu-item-status']    = 'publish';

			$item_id = wp_update_nav_menu_item( $menu_id, 0, $args );

			if ( is_wp_error( $item_id ) ) {
				continue;
			}

			if ( ! empty( $item['children'] ) && is_array( $item['children'] ) && $depth < self::MAX_DEPTH ) {
				$this->add_items( $context, $menu_id, $item['children'], (int) $item_id, $depth + 1 );
			}
		}
	}

	/**
	 * Turns a blueprint menu item into wp_update_nav_menu_item() arguments.
	 *
	 * @param Blueprint_Context $context The run context.
	 * @param array             $item    The blueprint menu item.
	 *
	 * @return array Empty when the item points at nothing.
	 */
	private function resolve_item( Blueprint_Context $context, array $item ): array {
		if ( ! empty( $item['page'] ) ) {
			$page_id = (int) $context->get_ref( 'page', (string) $item['page'] );

			return $page_id ? [
				'menu-item-type'      => 'post_type',
				'menu-item-object'    => 'page',
				'menu-item-object-id' => $page_id,
			] : [];
		}

		if ( ! empty( $item['target'] ) ) {
			/**
			 * Resolves a product menu target, such as geodirectory:archive:gd_place.
			 *
			 * Return wp_update_nav_menu_item() arguments (menu-item-type and so on),
			 * or a URL string for a custom link.
			 *
			 * @param array|string      $resolved Empty by default.
			 * @param string            $target   The target from the blueprint.
			 * @param Blueprint_Context $context  The run context.
			 */
			$resolved = apply_filters( 'ayecode_blueprint_menu_target', [], (string) $item['target'], $context );

			if ( is_array( $resolved ) && $resolved ) {
				return $resolved;
			}

			$item['url'] = is_string( $resolved ) ? $resolved : '';
		}

		if ( ! empty( $item['url'] ) ) {
			// A path from the site root, which is how an export writes a link inside
			// the site it came from, lands on this site instead.
			if ( 0 === strpos( (string) $item['url'], '/' ) && 0 !== strpos( (string) $item['url'], '//' ) ) {
				$item['url'] = home_url( (string) $item['url'] );
			}

			// Links only: a blueprint may not put a javascript:, data: or other scheme in a menu.
			$url = esc_url_raw( (string) $item['url'], [ 'http', 'https' ] );

			return '' !== $url ? [
				'menu-item-type' => 'custom',
				'menu-item-url'  => $url,
			] : [];
		}

		return [];
	}

	/**
	 * Clears a theme location this run filled, if it still holds this run's menu.
	 *
	 * @inheritdoc
	 */
	public function undo( Blueprint_Context $context, array $record ): void {
		if ( 'menu_location' !== ( $record['type'] ?? '' ) ) {
			return;
		}

		$locations = (array) get_theme_mod( 'nav_menu_locations', [] );
		$location  = (string) $record['id'];

		if ( isset( $locations[ $location ] ) && (int) ( $record['extra']['menu_id'] ?? 0 ) === (int) $locations[ $location ] ) {
			unset( $locations[ $location ] );
			set_theme_mod( 'nav_menu_locations', $locations );
		}
	}
}

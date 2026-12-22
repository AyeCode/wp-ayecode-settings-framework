<?php
/**
 * Blueprint Registry
 *
 * Where a product switches blueprints on and adds its own sections and schema. The
 * generic WordPress sections and the blueprint tools come with enable().
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Blueprint_Registry {

	/**
	 * Sections by product, then section key.
	 *
	 * @var array<string,array<string,Blueprint_Section_Interface>>
	 */
	private static $sections = [];

	/**
	 * Product section schema files by product, then top-level blueprint key.
	 *
	 * @var array<string,array<string,string>>
	 */
	private static $schemas = [];

	/**
	 * Turns blueprints on for a product that is already registered with
	 * Tool_Registry: adds the validate, apply, undo and schema tools under the
	 * product, so they are on its REST namespace and CLI command, and the generic
	 * sections every blueprint can use.
	 *
	 * @param string $product The product key.
	 *
	 * @return void
	 */
	public static function enable( string $product ): void {
		if ( isset( self::$sections[ $product ] ) ) {
			return;
		}

		self::$sections[ $product ] = [];

		foreach ( [ new Blueprint_Plugins_Section(), new Blueprint_Theme_Section(), new Blueprint_Design_Section(), new Blueprint_Users_Section(), new Blueprint_Pages_Section(), new Blueprint_Posts_Section(), new Blueprint_Site_Section(), new Blueprint_Menus_Section() ] as $section ) {
			self::register_section( $product, $section );
		}

		// Keeps Blueprint_Run::site_has_demo_posts() honest. Added once however many
		// products enable blueprints: WordPress keeps one copy of a static callback.
		add_action( 'added_post_meta', [ Blueprint_Run::class, 'forget_demo_posts' ], 10, 3 );
		add_action( 'deleted_post_meta', [ Blueprint_Run::class, 'forget_demo_posts' ], 10, 3 );
		add_action( 'trashed_post', [ Blueprint_Run::class, 'forget_demo_posts_on_trash' ], 10, 0 );
		add_action( 'untrashed_post', [ Blueprint_Run::class, 'forget_demo_posts_on_trash' ], 10, 0 );

		Tool_Registry::register( $product, 'blueprint_schema', Blueprint_Schema_Tool::class );
		Tool_Registry::register( $product, 'blueprint_validate', Blueprint_Validate_Tool::class );
		Tool_Registry::register( $product, 'blueprint_apply', Blueprint_Apply_Tool::class );
		Tool_Registry::register( $product, 'blueprint_undo', Blueprint_Undo_Tool::class );

		// The same operations as routes of their own, each with a real schema.
		Blueprint_Rest_Controller::hook( $product );

		// A dev tool. The sites blueprints are made on (a demo server, CI, a dev
		// site) define the constant; a customer's site never has the tool.
		if ( defined( 'AYECODE_BLUEPRINT_EXPORT' ) && AYECODE_BLUEPRINT_EXPORT ) {
			Tool_Registry::register( $product, 'blueprint_export', Blueprint_Export_Tool::class );
		}

		/**
		 * Fires once blueprints are enabled for a product, so it and its addons can
		 * register sections and schemas.
		 *
		 * @param string $product The product key.
		 */
		do_action( 'ayecode_blueprint_register', $product );
	}

	/**
	 * Whether blueprints are enabled for a product.
	 *
	 * @param string $product The product key.
	 *
	 * @return bool
	 */
	public static function is_enabled( string $product ): bool {
		return isset( self::$sections[ $product ] );
	}

	/**
	 * Adds a section. A section registered under an existing key replaces it.
	 *
	 * @param string                      $product The product key.
	 * @param Blueprint_Section_Interface $section The section.
	 *
	 * @return void
	 */
	public static function register_section( string $product, Blueprint_Section_Interface $section ): void {
		self::$sections[ $product ][ $section->get_key() ] = $section;
	}

	/**
	 * Adds the schema for a product's top-level blueprint key. The file is a JSON
	 * Schema whose root describes that key's value and whose $defs are merged in
	 * beside the base definitions.
	 *
	 * @param string $product The product key.
	 * @param string $key     The top-level blueprint key, normally the product slug.
	 * @param string $file    Absolute path to the schema file.
	 *
	 * @return void
	 */
	public static function register_schema( string $product, string $key, string $file ): void {
		self::$schemas[ $product ][ $key ] = $file;
	}

	/**
	 * A product's sections in run order.
	 *
	 * @param string $product The product key.
	 *
	 * @return Blueprint_Section_Interface[]
	 */
	public static function sections( string $product ): array {
		$sections = array_values( self::$sections[ $product ] ?? [] );

		// Priority first, then key, so the order never depends on registration order.
		usort(
			$sections,
			static function ( Blueprint_Section_Interface $a, Blueprint_Section_Interface $b ) {
				return [ $a->get_priority(), $a->get_key() ] <=> [ $b->get_priority(), $b->get_key() ];
			}
		);

		return $sections;
	}

	/**
	 * One section by key.
	 *
	 * @param string $product The product key.
	 * @param string $key     The section key.
	 *
	 * @return Blueprint_Section_Interface|null
	 */
	public static function section( string $product, string $key ): ?Blueprint_Section_Interface {
		return self::$sections[ $product ][ $key ] ?? null;
	}

	/**
	 * A product's registered section schema files, by top-level key.
	 *
	 * @param string $product The product key.
	 *
	 * @return array<string,string>
	 */
	public static function schemas( string $product ): array {
		return self::$schemas[ $product ] ?? [];
	}
}

<?php
/**
 * Tool Registry
 *
 * The single place products declare themselves and their tools. Everything else,
 * the admin bridge, the REST controller and the CLI command, reads from here, so a
 * tool is written once and runs from all three.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Tool_Registry {

	/**
	 * Registered tools as [ product => [ id => class name or instance ] ].
	 *
	 * @var array
	 */
	private static $tools = [];

	/**
	 * Registered product metadata as [ product => meta ].
	 *
	 * @var array
	 */
	private static $products = [];

	/**
	 * REST controllers already built, keyed by product.
	 *
	 * @var array
	 */
	private static $controllers = [];

	/**
	 * Products whose CLI command has been registered.
	 *
	 * @var array
	 */
	private static $cli_registered = [];

	/**
	 * Registers a product and the surfaces its tools are exposed on.
	 *
	 * Meta keys:
	 *  - rest_namespace (string) e.g. 'geodirectory/v2'. Omit to skip the REST routes.
	 *  - capability     (string) Capability required to list or run tools. Default manage_options.
	 *  - cli_command    (string) e.g. 'geodir', giving `wp geodir tool ...`. Omit to skip CLI.
	 *  - page_slugs     (array)  Settings page slugs that belong to this product.
	 *
	 * @param string $product The product key, e.g. 'geodirectory'.
	 * @param array  $meta    Product metadata.
	 *
	 * @return void
	 */
	public static function register_product( string $product, array $meta = [] ) {
		if ( '' === $product ) {
			return;
		}

		self::load_dependencies();

		$existing = isset( self::$products[ $product ] ) ? self::$products[ $product ] : [];

		$meta = wp_parse_args( $meta, wp_parse_args( $existing, [
			'rest_namespace' => '',
			'capability'     => 'manage_options',
			'cli_command'    => '',
			'page_slugs'     => [],
			'label'          => $product,
		] ) );

		$meta['page_slugs'] = array_values( array_unique( array_filter( (array) $meta['page_slugs'] ) ) );

		self::$products[ $product ] = $meta;

		if ( ! empty( $meta['rest_namespace'] ) ) {
			self::hook_rest( $product );
		}

		if ( ! empty( $meta['cli_command'] ) ) {
			self::hook_cli( $product );
		}
	}

	/**
	 * Registers a tool against a product.
	 *
	 * @param string        $product            The product key.
	 * @param string        $id                 The tool action id.
	 * @param string|object $class_or_instance  A Tool_Interface class name or instance.
	 *
	 * @return void
	 */
	public static function register( string $product, string $id, $class_or_instance ) {
		if ( '' === $product || '' === $id || empty( $class_or_instance ) ) {
			return;
		}

		self::load_dependencies();

		if ( ! isset( self::$products[ $product ] ) ) {
			// Registering a tool before the product implies the defaults.
			self::register_product( $product );
		}

		self::$tools[ $product ][ $id ] = $class_or_instance;
	}

	/**
	 * All tools for a product, as [ id => Tool_Interface ].
	 *
	 * @param string $product The product key.
	 *
	 * @return array
	 */
	public static function all( string $product ): array {
		if ( empty( self::$tools[ $product ] ) ) {
			return [];
		}

		$out = [];

		foreach ( array_keys( self::$tools[ $product ] ) as $id ) {
			$tool = self::get( $product, $id );

			if ( $tool ) {
				$out[ $id ] = $tool;
			}
		}

		return $out;
	}

	/**
	 * A single tool instance, or null when it is not registered or not usable.
	 *
	 * @param string $product The product key.
	 * @param string $id      The tool action id.
	 *
	 * @return Tool_Interface|null
	 */
	public static function get( string $product, string $id ) {
		if ( ! isset( self::$tools[ $product ][ $id ] ) ) {
			return null;
		}

		$entry = self::$tools[ $product ][ $id ];

		if ( is_string( $entry ) ) {
			if ( ! class_exists( $entry ) ) {
				return null;
			}

			$entry = new $entry();

			if ( ! $entry instanceof Tool_Interface ) {
				return null;
			}

			// Cache the instance so repeated steps reuse it.
			self::$tools[ $product ][ $id ] = $entry;
		}

		return $entry instanceof Tool_Interface ? $entry : null;
	}

	/**
	 * Whether a product has the given tool.
	 *
	 * @param string $product The product key.
	 * @param string $id      The tool action id.
	 *
	 * @return bool
	 */
	public static function has( string $product, string $id ): bool {
		return null !== self::get( $product, $id );
	}

	/**
	 * All registered product keys.
	 *
	 * @return array
	 */
	public static function products(): array {
		return array_keys( self::$products );
	}

	/**
	 * Metadata for a product.
	 *
	 * @param string $product The product key.
	 *
	 * @return array
	 */
	public static function meta( string $product ): array {
		return isset( self::$products[ $product ] ) ? self::$products[ $product ] : [];
	}

	/**
	 * A single metadata value for a product.
	 *
	 * @param string $product The product key.
	 * @param string $key     The meta key.
	 * @param mixed  $default Returned when the key is absent.
	 *
	 * @return mixed
	 */
	public static function meta_value( string $product, string $key, $default = null ) {
		$meta = self::meta( $product );

		return array_key_exists( $key, $meta ) ? $meta[ $key ] : $default;
	}

	/**
	 * The capability required to list or run a product's tools.
	 *
	 * @param string $product The product key.
	 *
	 * @return string
	 */
	public static function capability( string $product ): string {
		$capability = self::meta_value( $product, 'capability', 'manage_options' );

		return is_string( $capability ) && '' !== $capability ? $capability : 'manage_options';
	}

	/**
	 * Resolves the product that owns a settings page slug.
	 *
	 * @param string $page_slug The settings page slug.
	 *
	 * @return string The product key, or an empty string when the page is unmigrated.
	 */
	public static function product_for_page( string $page_slug ): string {
		if ( '' === $page_slug ) {
			return '';
		}

		foreach ( self::$products as $product => $meta ) {
			if ( ! empty( $meta['page_slugs'] ) && in_array( $page_slug, (array) $meta['page_slugs'], true ) ) {
				return $product;
			}
		}

		return '';
	}

	/**
	 * The first page slug registered for a product, used as the upload target.
	 *
	 * @param string $product The product key.
	 *
	 * @return string
	 */
	public static function default_page_slug( string $product ): string {
		$slugs = (array) self::meta_value( $product, 'page_slugs', [] );

		return ! empty( $slugs ) ? (string) reset( $slugs ) : $product;
	}

	/**
	 * Whether a page slug belongs to a product.
	 *
	 * @param string $product   The product key.
	 * @param string $page_slug The page slug.
	 *
	 * @return bool
	 */
	public static function owns_page( string $product, string $page_slug ): bool {
		$slugs = (array) self::meta_value( $product, 'page_slugs', [] );

		return in_array( $page_slug, $slugs, true );
	}

	/**
	 * Registers the REST routes for a product once.
	 *
	 * @param string $product The product key.
	 *
	 * @return void
	 */
	private static function hook_rest( string $product ) {
		if ( isset( self::$controllers[ $product ] ) ) {
			return;
		}

		self::$controllers[ $product ] = true;

		add_action( 'rest_api_init', function () use ( $product ) {
			$namespace = (string) self::meta_value( $product, 'rest_namespace', '' );

			if ( '' === $namespace ) {
				return;
			}

			$controller = new Tool_Rest_Controller( $product, $namespace );
			$controller->register_routes();
		} );
	}

	/**
	 * Registers the WP-CLI command for a product once.
	 *
	 * @param string $product The product key.
	 *
	 * @return void
	 */
	private static function hook_cli( string $product ) {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! class_exists( '\WP_CLI' ) ) {
			return;
		}

		if ( isset( self::$cli_registered[ $product ] ) ) {
			return;
		}

		self::$cli_registered[ $product ] = true;

		$command = (string) self::meta_value( $product, 'cli_command', '' );

		if ( '' === $command ) {
			return;
		}

		\WP_CLI::add_command( $command . ' tool', new Tool_Cli_Command( $product ) );
	}

	/**
	 * Loads the tool classes for hosts that include the framework without the
	 * package autoloader. A no-op once the classes are in memory.
	 *
	 * @return void
	 */
	private static function load_dependencies() {
		static $loaded = false;

		if ( $loaded ) {
			return;
		}

		$loaded    = true;
		$base_path = dirname( __FILE__ );

		$files = [
			'Tool_Interface.php',
			'Tool_Request.php',
			'Tool_Result.php',
			'Abstract_Tool.php',
			'Tool_Runner.php',
			'Tool_Rest_Controller.php',
			'Tool_Cli_Command.php',
		];

		foreach ( $files as $file ) {
			if ( file_exists( $base_path . '/' . $file ) ) {
				require_once $base_path . '/' . $file;
			}
		}
	}
}

<?php
/**
 * AyeCode Settings Framework - Abstract Base Class
 *
 * This abstract class serves as the foundation for creating new settings pages.
 * It handles the core WordPress integrations, script enqueueing, and AJAX handling flow.
 * To create a settings page, a new class must extend this one and implement the
 * get_config() method, as well as define the necessary protected properties.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class Settings_Framework {

	/**
	 * Framework version.
	 */
	const VERSION = '1.2.0';

	/**
	 * The base directory for temporary import files.
	 * Using a function allows it to be defined after WP's core is loaded.
	 *
	 * @var string
	 */
	public static $import_temp_dir;

	/**
	 * The base URL for temporary import files.
	 *
	 * @var string
	 */
	public static $import_temp_url;

	/**
	 * Instance of the new Tool_Ajax_Handler.
	 * @var Tool_Ajax_Handler
	 */
	protected $tool_ajax_handler;

	/**
	 * Define constants after WordPress is initialized.
	 */
	public static function define_path_constants() {
		if ( ! defined( 'AYECODE_SF_IMPORT_TEMP_DIR' ) ) {
			$upload_dir = wp_upload_dir();
			define( 'AYECODE_SF_IMPORT_TEMP_DIR', $upload_dir['basedir'] . '/ayecode-sf-import-temp/' );
			define( 'AYECODE_SF_IMPORT_TEMP_URL', $upload_dir['baseurl'] . '/ayecode-sf-import-temp/' );
		}
	}


	// region Child Class Properties
	// These properties must be defined in the child class to configure the settings page.
	// ----------------------------------------------------------------------------------

	/**
	 * The unique WordPress option name where settings are stored.
	 *
	 * @var string
	 */
	protected $option_name;

	/**
	 * The unique slug for the admin page.
	 *
	 * @var string
	 */
	protected $page_slug;

	/**
	 * The name of the plugin, displayed in the header.
	 *
	 * @var string
	 */
	protected $plugin_name = 'Plugin Settings';

	/**
	 * Markup for the icon shown beside the plugin name in the header.
	 * Accepts layered icon markup or an inline SVG; no icon is rendered when empty.
	 *
	 * @var string
	 */
	protected $header_icon = '';

	/**
	 * Resolved labels, populated on first access from get_labels().
	 *
	 * @var array|null
	 */
	protected $labels = null;

	/**
	 * The title displayed in the <title> tag of the page.
	 *
	 * @var string
	 */
	protected $page_title = 'Settings';

	/**
	 * The text for the menu item.
	 *
	 * @var string
	 */
	protected
		$menu_title = 'Settings';

	/**
	 * The capability required to access this settings page.
	 *
	 * @var string
	 */
	protected $capability = 'manage_options';

	/**
	 * The icon for the admin menu. Can be a dashicon class or a URL.
	 *
	 * @var string
	 */
	protected $menu_icon = 'dashicons-admin-generic';

	/**
	 * The position of the menu item in the admin menu.
	 *
	 * @var int|null
	 */
	protected $menu_position = null;

	/**
	 * If set, creates a submenu under the given parent slug.
	 *
	 * @var string|null
	 */
	protected $parent_slug = null;

	// endregion

	// region Internal Properties
	// These are used internally by the framework.
	// ----------------------------------------------------------------------------------

	/**
	 * Holds the configuration array once loaded.
	 * The config is lazy-loaded to avoid impacting performance on other admin pages.
	 *
	 * @var array|null
	 */
	private $config = null;

	/**
	 * The screen ID for the admin page, set by WordPress.
	 *
	 * @var string
	 */
	protected $screen_id;

	/**
	 * Instance of the Admin_Page renderer.
	 *
	 * @var Admin_Page
	 */
	protected $admin_page;

	/**
	 * Instance of the AJAX handler.
	 *
	 * @var Ajax_Handler
	 */
	protected $ajax_handler;

	/**
	 * Instance of the Field_Manager.
	 *
	 * @var Field_Manager
	 */
	public $field_manager;

	/**
	 * Instance of the Extensions_Manager.
	 * @var Extensions_Manager
	 */
	protected $extensions_manager;

	// endregion

	/**
	 * Abstract method for retrieving the settings configuration array.
	 * This method MUST be implemented by the child class.
	 *
	 * @return array The settings configuration array.
	 */
	abstract protected function get_config();

	/**
	 * Constructor.
	 *
	 * Initializes the framework by validating the required child properties
	 * and setting up the core WordPress hooks.
	 */
	public function __construct() {
		// Ensure required properties are set by the child class.
		if ( empty( $this->option_name ) || empty( $this->page_slug ) ) {
			wp_die( 'Settings Framework: The extending class must define the protected properties "$option_name" and "$page_slug".' );
		}
		$this->init();
	}

	/**
	 * Initializes the framework components and hooks into WordPress.
	 */
	private function init() {
		if ( ! is_admin() ) {
			return;
		}

		self::define_path_constants();
		$this->load_dependencies();

		// Instantiate core components, passing this framework instance to them.
		$this->field_manager = new Field_Manager( $this );
		$this->admin_page    = new Admin_Page( $this );
		$this->ajax_handler  = new Ajax_Handler( $this );
		$this->tool_ajax_handler = new Tool_Ajax_Handler( $this );
		$this->extensions_manager = new Extensions_Manager( $this );

		// Register core hooks.
		add_action( 'admin_menu', [ $this, 'add_admin_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'register_assets' ], 5 ); // Register early so other scripts can use them
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );

		// Register AJAX actions.
		add_action( 'wp_ajax_save_' . $this->option_name, [ $this->ajax_handler, 'handle_save' ] );
		add_action( 'wp_ajax_reset_' . $this->option_name, [ $this->ajax_handler, 'handle_reset' ] );
		add_action( 'wp_ajax_asf_tool_action_' .  $this->page_slug, [ $this, 'handle_tool_action' ] );
		add_action( 'wp_ajax_asf_content_pane_' .  $this->page_slug, [ $this, 'handle_load_content_pane' ] );
		add_action( 'wp_ajax_asf_temp_file_upload_' . $this->page_slug, [ $this, 'handle_temp_file_upload' ] );
		add_action( 'wp_ajax_asf_temp_file_delete_' . $this->page_slug, [ $this, 'handle_temp_file_delete' ] );


		// Add settings link to the plugins page.
		add_filter( 'plugin_action_links_' . plugin_basename( $this->get_calling_file() ), [ $this, 'add_settings_link' ] );

		// Integrate with AyeCode UI if present.
		add_filter( 'aui_screen_ids', [ $this, 'add_aui_screens' ] );

		// Schedule the cleanup cron job.
		$this->schedule_cleanup_cron();
	}

	/**
	 * Schedules the daily cron job for cleaning up temporary files if it's not already scheduled.
	 */
	private function schedule_cleanup_cron() {
		if ( ! wp_next_scheduled( 'ayecode_sf_cleanup_temp_files' ) ) {
			wp_schedule_event( time(), 'daily', 'ayecode_sf_cleanup_temp_files' );
		}
		add_action( 'ayecode_sf_cleanup_temp_files', [ __CLASS__, 'cleanup_temp_files' ] );
	}

	/**
	 * Cron job callback to delete files in the temp directory that are older than 24 hours.
	 */
	public static function cleanup_temp_files() {
		self::define_path_constants();
		$temp_dir = AYECODE_SF_IMPORT_TEMP_DIR;
		if ( ! is_dir( $temp_dir ) ) {
			return;
		}

		$iterator = new \RecursiveDirectoryIterator( $temp_dir, \RecursiveDirectoryIterator::SKIP_DOTS );
		$files = new \RecursiveIteratorIterator( $iterator, \RecursiveIteratorIterator::CHILD_FIRST );

		foreach ( $files as $file ) {
			if ( $file->isFile() && time() - $file->getMTime() >= DAY_IN_SECONDS ) {
				wp_delete_file( $file->getRealPath() );
			} elseif ($file->isDir()) {
				// Check if directory is empty after deleting files
				if (count(scandir($file->getPathname())) == 2) { // Contains only '.' and '..'
					@rmdir($file->getPathname());
				}
			}
		}
	}


	/**
	 * Loads the framework's dependent class files.
	 */
	private function load_dependencies() {
		$base_path = dirname( __FILE__ );
		require_once $base_path . '/Admin_Page.php';
		require_once $base_path . '/Ajax_Handler.php';
		require_once $base_path . '/Tool_Ajax_Handler.php';
		require_once $base_path . '/Field_Renderer.php'; // Kept for static helpers.
		require_once $base_path . '/Field_Manager.php';   // The new decoupled field manager.
		require_once $base_path . '/Extensions_Manager.php';
		require_once $base_path . '/System_Status_Handler.php';
		require_once $base_path . '/Dashboard.php';
		require_once $base_path . '/Setup_Wizard.php';     // Setup Wizard base class.

		// The tools layer. Registration happens in the host plugin, but the classes
		// must exist for the legacy bridge below to resolve a page's product.
		require_once $base_path . '/Tool_Interface.php';
		require_once $base_path . '/Tool_Request.php';
		require_once $base_path . '/Tool_Result.php';
		require_once $base_path . '/Abstract_Tool.php';
		require_once $base_path . '/Tool_Registry.php';
		require_once $base_path . '/Tool_Runner.php';
		require_once $base_path . '/Tool_Rest_Controller.php';
		require_once $base_path . '/Tool_Cli_Command.php';
	}

	/**
	 * Adds the settings page to the WordPress admin menu.
	 */
	public function add_admin_menu() {
		$render_callback = [ $this->admin_page, 'render' ];

		if ( ! empty( $this->get_parent_slug() ) ) {
			$this->screen_id = add_submenu_page(
				$this->get_parent_slug(),
				$this->get_page_title(),
				$this->get_menu_title(),
				$this->get_capability(),
				$this->page_slug,
				$render_callback
			);
		} else {
			$this->screen_id = add_menu_page(
				$this->get_page_title(),
				$this->get_menu_title(),
				$this->get_capability(),
				$this->page_slug,
				$render_callback,
				$this->menu_icon,
				$this->menu_position
			);
		}
	}

	/**
	 * Registers Alpine.js scripts so they can be enqueued by external scripts.
	 * Runs early (priority 5) on admin_enqueue_scripts.
	 *
	 * @param string $hook The current admin page hook.
	 */
	public function register_assets( $hook ) {
		$assets_url = plugin_dir_url( dirname( __FILE__ ) ) . 'assets/';

		// Register Alpine Sort plugin with no dependencies
		wp_register_script( 'alpine-js-sort', $assets_url . 'js/alpine.sort.min.js', [], '3.14.9', true );

		// Register Alpine.js Core with sort plugin dependency
		wp_register_script( 'alpine-js', $assets_url . 'js/alpine.min.js', ['alpine-js-sort'], '3.14.9', true );

		// The chart library for dashboard `chart` widgets. Enqueued only by a page that has one.
		wp_register_script( 'ayecode-chart', $assets_url . 'js/chart.min.js', [], '4.6.3', true );
	}

	/**
	 * Whether any dashboard on this page has a `chart` widget.
	 *
	 * @return bool
	 */
	private function has_chart_widget() {
		$config = $this->get_config_raw();

		foreach ( (array) ( $config['sections'] ?? [] ) as $section ) {
			if ( ! is_array( $section ) || 'dashboard' !== ( $section['type'] ?? '' ) ) {
				continue;
			}

			foreach ( (array) ( $section['widgets'] ?? [] ) as $widget ) {
				if ( is_array( $widget ) && 'chart' === ( $widget['type'] ?? '' ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Enqueues CSS and JavaScript assets for the settings page.
	 * This function is hooked into `admin_enqueue_scripts` and will only
	 * load assets on the correct admin page to maintain performance.
	 *
	 * @param string $hook The current admin page hook.
	 */
	public function enqueue_assets( $hook ) {
		if ( $hook !== $this->screen_id ) {
			return;
		}

		// Enqueue all WordPress and framework scripts from this central method.
		wp_enqueue_media();
		wp_enqueue_script( 'iconpicker' );

		$assets_url = plugin_dir_url( dirname( __FILE__ ) ) . 'assets/';
		// The package version, so a browser fetches the script again after an update.
		$version    = defined( 'WP_AYECODE_SETTINGS_FRAMEWORK_VERSION' ) ? WP_AYECODE_SETTINGS_FRAMEWORK_VERSION : self::VERSION;

		// 1. Enqueue the Alpine Sort plugin FIRST (already registered).
		wp_enqueue_script( 'alpine-js-sort' );

		// 2. Enqueue Alpine.js Core SECOND (already registered with sort dependency).
		wp_enqueue_script( 'alpine-js' );

		// 3. Your main app script depends on the Alpine core being ready. Dashboard
		// widgets read their data through the shared REST client, which Super Duper
		// ships; without it those widgets report that they could not load.
		$dependencies = [ 'alpine-js' ];

		if ( class_exists( '\AyeCode\SuperDuper\Rest\ClientAssets' ) ) {
			\AyeCode\SuperDuper\Rest\ClientAssets::register();
		}

		if ( wp_script_is( 'ayecode-api', 'registered' ) ) {
			$dependencies[] = 'ayecode-api';
		}

		wp_enqueue_script( 'ayecode-settings-framework-admin', $assets_url . 'dist/js/settings.js', $dependencies, $version, true );

		// The chart library is large, so only a page with a chart widget loads it.
		if ( ! ( $this instanceof Setup_Wizard ) && $this->has_chart_widget() ) {
			wp_enqueue_script( 'ayecode-chart' );
		}

		// 4. Add 'defer' to the Alpine scripts. WordPress will respect the dependency order.
		add_filter( 'script_loader_tag', [ $this, 'add_defer_to_alpine_scripts' ], 10, 2 );

		// Determine if this is a wizard instance
		$is_wizard = $this instanceof Setup_Wizard;

		// Prepare localization data
		$localization_object = $is_wizard ? 'ayecodeWizardFramework' : 'ayecodeSettingsFramework';

		if ( $is_wizard ) {
			// Wizard-specific localization
			$wizard_config = $this->get_wizard_config_for_js();
			$localization_data = [
				'steps'            => $wizard_config['steps'] ?? [],
				'wizard_config'    => $wizard_config['wizard_config'] ?? [],
				'is_connected'     => $wizard_config['is_connected'] ?? false,
				'is_member_active' => $wizard_config['is_member_active'] ?? false,
				'is_localhost'     => $wizard_config['is_localhost'] ?? false,
				'ajax_url'         => admin_url( 'admin-ajax.php' ),
				'tool_nonce'       => wp_create_nonce( 'asf_tool_action' ),
				'tool_ajax_action' => 'asf_tool_action_' . $this->page_slug,
				'page_slug'        => $this->page_slug,
				'strings'          => method_exists( $this, 'get_wizard_strings' ) ? $this->get_wizard_strings() : [],
			];
		} else {
			// Standard settings page localization
			$localization_data = [
				'config'         => $this->get_config_with_preloads(),
				'settings'       => $this->get_settings(),
				// Cast so an empty list reaches the JS as an object: an array loses its named keys when copied.
				'image_previews' => (object) $this->get_image_previews(),
				'custom_search_links' => $this->get_custom_search_links(),
				'ajax_url'       => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( 'save_' . $this->option_name ),
				'tool_nonce'     => wp_create_nonce( 'asf_tool_action' ),
				'action'         => 'save_' . $this->option_name, // The base action for save/reset.
				'tool_ajax_action' => 'asf_tool_action_' . $this->page_slug,
				'content_pane_ajax_action' => 'asf_content_pane_' . $this->page_slug,
				'file_upload_ajax_action' => 'asf_temp_file_upload_' . $this->page_slug,
				'file_delete_ajax_action' => 'asf_temp_file_delete_' . $this->page_slug,
				'page_slug'      => $this->page_slug,
				'strings'        => [
					'saving'            => __( 'Saving...', 'ayecode-connect' ),
					'saved'             => __( 'Settings saved successfully!', 'ayecode-connect' ),
					'error'             => __( 'Error saving settings. Please try again.', 'ayecode-connect' ),
					'unsaved_changes'   => __( 'You have unsaved changes', 'ayecode-connect' ),
					'confirm_discard'   => __( 'Are you sure you want to discard your changes?', 'ayecode-connect' ),
					'search_placeholder' => __( 'Quick search...', 'ayecode-connect' ),
					'no_results'        => __( 'No settings found', 'ayecode-connect' ),
					'clear_search'      => __( 'Clear search', 'ayecode-connect' ),
					// Form builder & Alpine app
					'save_failed_navigation_cancelled' => __( 'Save failed. Navigation cancelled.', 'ayecode-connect' ),
					'field_single_use_limit' => __( 'This field is single use only and is already being used.', 'ayecode-connect' ),
					'default_field_cannot_delete' => __( 'This is a default field and cannot be deleted.', 'ayecode-connect' ),
					'nesting_not_enabled' => __( 'Nesting is not enabled for this field.', 'ayecode-connect' ),
					'items_with_children_cannot_nest' => __( 'Items that already have children cannot be nested.', 'ayecode-connect' ),
					'field_required_error' => __( 'Error: The "%s" field is required.', 'ayecode-connect' ),
					'base_template_not_found' => __( 'Error: Base template with id "%s" could not be found.', 'ayecode-connect' ),
					// Extensions
					'failed_fetch_extensions' => __( 'Failed to fetch extensions.', 'ayecode-connect' ),
					'error_fetching_extensions' => __( 'An error occurred while fetching extensions.', 'ayecode-connect' ),
					// Actions
					'starting' => __( 'Starting...', 'ayecode-connect' ),
					'something_went_wrong' => __( 'Something went wrong, please refresh and try again.', 'ayecode-connect' ),
					'processing' => __( 'Processing...', 'ayecode-connect' ),
					'tool_step_failed' => __( 'The server did not complete this step. It has not been retried, in case the work was already done.', 'ayecode-connect' ),
					// Forms & uploads
					'form_saved' => __( 'Form saved!', 'ayecode-connect' ),
					'file_upload_failed' => __( 'File upload failed.', 'ayecode-connect' ),
					'image_default' => __( 'Default', 'ayecode-connect' ),
					// UI feedback
					'copied_to_clipboard' => __( 'Copied to Clipboard', 'ayecode-connect' ),
					// Dashboard
					/* translators: 1: number of finished steps, 2: number of steps. */
					'checklist_progress' => __( '%1$d of %2$d done', 'ayecode-connect' ),
					'widget_load_failed' => __( 'This could not be loaded.', 'ayecode-connect' ),
					'chart_empty'        => __( 'Nothing to show for this period.', 'ayecode-connect' ),
					'chart_other'        => __( 'Other', 'ayecode-connect' ),
				],
			];
		}

		// Tools surface: when this page's product exposes a REST namespace, the JS
		// prefers it and keeps admin-ajax as the fallback transport.
		$localization_data = array_merge( $localization_data, $this->get_tools_rest_localization() );

		// Output settings data with proper type preservation using wp_json_encode
		// Note: We use wp_add_inline_script instead of wp_localize_script because
		// wp_localize_script converts all values to strings, breaking our type normalization
		$json_data = wp_json_encode( $localization_data, JSON_NUMERIC_CHECK );
		wp_add_inline_script(
			'ayecode-settings-framework-admin',
			"window.{$localization_object} = {$json_data};",
			'before'
		);

		wp_add_inline_script(
			'ayecode-settings-framework-admin',
			"document.addEventListener('DOMContentLoaded', function() { document.dispatchEvent(new CustomEvent('ayecode:settings-data-ready')); });",
			'after'
		);
	}

	/**
	 * The REST endpoint for this page's tools, when its product registered one.
	 *
	 * Built from rest_url() so it works on sites with plain permalinks, where the
	 * REST API answers on the ?rest_route= query string instead.
	 *
	 * @return array Empty when the page has no product or the product has no namespace.
	 */
	protected function get_tools_rest_localization() {
		if ( ! class_exists( __NAMESPACE__ . '\\Tool_Registry' ) ) {
			return [];
		}

		$product = Tool_Registry::product_for_page( $this->page_slug );

		if ( '' === $product ) {
			return [];
		}

		$namespace = (string) Tool_Registry::meta_value( $product, 'rest_namespace', '' );

		if ( '' === $namespace ) {
			return [];
		}

		return [
			'tools_rest_url' => rest_url( trailingslashit( trim( $namespace, '/' ) ) . 'tools/' ),
			'rest_nonce'     => wp_create_nonce( 'wp_rest' ),
			'tools_product'  => $product,
		];
	}

	public function get_custom_search_links() { return [];}

	/**
	 * Gets the full settings configuration array, loading it if necessary.
	 * This is the "lazy-load" getter for the config.
	 *
	 * @return array The configuration array.
	 */
	public function get_config_raw() {
		if ( is_null( $this->config ) ) {
			// call_user_func is used to call the abstract method implemented in the child.
			$this->config = call_user_func( [ $this, 'get_config' ] );

			/**
			 * Filters the sections of the settings framework.
			 *
			 * @param array  $sections   The sections array.
			 * @param string $option_name The option name.
			 * @param string $page_slug  The page slug.
			 */
			$this->config['sections'] = apply_filters(
				'ayecode_settings_framework_sections_' . $this->page_slug,
				$this->config['sections'] ?? [],
				$this->option_name,
				$this->page_slug
			);

		}

		return $this->config;
	}

	/**
	 * Retrieves settings from the database.
	 *
	 * @return array Current settings.
	 */
	public function get_settings() {
		$settings = get_option( $this->option_name, [] );
		$settings = $this->fill_missing_defaults( $settings );
		return $this->normalize_setting_types( $settings );
	}

	/**
	 * Installs default settings to the database.
	 * Useful for plugin activation or manual initialization.
	 * Will only install if the option doesn't exist yet.
	 *
	 * @param bool $force If true, overwrites existing settings with defaults. Default false.
	 * @return bool True if defaults were installed, false if option already exists.
	 */
	public function install_defaults( $force = false ) {
		$existing = get_option( $this->option_name, null );

		// Don't overwrite existing settings unless forced
		if ( ! $force && $existing !== null && $existing !== false ) {
			return false;
		}

		$defaults   = $this->field_manager->get_default_settings();
		$normalized = $this->normalize_setting_types( $defaults );
		update_option( $this->option_name, $normalized );

		do_action( 'ayecode_settings_framework_defaults_installed', $normalized, $this->option_name );

		return true;
	}

	/**
	 * Fills in missing settings with their default values.
	 * Only adds keys that don't exist - preserves all existing values.
	 * This does NOT save to database, only merges in memory.
	 *
	 * @param array $settings The current settings array.
	 * @return array Settings with missing defaults filled in.
	 */
	public function fill_missing_defaults( $settings ) {
		$defaults = $this->field_manager->get_default_settings();

		// Only add keys that don't exist in settings
		foreach ( $defaults as $key => $value ) {
			if ( ! isset( $settings[ $key ] ) ) {
				$settings[ $key ] = $value;
			}
		}

		return $settings;
	}

	/**
	 * Saves missing default settings to the database.
	 * Useful for plugin updates when new fields are added.
	 * Only adds keys that don't exist - preserves all existing values.
	 *
	 * @return bool True on success.
	 */
	public function save_missing_defaults() {
		$current    = get_option( $this->option_name, [] );
		$updated    = $this->fill_missing_defaults( $current );
		$normalized = $this->normalize_setting_types( $updated );
		update_option( $this->option_name, $normalized );

		return true;
	}

	/**
	 * Normalizes setting values to ensure type consistency for JavaScript.
	 * Framework standard: toggles/checkboxes use 1/0 (numbers), number fields use actual numbers.
	 *
	 * @param array $settings The settings array to normalize.
	 * @return array The normalized settings array.
	 */
	private function normalize_setting_types( $settings ) {
		$config = $this->get_config_raw();

		// Collect all field definitions
		$all_fields = [];
		foreach ( $config['sections'] as $section ) {
			$this->collect_fields_recursive( $section['fields'] ?? [], $all_fields );
			if ( ! empty( $section['subsections'] ) ) {
				foreach ( $section['subsections'] as $subsection ) {
					$this->collect_fields_recursive( $subsection['fields'] ?? [], $all_fields );
				}
			}
		}

		// Normalize each setting based on field type
		foreach ( $all_fields as $field ) {
			if ( empty( $field['id'] ) || ! isset( $settings[ $field['id'] ] ) ) {
				continue;
			}

			$value = $settings[ $field['id'] ];

			// Number fields: convert to actual numbers
			if ( in_array( $field['type'], [ 'number', 'range' ], true ) ) {
				if ( is_string( $value ) && $value !== '' ) {
					$parsed = floatval( $value );
					$settings[ $field['id'] ] = $parsed;
				} elseif ( $value === '' || is_null( $value ) ) {
					$settings[ $field['id'] ] = isset( $field['default'] ) ? $field['default'] : 0;
				}
				// If already a number, leave it
			}

			// Toggle/checkbox fields: normalize to 1/0 (numbers)
			elseif ( in_array( $field['type'], [ 'toggle', 'checkbox' ], true ) ) {
				if ( $value === '1' || $value === 1 || $value === 'true' || $value === true ) {
					$settings[ $field['id'] ] = 1;
				} else {
					$settings[ $field['id'] ] = 0;
				}
			}
		}

		return $settings;
	}

	/**
	 * Recursively collects field definitions from a fields array.
	 *
	 * @param array $fields The fields array.
	 * @param array $all_fields Reference to the collector array.
	 */
	private function collect_fields_recursive( $fields, &$all_fields ) {
		if ( empty( $fields ) ) {
			return;
		}

		foreach ( $fields as $field ) {
			if ( $field['type'] === 'group' && ! empty( $field['fields'] ) ) {
				$this->collect_fields_recursive( $field['fields'], $all_fields );
			} elseif ( $field['type'] === 'accordion' && ! empty( $field['fields'] ) ) {
				foreach ( $field['fields'] as $panel ) {
					$this->collect_fields_recursive( $panel['fields'] ?? [], $all_fields );
				}
			} elseif ( ! empty( $field['id'] ) ) {
				$all_fields[] = $field;
			}
		}
	}

	/**
	 * Saves settings to the database. It delegates the sanitization
	 * and processing to the Field_Manager.
	 *
	 * @param array $new_settings The raw settings data from the AJAX request.
	 * @return bool True on success, false on failure.
	 */
	public function save_settings( $new_settings ) {
		$current_settings = $this->get_settings();
		$sanitized        = $this->field_manager->sanitize_and_prepare_settings( $new_settings, $current_settings );

		// Normalize types before saving to ensure consistency
		$sanitized = $this->normalize_setting_types( $sanitized );

		$result = update_option( $this->option_name, $sanitized );

		do_action( 'ayecode_settings_framework_saved', $sanitized, $this->option_name );

		return $result;
	}

	/**
	 * Resets all settings to their default values as defined in the config.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function reset_settings() {
		$defaults = $this->field_manager->get_default_settings();
		$defaults = $this->normalize_setting_types( $defaults );
		$result   = update_option( $this->option_name, $defaults );

		do_action( 'ayecode_settings_framework_reset', $defaults, $this->option_name );

		return $result;
	}


	/**
	 * Generic handler for "Tool" actions (Action Buttons, Dashboard Widgets, Extension Actions, etc.).
	 * It verifies the request and routes it to the appropriate handler based on the 'tool_action'.
	 * Priority: Extension Manager -> Internal Tool Handler -> Child Class Hook.
	 * NOTE: Content Pane actions are handled by handle_load_content_pane.
	 */
	public function handle_tool_action() {
		check_ajax_referer( 'asf_tool_action', 'nonce' );
		if ( ! current_user_can( $this->get_capability() ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'ayecode-connect' ) ] );
			wp_die(); // Ensure execution stops
		}

		$tool_action = isset( $_POST['tool_action'] ) ? sanitize_key( wp_unslash( $_POST['tool_action'] ) ) : '';
		if ( empty( $tool_action ) ) {
			wp_send_json_error( [ 'message' => __( 'No tool action specified.', 'ayecode-connect' ) ] );
			wp_die(); // Ensure execution stops
		}

		// --- Registered Tool Router ---
		// A product that has registered this page's tools gets the same code path the
		// REST route and WP-CLI use. Pages with nothing registered fall straight through
		// to the routers below, so an unmigrated host behaves exactly as it always did.
		$this->maybe_run_registered_tool( $tool_action );

		// --- Extension Action Router ---
		$extension_actions = [
//			'get_extension_data',
			'install_and_activate_item',
			'install_wp_org_item',
			'activate_item',
			'deactivate_item',
			'connect_site',
			'get_connect_url'
		];
		if ( in_array( $tool_action, $extension_actions, true ) && isset($this->extensions_manager) ) {
			// The handle_ajax_action method should call wp_send_json_* and wp_die()
			$this->extensions_manager->handle_ajax_action( $tool_action );
			// No need for wp_die() here as the handler should manage it.
			return; // Stop further execution.
		}

		// --- Internal Tool Ajax Handler Router ---
		// For built-in widgets (Stats, System Status Widget Data, RSS) or framework-level tools.
		if ( isset($this->tool_ajax_handler) ) {
			$handler_method = 'handle_' . $tool_action;
			if ( method_exists( $this->tool_ajax_handler, $handler_method ) ) {
				// The specific handler method should call wp_send_json_* and wp_die()
				$this->tool_ajax_handler->$handler_method( $_POST );
				// No need for wp_die() here as the handler should manage it.
				return; // Stop further execution.
			}
		}

		// --- Child Class Hook ---
		// If no framework handler was found, fire the hook for the child class implementation.
		// The child class's hook callback is responsible for sending the JSON response and dying.
		do_action( 'asf_execute_tool_' . $this->page_slug, $tool_action, $_POST );

		// --- Fallback Error ---
		// If we reach this point, no handler sent a response.
		if ( ! headers_sent() ) {
			wp_send_json_error( [ 'message' => __( 'Unknown tool action specified or no handler responded.', 'ayecode-connect' ) ] );
		}
		wp_die(); // Final fallback to ensure script termination
	}

	/**
	 * Runs the action through the tool registry when this page's product owns a tool
	 * of that name, and responds. Returns without output when it does not, leaving the
	 * legacy routers to handle the request.
	 *
	 * Nonce and capability have already been checked by the caller.
	 *
	 * @param string $tool_action The requested tool action.
	 *
	 * @return void
	 */
	protected function maybe_run_registered_tool( $tool_action ) {
		if ( ! class_exists( __NAMESPACE__ . '\\Tool_Registry' ) ) {
			return;
		}

		$product = Tool_Registry::product_for_page( $this->page_slug );

		if ( '' === $product || ! Tool_Registry::has( $product, $tool_action ) ) {
			return;
		}

		$input = [];

		if ( isset( $_POST['input_data'] ) ) {
			$decoded = json_decode( wp_unslash( $_POST['input_data'] ), true );
			$input   = is_array( $decoded ) ? $decoded : [];
		}

		$step   = isset( $_POST['step'] ) ? absint( $_POST['step'] ) : 0;
		$run_id = isset( $_POST['run_id'] ) ? sanitize_text_field( wp_unslash( $_POST['run_id'] ) ) : '';

		$result = Tool_Runner::run( $product, $tool_action, $input, $step, $run_id, 'ui', $this->page_slug );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [
				'message' => $result->get_error_message(),
				'code'    => $result->get_error_code(),
			] );
		}

		if ( ! $result->is_success() ) {
			wp_send_json_error( $result->to_array() );
		}

		wp_send_json_success( $result->to_array() );
	}


	/**
	 * Handles the initial, temporary upload of a file for an import page.
	 */
	public function handle_temp_file_upload() {
		check_ajax_referer( 'asf_tool_action', 'nonce' );
		if ( ! current_user_can( $this->get_capability() ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'ayecode-connect' ) ] );
		}

		if ( empty( $_FILES['import_file'] ) ) {
			wp_send_json_error( [ 'message' => __( 'No file was uploaded.', 'ayecode-connect' ) ] );
		}

		$stored = self::store_temp_upload( $this->page_slug, $_FILES['import_file'] );

		if ( is_wp_error( $stored ) ) {
			wp_send_json_error( [ 'message' => $stored->get_error_message() ] );
		}

		wp_send_json_success( [
			'filename' => $stored['filename'],
			'message'  => $stored['message'],
		] );
	}

	/**
	 * Validates a file and moves it into the page's temporary import directory.
	 *
	 * Shared by the admin uploader, the REST upload route and the CLI --file flag so
	 * every surface writes to the same place under the same rules.
	 *
	 * @param string $page_slug   The page slug the file belongs to.
	 * @param array  $file        A $_FILES style array with 'name' and 'tmp_name'.
	 * @param bool   $is_uploaded True when the file came through an HTTP upload.
	 *
	 * @return array|\WP_Error array{filename:string,path:string,url:string,size:int,mime:string,message:string}
	 */
	public static function store_temp_upload( string $page_slug, array $file, bool $is_uploaded = true ) {
		self::define_path_constants();

		$page_slug = sanitize_key( $page_slug );

		if ( empty( $file['tmp_name'] ) || empty( $file['name'] ) ) {
			return new \WP_Error( 'asf_tool_no_file', __( 'No file was uploaded.', 'ayecode-connect' ), [ 'status' => 400 ] );
		}

		if ( $is_uploaded && ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new \WP_Error( 'asf_tool_bad_upload', __( 'The upload could not be verified.', 'ayecode-connect' ), [ 'status' => 400 ] );
		}

		// Security Check: Validate the file's extension and MIME type against a fixed allowed list.
		$allowed_mimes = [
			'csv'  => 'text/csv',
			'json' => 'application/json',
		];

		// Temporarily allow JSON uploads for this check only, as it's not a default WordPress MIME type.
		$add_json = function ( $mimes ) {
			$mimes['json'] = 'application/json';

			return $mimes;
		};

		add_filter( 'upload_mimes', $add_json );
		$file_info = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], $allowed_mimes );
		remove_filter( 'upload_mimes', $add_json );

		// wp_check_filetype_and_ext returns false for both ext and type if the file type is not allowed.
		if ( false === $file_info['ext'] || false === $file_info['type'] ) {
			return new \WP_Error( 'asf_tool_bad_file_type', __( 'Invalid file type. Only .csv and .json files are allowed.', 'ayecode-connect' ), [ 'status' => 400 ] );
		}

		// Prepare the temporary directory.
		$upload_dir = AYECODE_SF_IMPORT_TEMP_DIR . $page_slug . '/';
		if ( ! file_exists( $upload_dir ) ) {
			wp_mkdir_p( $upload_dir );
		}

		self::protect_temp_dir( AYECODE_SF_IMPORT_TEMP_DIR );
		self::protect_temp_dir( $upload_dir );

		// Use the validated extension from $file_info.
		$file_ext = $file_info['ext'];

		// Add a unique hash to the filename to prevent conflicts and make it non-guessable.
		$file_name    = wp_basename( $file['name'], ".{$file_ext}" );
		$hash         = strtolower( wp_generate_password( 20, false ) );
		$new_filename = sanitize_file_name( "{$file_name}_{$hash}.{$file_ext}" );
		$target_path  = $upload_dir . $new_filename;

		$moved = $is_uploaded ? move_uploaded_file( $file['tmp_name'], $target_path ) : copy( $file['tmp_name'], $target_path );

		if ( ! $moved ) {
			return new \WP_Error( 'asf_tool_move_failed', __( 'Could not move uploaded file.', 'ayecode-connect' ), [ 'status' => 500 ] );
		}

		return [
			'filename' => $new_filename,
			'path'     => $target_path,
			'url'      => AYECODE_SF_IMPORT_TEMP_URL . $page_slug . '/' . $new_filename,
			'size'     => (int) filesize( $target_path ),
			'mime'     => $file_info['type'],
			'message'  => __( 'File uploaded successfully. Ready to import.', 'ayecode-connect' ),
		];
	}


	/**
	 * Keeps an import directory from being read over HTTP. An import file can hold
	 * personal data and sits under uploads until the daily cleanup removes it, so
	 * the directory refuses requests where the server reads .htaccess and has an
	 * index file to stop a listing where it does not. The random part of each file
	 * name is what protects a file on a server that honors neither.
	 *
	 * @param string $dir The directory, with a trailing slash.
	 *
	 * @return void
	 */
	private static function protect_temp_dir( string $dir ): void {
		if ( ! is_dir( $dir ) || ! wp_is_writable( $dir ) ) {
			return;
		}

		$files = [
			'index.php' => "<?php\n// Silence is golden.\n",
			'.htaccess' => "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n",
		];

		foreach ( $files as $name => $contents ) {
			if ( ! file_exists( $dir . $name ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Two small static files; WP_Filesystem may ask for credentials.
				file_put_contents( $dir . $name, $contents );
			}
		}
	}

	/**
	 * Handles the deletion of a single temporary file.
	 */
	public function handle_temp_file_delete() {
		check_ajax_referer( 'asf_tool_action', 'nonce' );
		if ( ! current_user_can( $this->get_capability() ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'ayecode-connect' ) ] );
		}

		$filename = isset($_POST['filename']) ? sanitize_file_name( wp_unslash( $_POST['filename'] ) ) : '';
		if (empty($filename)) {
			wp_send_json_error(  [ 'message' => __( 'No filename provided.', 'ayecode-connect' ) ] );
		}

		$file_path = AYECODE_SF_IMPORT_TEMP_DIR . $this->page_slug . '/' . $filename;

		// Security check: ensure the file is within our temp directory
		if (file_exists($file_path) && strpos(realpath($file_path), realpath(AYECODE_SF_IMPORT_TEMP_DIR . $this->page_slug)) === 0) {
			if (wp_delete_file($file_path)) {
				wp_send_json_success();
			} else {
				wp_send_json_error( [ 'message' => __( 'Could not delete the file.', 'ayecode-connect' ) ] );
			}
		} else {
			wp_send_json_error(  [ 'message' => __( 'Invalid file or file not found.', 'ayecode-connect' ) ]  );
		}
	}

	/**
	 * Generic handler for loading "Custom Content Panes" via AJAX.
	 * Routes known actions (like system status) and provides a hook for others.
	 */
	public function handle_load_content_pane() {
		check_ajax_referer( 'asf_tool_action', 'nonce' ); // Use the same nonce for simplicity
		if ( ! current_user_can( $this->get_capability() ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'ayecode-connect' ) ] );
			wp_die();
		}

		$content_action = isset( $_POST['content_action'] ) ? sanitize_key( wp_unslash( $_POST['content_action'] ) ) : '';
		if ( empty( $content_action ) ) {
			wp_send_json_error( [ 'message' => __( 'No content action specified.', 'ayecode-connect' ) ] );
			wp_die();
		}

		// --- Built-in Content Pane Router ---
		if ( $content_action === 'get_system_status_content' ) {
			// Ensure the handler class exists (it should if loaded in load_dependencies)
			if ( class_exists( __NAMESPACE__ . '\System_Status_Handler' ) ) {
				$status_handler = new System_Status_Handler( $this ); // Pass $this for context if needed
				$html = $status_handler->generate_html();
				wp_send_json_success( [ 'html' => $html ] );
			} else {
				wp_send_json_error( [ 'message' => __( 'System Status Handler class not found.', 'ayecode-connect' ) ] );
			}
			wp_die(); // Execution stops here for this action
		}

		// --- Fallback Hook for Child Class / Other Plugins ---
		// Fire the hook for any other content_action. Callbacks hooked here
		// MUST call wp_send_json_* and wp_die().
		do_action( 'asf_render_content_pane_' . $this->page_slug, $content_action );

		// --- Fallback Error if Hook Didn't Respond ---
		if ( ! headers_sent() ) {
			wp_send_json_error( [ 'message' => __( 'Unknown content action specified or no handler responded.', 'ayecode-connect' ) ] );
		}
		wp_die();
	}

	/**
	 * Default implementation for fetching remote products.
	 * Child classes can override this for custom behavior.
	 * @param string $category The product category/slug to fetch.
	 * @param string $api_url The base URL for the API endpoint.
	 * @return array
	 */
	public function fetch_remote_products( $category, $api_url ) {
		$transient_key = 'ayecode_extensions_v3_' . $this->page_slug . '_' . $category;
		$products = get_transient( $transient_key );

		if ( false === $products ) {
			// v3=1: this framework only runs in v3 products, so the list marks what has no v3 build yet (coming
			// soon) and leaves out themes that will not get one.
			$api_args = [ 'category' => $category, 'number' => 100, 'v3' => 1 ];
			$request_url = add_query_arg( $api_args, $api_url );

			$response = wp_safe_remote_get( esc_url_raw( $request_url ), [ 'timeout' => 15 ] );

			if ( ! is_wp_error( $response ) && wp_remote_retrieve_response_code( $response ) === 200 ) {
				$data = json_decode( wp_remote_retrieve_body( $response ) );
				$products = isset( $data->products ) ? $data->products : [];
				set_transient( $transient_key, $products, DAY_IN_SECONDS );
			} else {
				$products = [];
			}
		}
		return $products;
	}

	/**
	 * Determines the installation/activation status of a given product.
	 * This method is intended to be overridden by the child class if custom logic is needed.
	 *
	 * @param array $product The raw product object from the API.
	 * @param string $type The item type ('plugin' or 'theme').
	 * @return string The status ('active', 'installed', or 'not_installed').
	 */
	public function get_product_status( $product, $type = 'plugin' ) {
		// Delegate to the new manager.
		return $this->extensions_manager->get_status( $product, $type );
	}

	/**
	 * Adds a "Settings" link to the plugin's action links on the plugins page.
	 *
	 * @param array $links Existing links.
	 * @return array Modified links.
	 */
	public function add_settings_link( $links ) {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			admin_url( 'admin.php?page=' . $this->page_slug ),
			__( 'Settings', 'ayecode-connect' )
		);
		array_unshift( $links, $settings_link );

		return $links;
	}

	/**
	 * Adds the 'defer' attribute to the Alpine.js script tags for better performance.
	 *
	 * @param string $tag    The original script tag HTML.
	 * @param string $handle The script's handle.
	 * @return string The modified script tag.
	 */
	public function add_defer_to_alpine_scripts( $tag, $handle ) {
		// Updated to handle both the core and the sort plugin
		if ( 'alpine-js' === $handle || 'alpine-js-sort' === $handle || 'ayecode-chart' === $handle ) {
			return str_replace( ' src', ' defer src', $tag );
		}

		return $tag;
	}

	/**
	 * Pre-processes the config to include content for 'custom_page' sections
	 * that use 'html_content', and adds connection status for extension pages.
	 *
	 * @return array The processed configuration.
	 */
	private function get_config_with_preloads() {
		$config = $this->get_config_raw();
		$has_extension_page = false;

		if ( isset( $config['sections'] ) && is_array( $config['sections'] ) ) {
			foreach ( $config['sections'] as &$section ) {
				// Check if this framework instance uses an extension list page
				if ( isset( $section['type'] ) && $section['type'] === 'extension_list_page' ) {
					$has_extension_page = true; // Mark that we found one

					// Process static items if present (existing logic)
					if ( isset( $section['source'], $section['static_items'] ) && $section['source'] === 'static' ) {
						foreach ( $section['static_items'] as &$item ) {
							$slug_for_status = $item['info']['slug'] ?? '';
							$item_type = $section['api_config']['item_type'] ?? 'plugin'; // Get type from api_config
							$product_array = [ 'info' => [ 'slug' => $slug_for_status ] ];
							$item['status'] = $this->get_product_status( $product_array, $item_type );
							$item['type'] = $item_type;
						}
						unset($item); // Unset reference
					}
				}

				// A dashboard sends only the widgets this user should see.
				if ( isset( $section['type'], $section['widgets'] ) && 'dashboard' === $section['type'] && is_array( $section['widgets'] ) ) {
					$section['widgets'] = Dashboard::prepare_widgets( $section['widgets'], $this->page_slug, (bool) $this->is_member_active() );
				}

				// Existing logic for custom pages
				if ( isset( $section['type'], $section['html_content'] ) && $section['type'] === 'custom_page' ) {
					$section['content_html'] = $section['html_content'];
					unset( $section['html_content'] );
				}
			}
			unset($section); // Unset reference
		}

		// --- Auto-inject connect_banner info if an extension page exists ---
		if ( $has_extension_page ) {
			$is_localhost = $this->is_localhost();
			$is_connected = $this->is_connected();

			// Ensure page_config and connect_banner exist
			if ( ! isset( $config['page_config'] ) ) {
				$config['page_config'] = [];
			}
			if ( ! isset( $config['page_config']['connect_banner'] ) || ! is_array( $config['page_config']['connect_banner'] ) ) {
				$config['page_config']['connect_banner'] = [];
			}

			// Add/Override the flags. Child class settings (like URLs) will be preserved.
			$config['page_config']['connect_banner']['is_localhost'] = $is_localhost;
			$config['page_config']['connect_banner']['is_connected'] = $is_connected;

			// Add a default connect_url if not set by the child class
			if ( ! isset( $config['page_config']['connect_banner']['connect_url'] ) ) {
				$config['page_config']['connect_banner']['connect_url'] = '#'; // Default placeholder handled by JS
			}
			// Add a default learn_more_url if not set by the child class
			if ( ! isset( $config['page_config']['connect_banner']['learn_more_url'] ) ) {
				$config['page_config']['connect_banner']['learn_more_url'] = 'https://wpgeodirectory.com/documentation/article/first-steps/install-ayecode-connect-help-widget/'; // Or a generic AyeCode link
			}
		}

		return $config;
	}

	/**
	 * Generates preview URLs for all 'image' type fields that have a value.
	 *
	 * @return array An associative array of [field_id => preview_url].
	 */
	private function get_image_previews() {
		$settings       = $this->get_settings();
		$all_fields     = $this->field_manager->get_field_map();
		$image_previews = [];

		foreach ( $all_fields as $field_id => $field_config ) {
			if ( isset( $field_config['type'] ) && $field_config['type'] === 'image' && ! empty( $settings[ $field_id ] ) ) {
				$image_id = absint( $settings[ $field_id ] );
				if ( $image_id > 0 ) {
					$preview_url = wp_get_attachment_image_url( $image_id, 'thumbnail' );
					if ( $preview_url ) {
						$image_previews[ $field_id ] = $preview_url;
					}
				}
			}
		}

		return $image_previews;
	}

	/**
	 * Helper function to find the file that instantiated the child class.
	 * Used for the 'plugin_action_links' filter.
	 *
	 * @return string The file path of the calling plugin.
	 */
	private function get_calling_file() {
		$backtrace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS );
		foreach ( $backtrace as $trace ) {
			if ( isset( $trace['file'] ) && strpos( $trace['file'], 'ayecode-connect' ) === false ) {
				return $trace['file'];
			}
		}

		return __FILE__; // Fallback
	}

	/**
	 * Adds this page's screen ID to the list for AyeCode UI components.
	 *
	 * @param array $screen_ids Existing screen IDs.
	 * @return array Modified screen IDs.
	 */
	public function add_aui_screens( $screen_ids ) {
		if ( $this->screen_id ) {
			$screen_ids[] = $this->screen_id;
		}

		return $screen_ids;
	}

	// region Public Getters
	// Provides controlled access to protected properties for other classes.

	public function get_page_slug() {
		return $this->page_slug;
	}

	/**
	 * The page's user-facing labels.
	 *
	 * Child classes override this to declare the header icon, product name, page title and
	 * menu title in one place. It is the only place these belong: PHP cannot evaluate __()
	 * in a property initializer, and this method is not called until 'admin_menu', so the
	 * strings can be translated without the class having to be instantiated late.
	 *
	 * Recognized keys: header_icon, plugin_name, page_title, menu_title. Anything omitted
	 * falls back to the matching property.
	 *
	 * @return array
	 */
	protected function get_labels() {
		return [];
	}

	/**
	 * Resolves a single label, falling back to its property default when not declared.
	 *
	 * @param string $key     The label key.
	 * @param string $default The property value to use when the label is not set.
	 * @return string
	 */
	protected function get_label( $key, $default = '' ) {
		if ( null === $this->labels ) {
			/**
			 * Filters the page's resolved labels.
			 *
			 * Lets one plugin brand every page it registers from a single hook, including
			 * pages registered by its addons, without those pages extending a shared class.
			 *
			 * @param array  $labels    The labels declared by get_labels().
			 * @param string $page_slug The page slug.
			 */
			$this->labels = (array) apply_filters(
				'ayecode_settings_framework_labels',
				(array) $this->get_labels(),
				$this->page_slug
			);
		}

		if ( isset( $this->labels[ $key ] ) && '' !== $this->labels[ $key ] ) {
			return $this->labels[ $key ];
		}

		return $default;
	}

	/**
	 * Label accessors.
	 *
	 * The framework reads the header and the admin menu through these, so a label declared
	 * once in get_labels() reaches both.
	 */
	public function get_plugin_name() {
		return $this->get_label( 'plugin_name', $this->plugin_name );
	}

	public function get_menu_title() {
		return $this->get_label( 'menu_title', $this->menu_title );
	}

	/**
	 * The parent menu slug, or an empty value for a top-level menu.
	 *
	 * Read through an accessor rather than the property so a child class can compute it and
	 * so it can be supplied by the labels filter.
	 *
	 * @return string
	 */
	public function get_parent_slug() {
		return $this->get_label( 'parent_slug', $this->parent_slug );
	}

	/**
	 * The capability required to view this page and to run its AJAX handlers.
	 *
	 * @return string
	 */
	public function get_capability() {
		return $this->get_label( 'capability', $this->capability );
	}

	public function get_header_icon() {
		return $this->get_label( 'header_icon', $this->header_icon );
	}

	/**
	 * Tags allowed in the header icon.
	 *
	 * wp_kses_post() is not usable here: WordPress' post allowlist has no SVG tags, so an
	 * inline SVG icon would be stripped to nothing. This is deliberately narrow - decorative
	 * icon markup only, no links, scripts or interactive elements.
	 *
	 * @return array Allowed tags and attributes for wp_kses().
	 */
	public function get_allowed_header_icon_html() {
		$global_attrs = [
			'class'       => true,
			'id'          => true,
			'style'       => true,
			'title'       => true,
			'role'        => true,
			'aria-hidden' => true,
			'aria-label'  => true,
		];

		$shape_attrs = array_merge( $global_attrs, [
			'fill'             => true,
			'stroke'           => true,
			'stroke-width'     => true,
			'stroke-linecap'   => true,
			'stroke-linejoin'  => true,
			'opacity'          => true,
			'transform'        => true,
		] );

		$allowed = [
			'span'   => $global_attrs,
			'i'      => $global_attrs,
			'em'     => $global_attrs,
			'strong' => $global_attrs,
			'img'    => array_merge( $global_attrs, [
				'src'    => true,
				'alt'    => true,
				'width'  => true,
				'height' => true,
				'loading' => true,
			] ),
			'svg'    => array_merge( $shape_attrs, [
				'xmlns'   => true,
				'viewbox' => true,
				'width'   => true,
				'height'  => true,
				'focusable' => true,
			] ),
			'g'       => $shape_attrs,
			'defs'    => $global_attrs,
			'use'     => array_merge( $shape_attrs, [ 'href' => true, 'xlink:href' => true ] ),
			'title'   => $global_attrs,
			'path'    => array_merge( $shape_attrs, [ 'd' => true ] ),
			'circle'  => array_merge( $shape_attrs, [ 'cx' => true, 'cy' => true, 'r' => true ] ),
			'ellipse' => array_merge( $shape_attrs, [ 'cx' => true, 'cy' => true, 'rx' => true, 'ry' => true ] ),
			'rect'    => array_merge( $shape_attrs, [ 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ] ),
			'line'    => array_merge( $shape_attrs, [ 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ] ),
			'polygon' => array_merge( $shape_attrs, [ 'points' => true ] ),
			'polyline' => array_merge( $shape_attrs, [ 'points' => true ] ),
		];

		/**
		 * Filters the tags allowed in the header icon markup.
		 *
		 * @param array  $allowed   Allowed tags and attributes.
		 * @param string $page_slug The page slug.
		 */
		return apply_filters( 'ayecode_settings_framework_allowed_header_icon_html', $allowed, $this->page_slug );
	}

	public function get_option_name() {
		return $this->option_name;
	}

	public function get_page_title() {
		return $this->get_label( 'page_title', $this->page_title );
	}

	/**
	 * Temporarily adds JSON to the list of allowed MIME types for uploads.
	 *
	 * @param array $mimes Existing MIME types.
	 * @return array Modified MIME types.
	 */
	public function add_json_mime_type( $mimes ) {
		$mimes['json'] = 'application/json';
		return $mimes;
	}

	/**
	 * Checks if the current environment is considered localhost.
	 * @return bool True if localhost, false otherwise.
	 */
	protected function is_localhost() {
//		return false;
		$host = ! empty( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : 'localhost';
		$local_domains = [ '.localhost', '.test', 'localhost','.local' ]; // Common local domains
		foreach ( $local_domains as $domain ) {
			if ( substr( $host, -strlen( $domain ) ) === $domain ) {
				return true;
			}
		}
		// Also check common local IPs
		$local_ips = ['127.0.0.1', '::1'];
		$remote_addr = !empty($_SERVER['REMOTE_ADDR']) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if( in_array( $remote_addr, $local_ips ) ){
			return true;
		}

		return false;
	}

	/**
	 * Checks if the site is connected via AyeCode Connect.
	 * @return bool True if connected, false otherwise.
	 */
	protected function is_connected() {
		return $this->is_site_connected();
	}

	/**
	 * Whether AyeCode Connect is active and the site is registered with it.
	 *
	 * @return bool
	 */
	protected function is_site_connected() {
		if ( class_exists( 'AyeCode_Connect_Settings' ) ) {
			try {
				$settings = \AyeCode_Connect_Settings::instance();
				if ( method_exists( $settings->client, 'is_registered' ) && $settings->client->is_registered() ) {
					return true;
				}
			} catch (\Exception $e) {
				// Handle potential errors if instance() fails
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Only when the site is debugging.
					error_log( 'Error checking AyeCode Connect status: ' . $e->getMessage() );
				}
				return false;
			}
		}
		return false;
	}

	/**
	 * Returns the domain to check for active membership licenses.
	 * Child classes should override this to specify their product domain.
	 *
	 * @return string|null The domain (e.g., 'wpgeodirectory.com') or null if not applicable.
	 */
	protected function get_membership_domain() {
		return null;
	}

	/**
	 * Checks if the user has an active paid membership for a specific domain.
	 * Looks for active license in the 'exup_keys' option.
	 *
	 * @param string|null $domain The domain to check (e.g., 'wpgeodirectory.com').
	 *                            If null, uses get_membership_domain().
	 * @return bool True if an active membership exists, false otherwise.
	 */
	protected function is_member_active( $domain = null ) {
		// Use provided domain or get from child class
		if ( null === $domain ) {
			$domain = $this->get_membership_domain();
		}

		// If no domain specified, return false
		if ( empty( $domain ) ) {
			return false;
		}

		// Get license keys from option
		$keys = get_option( 'exup_keys', [] );

		// Check if domain exists and has active status
		if ( isset( $keys[ $domain ] ) && is_object( $keys[ $domain ] ) ) {
			return isset( $keys[ $domain ]->status ) && 'active' === $keys[ $domain ]->status;
		} elseif ( isset( $keys[ $domain ] ) && is_array( $keys[ $domain ] ) ) {
			return isset( $keys[ $domain ]['status'] ) && 'active' === $keys[ $domain ]['status'];
		}

		return false;
	}
}

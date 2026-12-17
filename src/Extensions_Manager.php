<?php
/**
 * Extensions Manager
 *
 * Handles logic for fetching, checking status, installing, and activating
 * plugins and themes for the extension list pages.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Extensions_Manager {

	/**
	 * @var Settings_Framework
	 */
	private $framework;

	public function __construct( Settings_Framework $framework ) {
		$this->framework = $framework;
	}

	/**
	 * @param $product
	 *
	 * @return string
	 */
	public function get_slug( $product ): string {

		// if it's an object then convert to an array
		if(is_object( $product )){
			$product = json_decode( wp_json_encode( $product ), true );
		}
		// The folder the item installs into: the feed carries it in licensing.edd_slug; info.slug is the shop's own
		// slug (location-manager for geodir_location_manager), only a fallback.
		foreach ( [ $product['licensing']['edd_slug'] ?? '', $product['info']['edd_slug'] ?? '', $product['info']['slug'] ?? '' ] as $slug ) {
			if ( is_string( $slug ) && '' !== $slug ) {
				return sanitize_key( $slug );
			}
		}

		return '';
	}

	/**
	 * The main file of an installed plugin, found by its folder: a plugin's main file is not always named after it
	 * (geodir_advance_search_filters/geodir-advanced-search.php).
	 *
	 * @param string $folder The plugin folder.
	 *
	 * @return string Empty when no plugin is installed in that folder.
	 */
	public function find_plugin_file( string $folder ): string {
		if ( '' === $folder ) {
			return '';
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$found = '';
		foreach ( array_keys( get_plugins() ) as $file ) {
			if ( dirname( $file ) === $folder ) {
				if ( basename( $file ) === $folder . '.php' ) {
					return $file;
				}
				$found = '' === $found ? $file : $found;
			}
		}

		return $found;
	}

	/**
	 * The address of the product's own site (https://wpgeodirectory.com/), from the extensions page's api_url. It is
	 * passed with an install so whatever answers plugins_api for AyeCode items (WP Easy Updates) knows the item is
	 * one of them.
	 *
	 * @return string Empty when the page has no api_url.
	 */
	private function get_update_url(): string {
		$config  = method_exists( $this->framework, 'get_config_raw' ) ? $this->framework->get_config_raw() : [];
		$api_url = isset( $config['page_config']['api_url'] ) && is_string( $config['page_config']['api_url'] ) ? $config['page_config']['api_url'] : '';
		$parts   = $api_url ? wp_parse_url( $api_url ) : false;

		$url = ! empty( $parts['scheme'] ) && ! empty( $parts['host'] ) ? $parts['scheme'] . '://' . $parts['host'] . '/' : '';

		/**
		 * Filters the product site passed with an extension install.
		 *
		 * @param string            $url       The product site, e.g. https://wpgeodirectory.com/.
		 * @param Settings_Framework $framework The page.
		 */
		return (string) apply_filters( 'ayecode_sf_extension_update_url', $url, $this->framework );
	}

	/**
	 * Whether an item from the feed is free.
	 *
	 * @param object $item_data The item.
	 *
	 * @return bool
	 */
	private function is_free_item( $item_data ): bool {
		if ( isset( $item_data->info->source ) && 'wp.org' === $item_data->info->source ) {
			return true;
		}

		$pricing = isset( $item_data->pricing ) ? (array) $item_data->pricing : [];

		if ( isset( $item_data->info->price ) ) {
			$pricing[] = $item_data->info->price;
		}

		foreach ( $pricing as $price ) {
			if ( is_scalar( $price ) && (float) $price > 0 ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Determines the installation/activation status of a given item (plugin or theme).
	 *
	 * @param array $product The product object from the API.
	 * @param string $type    The type of item ('plugin' or 'theme').
	 *
	 * @return string The status: 'active', 'installed', or 'not_installed'.
	 */
	public function get_status( $product, $type = 'plugin' ) {

		$slug = $this->get_slug( $product );


		if ( empty( $slug ) ) {
			return 'not_installed';
		}

		if ( $type === 'theme' ) {
			// maybe remove trailing -theme
			$slug = preg_replace('/-theme$/', '', $slug);

			$theme = wp_get_theme( $slug );
			if ( get_stylesheet() === $slug ) {
				return 'active';
			}
			if ( $theme->exists() ) {
				return 'installed';
			}
		} else {
			// Default to plugin logic
			$main_file = $this->find_plugin_file( $slug );
			if ( '' !== $main_file && is_plugin_active( $main_file ) ) {
				return 'active';
			}
			if ( '' !== $main_file ) {
				return 'installed';
			}
		}

		return 'not_installed';
	}

	/**
	 * Handles all extension-related AJAX actions.
	 *
	 * @param string $action The specific action to perform.
	 */
	public function handle_ajax_action( $action ) {
		$allowed_actions = [
			'install_wp_org_item',
			'activate_item',
			'deactivate_item',
			'install_and_activate_item',
			'install_and_activate_wp_org_item',
			'connect_site',
			'get_connect_url',
			'refresh_membership_status',
		];

		if ( in_array( $action, $allowed_actions, true ) ) {
			$handler_method = 'handle_' . $action;
			if ( method_exists( $this, $handler_method ) ) {
				$this->$handler_method();
			}
		} else {
			wp_send_json_error( [ 'message' => __( 'Unknown extension action.', 'ayecode-connect' ) ] );
		}
	}

	/**
	 * Handles the 'Connect Site' button action.
	 * Ensures 'ayecode-connect' is installed and activated.
	 * The front-end will make a subsequent call to get_connect_url.
	 */
	public function handle_connect_site() {
		if ( ! current_user_can( 'install_plugins' ) || ! current_user_can( 'activate_plugins' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to install and activate plugins.', 'ayecode-connect' ) ] );
		}

		// Define plugin slug and main file
		$plugin_slug = 'ayecode-connect';
		$plugin_main_file = 'ayecode-connect/ayecode-connect.php';

		// Check if the site is already connected
		if ( class_exists( 'AyeCode_Connect_Settings' ) ) {
			$settings = \AyeCode_Connect_Settings::instance();
			if ( method_exists( $settings->client, 'is_registered' ) && $settings->client->is_registered() ) {
				wp_send_json_success( [
					'message' => __( 'Site is already connected.', 'ayecode-connect' ),
					'already_connected' => true, // Add a flag for the frontend
				] );
				return;
			}
		}

		// Check if plugin is already active
		if ( is_plugin_active( $plugin_main_file ) ) {
			// It's active but not registered, so we just send success to proceed to the next step.
			wp_send_json_success( [ 'message' => __( 'AyeCode Connect is active. Proceeding to connect...', 'ayecode-connect' ) ] );
			return;
		}

		// Include upgrader class
		include_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		include_once ABSPATH . 'wp-admin/includes/plugin-install.php';

		// Check if plugin is installed but not active
		$all_plugins = get_plugins();
		if ( isset( $all_plugins[ $plugin_main_file ] ) ) {
			$result = activate_plugin( $plugin_main_file );
			if ( is_wp_error( $result ) ) {
				wp_send_json_error( [ 'message' => $result->get_error_message() ] );
			}
			wp_send_json_success( [ 'message' => __( 'AyeCode Connect activated successfully. Redirecting...', 'ayecode-connect' ) ] );
			return;
		}

		// If we're here, the plugin is not installed. Let's install it.
		$api = plugins_api( 'plugin_information', [ 'slug' => $plugin_slug, 'fields' => [ 'short_description' => false, 'sections' => false ] ] );
		if ( is_wp_error( $api ) ) {
			wp_send_json_error( [ 'message' => $api->get_error_message() ] );
		}

		$skin     = new \WP_Ajax_Upgrader_Skin();
		$upgrader = new \Plugin_Upgrader( $skin );
		$result   = $upgrader->install( $api->download_link );

		if ( is_wp_error( $result ) || is_wp_error( $skin->result ) ) {
			$error_message = is_wp_error( $result ) ? $result->get_error_message() : $skin->result->get_error_message();
			wp_send_json_error( [ 'message' => $error_message ] );
		}

		// Now activate the newly installed plugin
		$result = activate_plugin( $plugin_main_file );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => $result->get_error_message() ] );
		}

		wp_send_json_success( [
			'message' => __( 'AyeCode Connect installed and activated successfully. Redirecting...', 'ayecode-connect' )
		] );
	}


	/**
	 * Gets the connection URL from the now-active AyeCode Connect plugin.
	 */
	public function handle_get_connect_url() {
		if ( ! class_exists( 'AyeCode_Connect_Settings' ) ) {
			wp_send_json_error( [ 'message' => __( 'Could not find AyeCode_Connect_Settings class. Please ensure AyeCode Connect is active.', 'ayecode-connect' ) ] );
		}

		$AyeCode_Connect_Settings = \AyeCode_Connect_Settings::instance();
		$redirect_back_to_url = admin_url( 'admin.php?page=' . $this->framework->get_page_slug() );
		$connect_url = esc_url_raw( $AyeCode_Connect_Settings->client->build_connect_url( $redirect_back_to_url ) );

		wp_send_json_success( [
			'redirect_url' => $connect_url
		] );
	}


	/**
	 * Main handler for installing and activating any item.
	 * It checks the source and delegates to the appropriate method.
	 */
	public function handle_install_and_activate_item() {
		$item_data = isset( $_POST['item_data'] ) ? json_decode( wp_unslash( $_POST['item_data'] ) ) : null;

		if ( ! $item_data || ! isset( $item_data->info ) ) {
			wp_send_json_error( [ 'message' => __( 'Invalid item data provided.', 'ayecode-connect' ) ] );
		}

		// This hook allows other plugins (like a licensing client) to intercept the installation.
		// If a hook returns a WP_Error, we stop and send it back to the user.
		// If it returns `true`, it means the hook handled the installation and we can stop.
		$pre_install_result = apply_filters( 'ayecode_sf_pre_install_extension', null, $item_data );

		if ( is_wp_error( $pre_install_result ) ) {
			wp_send_json_error( [ 'message' => $pre_install_result->get_error_message() ] );
		}

		if ( $pre_install_result === true ) {
			// Another plugin handled the installation and activation. We're done.
			wp_send_json_success( [ 'message' => __( 'Extension activated.', 'ayecode-connect' ) ] );
			return;
		}

		// Every item, free or paid, installs the same way: WordPress is asked where to download it, with the item id
		// and the product site, and whatever answers for AyeCode items (WP Easy Updates, through api.ayecode.io)
		// decides the build and checks the licence. A refusal about the licence opens the purchase guidance.
		$this->handle_install_and_activate_wp_org_item();
	}

	/**
	 * Installs and then immediately activates an item.
	 */
	private function handle_install_and_activate_wp_org_item() {
		$install_result = $this->handle_install_wp_org_item( true );

		if ( ! $install_result['success'] ) {
			if ( ! empty( $install_result['guidance_needed'] ) ) {
				wp_send_json_error( [ 'guidance_needed' => true, 'message' => $install_result['message'] ] );
			}
			/* translators: %s: the error. */
			wp_send_json_error( [ 'message' => sprintf( __( 'Installation failed: %s', 'ayecode-connect' ), $install_result['message'] ) ] );
		}

		$activate_result = $this->handle_activate_item( true );

		if ( ! $activate_result['success'] ) {
			// Even if activation fails, installation succeeded, which is a partial success.
			/* translators: %s: the error. */
			wp_send_json_error( [ 'message' => sprintf( __( 'Activation failed: %s', 'ayecode-connect' ), $activate_result['message'] ) ] );
		}

		wp_send_json_success( [ 'message' => __( 'Item installed and activated successfully.', 'ayecode-connect' ) ] );
	}

	/**
	 * Handles installing a plugin or theme from wordpress.org.
	 * @param bool $return_result If true, returns an array instead of a JSON response.
	 * @return array|void
	 */
	private function handle_install_wp_org_item( $return_result = false ) {
		if ( ! current_user_can( 'install_plugins' ) && ! current_user_can( 'install_themes' ) ) {
			$message = __( 'You do not have permission to install items.', 'ayecode-connect' );
			if ( $return_result ) return [ 'success' => false, 'message' => $message ];
			wp_send_json_error( [ 'message' => $message ] );
		}

		$item_data = isset( $_POST['item_data'] ) ? json_decode( wp_unslash( $_POST['item_data'] ) ) : null;
		$slug = $this->get_slug( $item_data );
		$type = $item_data->type ?? 'plugin';

		if ( empty( $slug ) ) {
			$message = __( 'Item slug not provided.', 'ayecode-connect' );
			if ( $return_result ) return [ 'success' => false, 'message' => $message ];
			wp_send_json_error( [ 'message' => $message ] );
		}

		include_once( ABSPATH . 'wp-admin/includes/class-wp-upgrader.php' );
		include_once( ABSPATH . 'wp-admin/includes/file.php' );
		include_once( ABSPATH . 'wp-admin/includes/plugin-install.php' );
		include_once( ABSPATH . 'wp-admin/includes/theme-install.php' );
		wp_enqueue_style( 'updates' );

		$skin     = new \WP_Ajax_Upgrader_Skin();
		$upgrader = $type === 'theme' ? new \Theme_Upgrader( $skin ) : new \Plugin_Upgrader( $skin );

		$api_func = $type === 'theme' ? 'themes_api' : 'plugins_api';
		$api_args = [ 'slug' => $slug, 'fields' => [ 'short_description' => false, 'sections' => false ] ];

		// An item from the product's feed: say which one it is, so WP Easy Updates can answer for it.
		$item_id    = isset( $item_data->info->id ) ? absint( $item_data->info->id ) : 0;
		$update_url = $this->get_update_url();
		if ( $item_id && '' !== $update_url && ! ( isset( $item_data->info->source ) && 'wp.org' === $item_data->info->source ) ) {
			$api_args['item_id']    = $item_id;
			$api_args['update_url'] = $update_url;
		}

		$api = $api_func( 'theme' === $type ? 'theme_information' : 'plugin_information', $api_args );

		if ( is_wp_error( $api ) ) {
			$message = $api->get_error_message();
			if ( $return_result ) return [ 'success' => false, 'message' => $message ];
			wp_send_json_error( [ 'message' => $message ] );
		}

		// No download: for a paid item that means no licence covers this site, which the purchase guidance explains.
		if ( empty( $api->download_link ) ) {
			$licence  = isset( $api->license ) && is_string( $api->license ) ? $api->license : '';
			$guidance = ! $this->is_free_item( $item_data ) && ! in_array( $licence, [ 'valid', 'free' ], true );
			$message  = $guidance ? __( 'This is a premium extension.', 'ayecode-connect' ) : __( 'No download is available for this item.', 'ayecode-connect' );
			if ( $return_result ) return [ 'success' => false, 'message' => $message, 'guidance_needed' => $guidance ];
			wp_send_json_error( [ 'message' => $message, 'guidance_needed' => $guidance ] );
		}

		$result = $upgrader->install( $api->download_link );

		if ( is_wp_error( $result ) || is_wp_error( $skin->result ) ) {
			$message = is_wp_error( $result ) ? $result->get_error_message() : $skin->result->get_error_message();
			if ( $return_result ) return [ 'success' => false, 'message' => $message ];
			wp_send_json_error( [ 'message' => $message ] );
		}

		if ( $return_result ) return [ 'success' => true ];
		wp_send_json_success( [ 'message' => 'theme' === $type ? __( 'Theme installed successfully.', 'ayecode-connect' ) : __( 'Plugin installed successfully.', 'ayecode-connect' ) ] );
	}

	/**
	 * Handles activating an installed plugin or theme.
	 * @param bool $return_result If true, returns an array instead of a JSON response.
	 * @return array|void
	 */
	public function handle_activate_item( $return_result = false ) {
		$item_data = isset( $_POST['item_data'] ) ? json_decode( wp_unslash( $_POST['item_data'] ) ) : null;
		$slug = $this->get_slug( $item_data );
		$type = $item_data->type ?? 'plugin';

		if ( empty( $slug ) ) {
			$message = __( 'Item slug not provided.', 'ayecode-connect' );
			if ( $return_result ) return [ 'success' => false, 'message' => $message ];
			wp_send_json_error( [ 'message' => $message ] );
		}

		$result = null;
		if ( $type === 'theme' ) {
			if ( ! current_user_can( 'switch_themes' ) ) {
				$message = __( 'You do not have permission to activate themes.', 'ayecode-connect' );
				if ( $return_result ) return [ 'success' => false, 'message' => $message ];
				wp_send_json_error( [ 'message' => $message ] );
			}
			switch_theme( $slug );
		} else {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				$message = __( 'You do not have permission to activate plugins.', 'ayecode-connect' );
				if ( $return_result ) return [ 'success' => false, 'message' => $message ];
				wp_send_json_error( [ 'message' => $message ] );
			}
			$main_file = $this->find_plugin_file( $slug );
			$result    = '' !== $main_file ? activate_plugin( $main_file ) : new \WP_Error( 'asf_plugin_missing', __( 'The plugin could not be found after installing.', 'ayecode-connect' ) );
		}

		if ( is_wp_error( $result ) ) {
			$message = $result->get_error_message();
			if ( $return_result ) return [ 'success' => false, 'message' => $message ];
			wp_send_json_error( [ 'message' => $message ] );
		}

		if ( $return_result ) return [ 'success' => true ];
		wp_send_json_success( [ 'message' => 'theme' === $type ? __( 'Theme activated.', 'ayecode-connect' ) : __( 'Plugin activated.', 'ayecode-connect' ) ] );
	}

	/**
	 * Handles deactivating an active plugin.
	 */
	public function handle_deactivate_item() {
		$item_data = isset( $_POST['item_data'] ) ? json_decode( wp_unslash( $_POST['item_data'] ) ) : null;
		$slug = $this->get_slug( $item_data );
		$type = $item_data->type ?? 'plugin';

		if ( empty( $slug ) ) {
			wp_send_json_error( [ 'message' => __( 'Item slug not provided.', 'ayecode-connect' ) ] );
		}

		if ( $type === 'theme' ) {
			wp_send_json_error( [ 'message' => __( 'Theme deactivation is not supported from this screen.', 'ayecode-connect' ) ] );
		} else {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				wp_send_json_error( [ 'message' => __( 'You do not have permission to deactivate plugins.', 'ayecode-connect' ) ] );
			}
			$main_file = $this->find_plugin_file( $slug );
			if ( '' === $main_file ) {
				wp_send_json_error( [ 'message' => __( 'The plugin could not be found.', 'ayecode-connect' ) ] );
			}
			deactivate_plugins( $main_file );

			wp_send_json_success( [ 'message' => __( 'Plugin deactivated.', 'ayecode-connect' ) ] );
		}
	}

	/**
	 * Handles the 'Refresh Status' button action for membership status.
	 * Checks if AyeCode Connect can refresh the license status.
	 */
	public function handle_refresh_membership_status() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to refresh membership status.', 'ayecode-connect' ) ] );
		}

		// Check if AyeCode Connect is available and can refresh licenses
		if ( class_exists( 'AyeCode_Connect_Helper' ) && method_exists( 'AyeCode_Connect_Helper', 'refresh_licenses' ) ) {
			// Trigger license refresh
			\AyeCode_Connect_Helper::refresh_licenses();

			// Get updated membership status
			$is_member_active = false;
			if ( method_exists( $this->framework, 'is_member_active' ) ) {
				$is_member_active = $this->framework->is_member_active();
			}

			wp_send_json_success( [
				'message'          => __( 'Membership status refreshed successfully!', 'ayecode-connect' ),
				'is_member_active' => $is_member_active,
			] );
		} else {
			wp_send_json_error( [ 'message' => __( 'Unable to refresh membership status. Please try connecting your site first.', 'ayecode-connect' ) ] );
		}
	}
}
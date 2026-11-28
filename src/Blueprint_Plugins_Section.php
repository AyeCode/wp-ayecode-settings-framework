<?php
/**
 * Blueprint Plugins Section
 *
 * Installs and activates the plugins a blueprint asks for, from WordPress.org, and
 * only those the product has said a blueprint may ask for. A blueprint can come from
 * another system, so it is never a way to install an arbitrary plugin.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Blueprint_Plugins_Section extends Abstract_Blueprint_Section {

	protected $key        = 'plugins';
	protected $priority   = 12;
	protected $batch_size = 1;

	/**
	 * An install or a switch takes as long as many small writes.
	 *
	 * @var int
	 */
	protected $weight = 10;

	/**
	 * @inheritdoc
	 */
	public function get_label(): string {
		return __( 'Adding plugins', 'ayecode-connect' );
	}

	/**
	 * @inheritdoc
	 */
	protected function apply_item( Blueprint_Context $context, array $item, int $index ): void {
		$slug = sanitize_key( (string) $item['slug'] );
		$name = sanitize_text_field( (string) ( $item['name'] ?? $slug ) );

		/**
		 * Filters the plugin slugs a blueprint may install or activate.
		 *
		 * @param string[] $slugs   Empty by default: nothing is allowed until the product says so.
		 * @param string   $product The product key.
		 */
		$allowed = (array) apply_filters( 'ayecode_blueprint_allowed_plugins', [], $context->get_product() );

		if ( ! in_array( $slug, $allowed, true ) ) {
			$context->skip( $name, __( 'A blueprint cannot install this plugin.', 'ayecode-connect' ) );
			return;
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$file = $this->find_plugin_file( $slug );

		if ( '' !== $file && is_plugin_active( $file ) ) {
			return;
		}

		if ( ! current_user_can( 'activate_plugins' ) ) {
			$context->skip( $name, __( 'You are not allowed to activate plugins.', 'ayecode-connect' ) );
			return;
		}

		if ( '' === $file ) {
			$installed = $this->install( $slug );

			if ( is_wp_error( $installed ) ) {
				$context->skip( $name, $installed->get_error_message() );
				return;
			}

			$file = $this->find_plugin_file( $slug );
		}

		$activated = '' !== $file ? activate_plugin( $file, '', false, true ) : new \WP_Error( 'asf_blueprint_plugin_missing', __( 'The plugin could not be found after installing.', 'ayecode-connect' ) );

		if ( is_wp_error( $activated ) ) {
			$context->skip( $name, $activated->get_error_message() );
			return;
		}

		$context->record( 'plugin', $file );
	}

	/**
	 * Deactivate a plugin this run activated. It is left installed.
	 *
	 * @inheritdoc
	 */
	public function undo( Blueprint_Context $context, array $record ): void {
		if ( 'plugin' !== ( $record['type'] ?? '' ) ) {
			return;
		}

		if ( ! function_exists( 'deactivate_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		deactivate_plugins( (string) $record['id'], true );
	}

	/**
	 * The main file of an installed plugin, by its folder name.
	 *
	 * @param string $slug The plugin folder.
	 *
	 * @return string Empty when the plugin is not installed.
	 */
	private function find_plugin_file( string $slug ): string {
		wp_cache_delete( 'plugins', 'plugins' );

		foreach ( array_keys( get_plugins() ) as $file ) {
			if ( dirname( $file ) === $slug ) {
				return $file;
			}
		}

		return '';
	}

	/**
	 * Installs a plugin from WordPress.org.
	 *
	 * @param string $slug The plugin slug.
	 *
	 * @return true|\WP_Error
	 */
	private function install( string $slug ) {
		if ( ! current_user_can( 'install_plugins' ) ) {
			return new \WP_Error( 'asf_blueprint_cannot_install', __( 'You are not allowed to install plugins.', 'ayecode-connect' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

		$info = plugins_api(
			'plugin_information',
			[
				'slug'   => $slug,
				'fields' => [ 'sections' => false ],
			]
		);

		if ( is_wp_error( $info ) || empty( $info->download_link ) ) {
			return new \WP_Error( 'asf_blueprint_plugin_not_found', __( 'The plugin is not available on WordPress.org.', 'ayecode-connect' ) );
		}

		$upgrader = new \Plugin_Upgrader( new \WP_Ajax_Upgrader_Skin() );
		$result   = $upgrader->install( $info->download_link );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return true === $result ? true : new \WP_Error( 'asf_blueprint_plugin_install_failed', __( 'The plugin could not be installed.', 'ayecode-connect' ) );
	}
}

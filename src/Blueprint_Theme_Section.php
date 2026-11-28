<?php
/**
 * Blueprint Theme Section
 *
 * Switches to the theme a blueprint asks for, installing it from WordPress.org when
 * it is missing, then hands the blueprint's kit to whatever applies kits. Only themes
 * the product has allowed can be asked for, and undo switches back.
 *
 * Whether the section runs at all is the person's choice: a screen that offers the
 * design as an option leaves `theme` out of the blueprint when it is declined.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Blueprint_Theme_Section extends Abstract_Blueprint_Section {

	protected $key        = 'theme';
	protected $priority   = 14;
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
		return __( 'Applying the design', 'ayecode-connect' );
	}

	/**
	 * The theme is one unit of work.
	 *
	 * @inheritdoc
	 */
	protected function get_items( Blueprint_Context $context ): array {
		$theme = $context->get( 'theme' );

		return is_array( $theme ) && ! empty( $theme['slug'] ) && 'no' !== ( $theme['activate'] ?? '' ) ? [ $theme ] : [];
	}

	/**
	 * @inheritdoc
	 */
	protected function apply_item( Blueprint_Context $context, array $item, int $index ): void {
		$slug = sanitize_key( (string) $item['slug'] );

		/**
		 * Filters the theme slugs a blueprint may install or switch to.
		 *
		 * @param string[] $slugs   Empty by default: nothing is allowed until the product says so.
		 * @param string   $product The product key.
		 */
		$allowed = (array) apply_filters( 'ayecode_blueprint_allowed_themes', [], $context->get_product() );

		if ( ! in_array( $slug, $allowed, true ) ) {
			$context->skip( $slug, __( 'A blueprint cannot switch to this theme.', 'ayecode-connect' ) );
			return;
		}

		$previous = get_stylesheet();

		// A child of the theme counts as already being on it.
		if ( $previous !== $slug && get_template() !== $slug ) {
			if ( ! current_user_can( 'switch_themes' ) ) {
				$context->skip( $slug, __( 'You are not allowed to switch themes.', 'ayecode-connect' ) );
				return;
			}

			if ( ! wp_get_theme( $slug )->exists() ) {
				$installed = $this->install( $slug );

				if ( is_wp_error( $installed ) ) {
					$context->skip( $slug, $installed->get_error_message() );
					return;
				}
			}

			switch_theme( $slug );

			$context->record( 'theme', $previous, [ 'switched_to' => $slug ] );
		}

		if ( ! empty( $item['kit'] ) && is_array( $item['kit'] ) ) {
			/**
			 * Fires when a blueprint's kit should be applied to the active theme.
			 *
			 * @param array             $kit     The blueprint kit: slug, and optionally version and pro.
			 * @param Blueprint_Context $context The run context.
			 */
			do_action( 'ayecode_blueprint_apply_kit', $item['kit'], $context );
		}
	}

	/**
	 * Switch back to the theme that was active before the run, unless the theme has
	 * been changed again since.
	 *
	 * @inheritdoc
	 */
	public function undo( Blueprint_Context $context, array $record ): void {
		if ( 'theme' !== ( $record['type'] ?? '' ) ) {
			return;
		}

		$previous = (string) $record['id'];

		if ( get_stylesheet() === ( $record['extra']['switched_to'] ?? '' ) && wp_get_theme( $previous )->exists() ) {
			switch_theme( $previous );
		}
	}

	/**
	 * Installs a theme from WordPress.org.
	 *
	 * @param string $slug The theme slug.
	 *
	 * @return true|\WP_Error
	 */
	private function install( string $slug ) {
		if ( ! current_user_can( 'install_themes' ) ) {
			return new \WP_Error( 'asf_blueprint_cannot_install', __( 'You are not allowed to install themes.', 'ayecode-connect' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/theme.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

		$info = themes_api(
			'theme_information',
			[
				'slug'   => $slug,
				'fields' => [ 'sections' => false ],
			]
		);

		if ( is_wp_error( $info ) || empty( $info->download_link ) ) {
			return new \WP_Error( 'asf_blueprint_theme_not_found', __( 'The theme is not available on WordPress.org.', 'ayecode-connect' ) );
		}

		$upgrader = new \Theme_Upgrader( new \WP_Ajax_Upgrader_Skin() );
		$result   = $upgrader->install( $info->download_link );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return true === $result ? true : new \WP_Error( 'asf_blueprint_theme_install_failed', __( 'The theme could not be installed.', 'ayecode-connect' ) );
	}
}

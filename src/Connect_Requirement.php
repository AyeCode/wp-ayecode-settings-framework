<?php
/**
 * Connect Requirement
 *
 * During the v3 beta a product's builds come only from api.ayecode.io, and only a
 * site connected with AyeCode Connect (which brings WP Easy Updates) is sent them.
 * A beta product registers here, and until the site is connected every admin
 * screen of that product leads to one page that says how to connect. The
 * frontend is never touched, so a site that loses its connection keeps working
 * for its visitors.
 *
 * !!! BETA ONLY. This must never reach a build on WordPress.org: a plugin there
 * !!! may not lock its own screens behind another service. It switches itself
 * !!! off for a product whose version is not a pre-release (no -alpha, -beta,
 * !!! -rc or -dev), so the first plain 3.x release turns it off by itself. Do not
 * !!! remove that check, and remove this class once v3 has left beta.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Connect_Requirement {

	/**
	 * The page every blocked screen leads to.
	 */
	const PAGE = 'ayecode-connect-required';

	/**
	 * The folder of AyeCode Connect, which is also its WordPress.org slug.
	 */
	const CONNECT_SLUG = 'ayecode-connect';

	/**
	 * Registered products: key => args.
	 *
	 * @var array
	 */
	private static $products = [];

	/**
	 * Whether the hooks are in place.
	 *
	 * @var bool
	 */
	private static $hooked = false;

	/**
	 * Put a product behind the requirement while its version is a pre-release.
	 *
	 * Call it on plugins_loaded or later, from the admin or not (it only acts in
	 * the admin).
	 *
	 * @param string $product The product key, e.g. geodirectory.
	 * @param array  $args {
	 *     @type string          $name       The product's name, as people know it.
	 *     @type string          $version    The product's version. Nothing happens unless it is a pre-release.
	 *     @type string[]        $pages      Admin page slugs (the page= argument) of the product. A slug ending in * matches as a prefix.
	 *     @type string[]|callable $post_types The product's post types, or a callable that returns them when a screen loads.
	 *     @type string[]|callable $taxonomies The product's taxonomies, or a callable that returns them, for the term screens.
	 * }
	 * @return bool Whether the product is now behind the requirement.
	 */
	public static function register( string $product, array $args ): bool {
		$args = wp_parse_args(
			$args,
			[
				'name'       => $product,
				'version'    => '',
				'pages'      => [],
				'post_types' => [],
				'taxonomies' => [],
			]
		);

		if ( ! self::is_prerelease( (string) $args['version'] ) ) {
			return false;
		}

		self::$products[ sanitize_key( $product ) ] = $args;

		if ( ! self::$hooked ) {
			self::$hooked = true;
			add_action( 'admin_menu', [ self::class, 'add_page' ] );
			add_action( 'current_screen', [ self::class, 'maybe_redirect' ] );
			add_filter( 'aui_screen_ids', [ self::class, 'add_aui_screen' ] );
		}

		return true;
	}

	/**
	 * Whether a version is a pre-release, the only time the requirement applies.
	 *
	 * @param string $version The version.
	 * @return bool
	 */
	public static function is_prerelease( string $version ): bool {
		return (bool) preg_match( '/-(alpha|beta|rc|dev)/i', $version );
	}

	/**
	 * Whether the site has what the beta needs: Connect active and connected,
	 * and WP Easy Updates active to take the updates.
	 *
	 * @return bool
	 */
	public static function is_met(): bool {
		/**
		 * Filters whether the site has what the beta needs.
		 *
		 * For development sites, which build the products from source and take
		 * no updates. A site that turns it off gets no beta updates either.
		 *
		 * @param bool $met Whether Connect is connected and WP Easy Updates is active.
		 */
		return (bool) apply_filters( 'ayecode_connect_requirement_met', self::is_connected() && self::updater_active() );
	}

	/**
	 * Whether AyeCode Connect is active and holds this site's API token.
	 *
	 * @return bool
	 */
	public static function is_connected(): bool {
		return function_exists( 'ayecode_connect_has_site_token' ) && ayecode_connect_has_site_token();
	}

	/**
	 * Whether WP Easy Updates is active.
	 *
	 * @return bool
	 */
	public static function updater_active(): bool {
		return defined( 'WP_EASY_UPDATES_VERSION' );
	}

	/**
	 * The products behind the requirement.
	 *
	 * @return array key => args
	 */
	public static function products(): array {
		return self::$products;
	}

	/**
	 * Register the page blocked screens lead to. It has no menu entry.
	 */
	public static function add_page() {
		if ( self::is_met() ) {
			return;
		}

		add_submenu_page( '', __( 'Connect this site', 'ayecode-connect' ), '', 'read', self::PAGE, [ self::class, 'render' ] );
	}

	/**
	 * Send any screen of a registered product to the page, until the site is connected.
	 *
	 * @param \WP_Screen $screen The current screen.
	 */
	public static function maybe_redirect( $screen ) {
		if ( wp_doing_ajax() || self::is_met() || ! $screen instanceof \WP_Screen ) {
			return;
		}

		$product = self::product_for_screen( $screen );

		if ( '' === $product ) {
			return;
		}

		wp_safe_redirect( add_query_arg( [ 'page' => self::PAGE, 'product' => $product ], admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * The registered product a screen belongs to.
	 *
	 * @param \WP_Screen $screen The screen.
	 * @return string The product key, empty when the screen is no product's.
	 */
	private static function product_for_screen( \WP_Screen $screen ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only read to match the screen.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( self::PAGE === $page || self::CONNECT_SLUG === $page ) {
			return '';
		}

		foreach ( self::$products as $key => $args ) {
			if ( '' !== $page && self::page_matches( $page, (array) $args['pages'] ) ) {
				return $key;
			}

			$post_types = is_callable( $args['post_types'] ) ? (array) call_user_func( $args['post_types'] ) : (array) $args['post_types'];

			if ( '' === $page && $screen->post_type && in_array( $screen->post_type, $post_types, true ) ) {
				return $key;
			}

			$taxonomies = is_callable( $args['taxonomies'] ) ? (array) call_user_func( $args['taxonomies'] ) : (array) $args['taxonomies'];

			if ( '' === $page && $screen->taxonomy && in_array( $screen->taxonomy, $taxonomies, true ) ) {
				return $key;
			}
		}

		return '';
	}

	/**
	 * Whether a page slug is one of a product's.
	 *
	 * @param string   $page  The page slug.
	 * @param string[] $slugs The product's slugs; one ending in * is a prefix.
	 * @return bool
	 */
	private static function page_matches( string $page, array $slugs ): bool {
		foreach ( $slugs as $slug ) {
			$slug = (string) $slug;

			if ( '*' === substr( $slug, -1 ) ? 0 === strpos( $page, substr( $slug, 0, -1 ) ) : $page === $slug ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Load AyeCode UI on the page.
	 *
	 * @param array $screen_ids Screen ids.
	 * @return array
	 */
	public static function add_aui_screen( $screen_ids ) {
		$screen_ids   = (array) $screen_ids;
		$screen_ids[] = 'admin_page_' . self::PAGE;

		return $screen_ids;
	}

	/**
	 * What the site still needs, and the one button that does the next part.
	 *
	 * @return array{step:string,text:string,url:string,button:string}
	 */
	private static function next_step(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$connect_file = '';

		foreach ( array_keys( get_plugins() ) as $file ) {
			if ( self::CONNECT_SLUG === dirname( $file ) ) {
				$connect_file = $file;
				break;
			}
		}

		if ( '' === $connect_file ) {
			return [
				'step'   => 'install',
				'text'   => __( 'Install AyeCode Connect, then connect this site to your AyeCode account.', 'ayecode-connect' ),
				'url'    => current_user_can( 'install_plugins' ) ? wp_nonce_url( self_admin_url( 'update.php?action=install-plugin&plugin=' . self::CONNECT_SLUG ), 'install-plugin_' . self::CONNECT_SLUG ) : '',
				'button' => __( 'Install AyeCode Connect', 'ayecode-connect' ),
			];
		}

		if ( ! is_plugin_active( $connect_file ) ) {
			return [
				'step'   => 'activate',
				'text'   => __( 'Activate AyeCode Connect, then connect this site to your AyeCode account.', 'ayecode-connect' ),
				'url'    => current_user_can( 'activate_plugins' ) ? wp_nonce_url( self_admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $connect_file ) ), 'activate-plugin_' . $connect_file ) : '',
				'button' => __( 'Activate AyeCode Connect', 'ayecode-connect' ),
			];
		}

		if ( ! self::is_connected() ) {
			return [
				'step'   => 'connect',
				'text'   => __( 'Connect this site to your AyeCode account. It is free, and it is how the beta reaches this site.', 'ayecode-connect' ),
				'url'    => current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=' . self::CONNECT_SLUG ) : '',
				'button' => __( 'Connect this site', 'ayecode-connect' ),
			];
		}

		return [
			'step'   => 'updater',
			'text'   => __( 'This site is connected, but WP Easy Updates is not active. It is the plugin that installs the beta updates. Install or activate it from the AyeCode Connect screen.', 'ayecode-connect' ),
			'url'    => current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=' . self::CONNECT_SLUG ) : '',
			'button' => __( 'Open AyeCode Connect', 'ayecode-connect' ),
		];
	}

	/**
	 * The page.
	 */
	public static function render() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks the name shown.
		$key  = isset( $_GET['product'] ) ? sanitize_key( wp_unslash( $_GET['product'] ) ) : '';
		$args = isset( self::$products[ $key ] ) ? self::$products[ $key ] : reset( self::$products );
		$name = $args ? (string) $args['name'] : __( 'This plugin', 'ayecode-connect' );
		$next = self::next_step();
		?>
		<div class="wrap bsui">
			<div class="row">
				<div class="col-lg-8 col-xl-6">
				<div class="card mw-100 mt-4 p-0 shadow-sm">
					<div class="card-body p-4">
						<h1 class="h4 mb-3">
							<?php
							/* translators: %s: the product name, e.g. GeoDirectory. */
							echo esc_html( sprintf( __( '%s needs this site connected', 'ayecode-connect' ), $name ) );
							?>
						</h1>
						<p class="mb-3">
							<?php
							/* translators: %s: the product name, e.g. GeoDirectory. */
							echo esc_html( sprintf( __( 'This is a beta of %s. Beta versions and their fixes come only from AyeCode, to sites connected with AyeCode Connect, so its screens stay closed until this site is connected. Your site keeps working for visitors in the meantime.', 'ayecode-connect' ), $name ) );
							?>
						</p>
						<p class="mb-4"><?php echo esc_html( $next['text'] ); ?></p>
						<?php if ( '' !== $next['url'] ) : ?>
							<a class="btn btn-primary" href="<?php echo esc_url( $next['url'] ); ?>"><?php echo esc_html( $next['button'] ); ?></a>
						<?php else : ?>
							<p class="mb-0 text-muted"><?php esc_html_e( 'Ask an administrator of this site to do this.', 'ayecode-connect' ); ?></p>
						<?php endif; ?>
					</div>
				</div>
				</div>
			</div>
		</div>
		<?php
	}
}

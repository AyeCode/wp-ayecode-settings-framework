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
	 * Where the version 3 build of AyeCode Connect comes from during the beta.
	 *
	 * WordPress.org still has Connect 2, which carries the version 2 packages and
	 * cannot run beside a version 3 product, so the WordPress installer is the
	 * wrong source until Connect 3 is released there. This address needs no
	 * login: Connect is free, and it is what gives a site its login.
	 */
	const CONNECT_V3_URL = 'https://api.ayecode.io/v1/download/ayecode-connect';

	/**
	 * The admin-post action behind the install and update button.
	 */
	const INSTALL_ACTION = 'ayecode_connect_requirement_install';

	/**
	 * The start of the name a blocked screen's address is kept under, per user, until the site is connected.
	 */
	const RETURN_KEY = 'ayecode_connect_requirement_return_';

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
			add_action( 'admin_init', [ self::class, 'maybe_resume' ] );
			add_action( 'in_admin_header', [ self::class, 'suppress_admin_notices' ], 1 );
			add_filter( 'aui_screen_ids', [ self::class, 'add_aui_screen' ] );
			add_action( 'admin_post_' . self::INSTALL_ACTION, [ self::class, 'handle_install' ] );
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
	 * Whether the site has what the beta needs: Connect 3 active and connected,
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
		 * @param bool $met Whether Connect 3 is connected and WP Easy Updates is active.
		 */
		return (bool) apply_filters( 'ayecode_connect_requirement_met', self::is_connected() && self::connect_is_v3() && self::updater_active() );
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
	 * Whether the active AyeCode Connect is version 3.
	 *
	 * @return bool
	 */
	public static function connect_is_v3(): bool {
		return defined( 'AYECODE_CONNECT_VERSION' ) && self::is_v3( (string) AYECODE_CONNECT_VERSION );
	}

	/**
	 * Whether a version of AyeCode Connect is version 3 or later, pre-releases included.
	 *
	 * @param string $version The version.
	 * @return bool
	 */
	private static function is_v3( string $version ): bool {
		return version_compare( $version, '3.0.0-dev', '>=' );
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

		self::remember_return();

		wp_safe_redirect( add_query_arg( [ 'page' => self::PAGE, 'product' => $product ], admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Keep the address of the screen that was blocked, so connecting leads back to it.
	 *
	 * A product's first screen is often one it sends a new install to once (a setup wizard), and the connection
	 * ends on the AyeCode Connect screen, so without this the screen asked for is never seen. Only a GET is kept:
	 * a blocked form submission must not be sent again.
	 */
	private static function remember_return() {
		if ( ! isset( $_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'], $_SERVER['HTTP_HOST'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
			return;
		}

		$url = self::admin_return_url( 'http://' . sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) . esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) );

		if ( '' !== $url ) {
			set_transient( self::RETURN_KEY . get_current_user_id(), $url, DAY_IN_SECONDS );
		}
	}

	/**
	 * A URL on this site's admin, in the scheme the admin is served in, or empty for any other URL.
	 *
	 * @param string $url The URL.
	 * @return string
	 */
	private static function admin_return_url( string $url ): string {
		$scheme = is_ssl() ? 'https' : 'http';
		$url    = set_url_scheme( $url, $scheme );

		return 0 === strpos( $url, set_url_scheme( admin_url(), $scheme ) ) ? $url : '';
	}

	/**
	 * Once the site is connected, send the user who was stopped on to the screen they asked for, once.
	 *
	 * It runs on the first admin screen after the requirement is met, which is usually the AyeCode Connect screen
	 * the connection ends on.
	 */
	public static function maybe_resume() {
		if (
			wp_doing_ajax()
			|| wp_doing_cron()
			|| ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			|| ( defined( 'WP_CLI' ) && WP_CLI )
			|| ! isset( $_SERVER['REQUEST_METHOD'] )
			|| 'GET' !== $_SERVER['REQUEST_METHOD']
			|| ( isset( $GLOBALS['pagenow'] ) && 'admin-post.php' === $GLOBALS['pagenow'] )
		) {
			return;
		}

		$key = self::RETURN_KEY . get_current_user_id();
		$url = (string) get_transient( $key );

		if ( '' === $url || ! self::is_met() ) {
			return;
		}

		delete_transient( $key );

		// Someone who connected to import a demo is on the way to the importer, which they asked for after this.
		if ( get_transient( 'ac-demo-import' ) ) {
			return;
		}

		$url = self::admin_return_url( $url );

		if ( '' !== $url ) {
			wp_safe_redirect( $url );
			exit;
		}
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
	 * Keep other plugins' notices off the page.
	 *
	 * The page has one job, getting the site connected, and a notice that points somewhere else (a design kit, a
	 * review request) only leads to another screen that is closed until then. Hooked to in_admin_header, which runs
	 * just before the notice hooks, so they are never printed.
	 */
	public static function suppress_admin_notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only read to match the screen.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( self::PAGE !== $page ) {
			return;
		}

		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		remove_all_actions( 'network_admin_notices' );
		remove_all_actions( 'user_admin_notices' );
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

		list( $connect_file, $connect_version ) = self::installed_connect();

		if ( '' === $connect_file ) {
			return [
				'step'   => 'install',
				'text'   => __( 'Install AyeCode Connect, then connect this site to your AyeCode account.', 'ayecode-connect' ),
				'url'    => self::install_url(),
				'button' => __( 'Install AyeCode Connect', 'ayecode-connect' ),
			];
		}

		if ( ! self::is_v3( $connect_version ) ) {
			return [
				'step'   => 'update',
				'text'   => __( 'This site has an older AyeCode Connect, which cannot run with this beta. Update it to version 3, then connect this site to your AyeCode account.', 'ayecode-connect' ),
				'url'    => self::install_url(),
				'button' => __( 'Update AyeCode Connect', 'ayecode-connect' ),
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
	 * The installed AyeCode Connect: its plugin file and version, both empty when it is not installed.
	 *
	 * @return string[] File, then version.
	 */
	private static function installed_connect(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		foreach ( get_plugins() as $file => $plugin ) {
			if ( self::CONNECT_SLUG === dirname( $file ) ) {
				return [ (string) $file, isset( $plugin['Version'] ) ? (string) $plugin['Version'] : '' ];
			}
		}

		return [ '', '' ];
	}

	/**
	 * The address the install and update button leads to, empty for a user who may not install plugins.
	 *
	 * @return string
	 */
	private static function install_url(): string {
		if ( ! current_user_can( 'install_plugins' ) ) {
			return '';
		}

		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::INSTALL_ACTION ), self::INSTALL_ACTION );
	}

	/**
	 * The name the last failed install is kept under, for the user who tried it.
	 *
	 * @return string
	 */
	private static function error_key(): string {
		return 'ayecode_connect_requirement_error_' . get_current_user_id();
	}

	/**
	 * The install and update button: put the version 3 build of AyeCode Connect on the site, activate it and
	 * open its screen. A failure leads back to the page, which says what went wrong.
	 */
	public static function handle_install() {
		if ( ! current_user_can( 'install_plugins' ) || ! current_user_can( 'activate_plugins' ) ) {
			wp_die( esc_html__( 'You do not have permission to install plugins on this site.', 'ayecode-connect' ), '', [ 'response' => 403 ] );
		}

		check_admin_referer( self::INSTALL_ACTION );

		$result = self::install_connect();

		if ( ! is_wp_error( $result ) ) {
			list( $connect_file ) = self::installed_connect();

			if ( ! is_plugin_active( $connect_file ) ) {
				$result = activate_plugin( $connect_file );
			}
		}

		if ( is_wp_error( $result ) ) {
			// WordPress keeps the reason for a failed download ("Bad Gateway") in the error's data. Other errors
			// keep a list of every file there, which is no use on the page.
			$message = $result->get_error_message();
			$reason  = $result->get_error_data();

			if ( is_string( $reason ) && '' !== $reason && strlen( $reason ) <= 150 ) {
				$message .= ' ' . $reason;
			}

			set_transient( self::error_key(), $message, 5 * MINUTE_IN_SECONDS );
			wp_safe_redirect( add_query_arg( [ 'page' => self::PAGE ], admin_url( 'admin.php' ) ) );
			exit;
		}

		delete_transient( self::error_key() );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::CONNECT_SLUG ) );
		exit;
	}

	/**
	 * Install the version 3 build of AyeCode Connect from AyeCode, over an older copy when there is one.
	 *
	 * It does not activate the plugin. The caller checks the user's capabilities and the nonce.
	 *
	 * @return true|\WP_Error
	 */
	public static function install_connect() {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

		/**
		 * Filters where the version 3 build of AyeCode Connect is downloaded from.
		 *
		 * @param string $url The address of the zip.
		 */
		$url      = (string) apply_filters( 'ayecode_connect_requirement_download_url', self::CONNECT_V3_URL );
		$skin     = new \WP_Ajax_Upgrader_Skin();
		$upgrader = new \Plugin_Upgrader( $skin );
		$result   = $upgrader->install( $url, [ 'overwrite_package' => true ] );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( is_wp_error( $skin->result ) ) {
			return $skin->result;
		}

		if ( $skin->get_errors()->has_errors() ) {
			return $skin->get_errors();
		}

		wp_clean_plugins_cache();

		list( $connect_file, $connect_version ) = self::installed_connect();

		if ( ! $result || '' === $connect_file || ! self::is_v3( $connect_version ) ) {
			return new \WP_Error( 'ayecode_connect_requirement_install', __( 'AyeCode Connect could not be installed. WordPress may not be able to write to the plugins folder.', 'ayecode-connect' ) );
		}

		return true;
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

		// A failed install, shown while the step it belongs to is still the next one.
		$error = in_array( $next['step'], [ 'install', 'update' ], true ) ? (string) get_transient( self::error_key() ) : '';
		delete_transient( self::error_key() );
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
						<?php if ( '' !== $error ) : ?>
							<div class="alert alert-danger mb-3" role="alert">
								<p class="mb-2"><?php echo esc_html( $error ); ?></p>
								<p class="mb-0">
									<?php esc_html_e( 'You can also install it by hand: download the zip, then upload it under Plugins > Add Plugin > Upload Plugin.', 'ayecode-connect' ); ?>
									<a class="alert-link" href="<?php echo esc_url( self::CONNECT_V3_URL ); ?>"><?php esc_html_e( 'Download AyeCode Connect', 'ayecode-connect' ); ?></a>
								</p>
							</div>
						<?php endif; ?>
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

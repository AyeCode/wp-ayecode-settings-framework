<?php
/**
 * Server side of the dashboard section type.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What a dashboard needs that is the same for every product: remembering what a
 * user dismissed, deciding which widgets reach the page, and reading a news feed.
 *
 * A widget's own data comes from the product's REST routes. Nothing here knows
 * what a product counts.
 */
class Dashboard {

	/**
	 * User meta key holding what the user dismissed, as "page/widget" => time.
	 */
	const DISMISSED_META = 'ayecode_dashboard_dismissed';

	/**
	 * The most dismissals kept for one user. The oldest go first.
	 */
	const DISMISSED_LIMIT = 100;

	/**
	 * How long a news feed is kept before it is read again.
	 */
	const NEWS_TTL = 12 * HOUR_IN_SECONDS;

	/**
	 * Registers the route a dismiss button calls.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			'ayecode/v3',
			'/dashboard/dismissals',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ __CLASS__, 'create_dismissal' ],
				'permission_callback' => [ __CLASS__, 'dismissal_permission' ],
				'args'                => [
					'page'   => [
						'description'       => __( 'The slug of the admin page the widget is on.', 'ayecode-connect' ),
						'type'              => 'string',
						'required'          => true,
						'minLength'         => 1,
						'sanitize_callback' => 'sanitize_key',
						'validate_callback' => 'rest_validate_request_arg',
					],
					'widget' => [
						'description'       => __( 'The id of the widget to dismiss.', 'ayecode-connect' ),
						'type'              => 'string',
						'required'          => true,
						'minLength'         => 1,
						'sanitize_callback' => 'sanitize_key',
						'validate_callback' => 'rest_validate_request_arg',
					],
				],
			]
		);
	}

	/**
	 * A dismissal is the user's own preference, so any user who can reach the
	 * admin may store one.
	 *
	 * @return bool
	 */
	public static function dismissal_permission() {
		return current_user_can( 'read' );
	}

	/**
	 * Stores a dismissal for the current user.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function create_dismissal( $request ) {
		$page   = (string) $request['page'];
		$widget = (string) $request['widget'];

		if ( '' === $page || '' === $widget ) {
			return new \WP_Error(
				'ayecode_dashboard_invalid_widget',
				__( 'A page and a widget are required.', 'ayecode-connect' ),
				[ 'status' => 400 ]
			);
		}

		$user_id   = get_current_user_id();
		$dismissed = self::get_dismissed( $user_id );
		$time      = time();

		$dismissed[ $page . '/' . $widget ] = $time;

		// Newest last, so trimming from the front drops the oldest.
		asort( $dismissed );
		if ( count( $dismissed ) > self::DISMISSED_LIMIT ) {
			$dismissed = array_slice( $dismissed, - self::DISMISSED_LIMIT, null, true );
		}

		update_user_meta( $user_id, self::DISMISSED_META, $dismissed );

		return rest_ensure_response(
			[
				'page'   => $page,
				'widget' => $widget,
				'time'   => $time,
			]
		);
	}

	/**
	 * What a user has dismissed.
	 *
	 * @param int $user_id The user.
	 * @return array<string,int> "page/widget" => time of dismissal.
	 */
	public static function get_dismissed( $user_id ) {
		$dismissed = get_user_meta( (int) $user_id, self::DISMISSED_META, true );

		if ( ! is_array( $dismissed ) ) {
			return [];
		}

		return array_filter( array_map( 'intval', $dismissed ) );
	}

	/**
	 * Whether a widget is dismissed for a user right now.
	 *
	 * `dismiss_days` on the widget is how long a dismissal lasts; without it, or
	 * with 0, a dismissal is for good.
	 *
	 * @param array  $widget    The widget definition.
	 * @param string $page_slug The page the widget is on.
	 * @param array  $dismissed The user's dismissals, from get_dismissed().
	 * @return bool
	 */
	public static function is_dismissed( array $widget, $page_slug, array $dismissed ) {
		$key = sanitize_key( $page_slug ) . '/' . sanitize_key( $widget['id'] ?? '' );

		if ( empty( $dismissed[ $key ] ) ) {
			return false;
		}

		$days = isset( $widget['dismiss_days'] ) ? (int) $widget['dismiss_days'] : 0;

		if ( $days <= 0 ) {
			return true;
		}

		return ( $dismissed[ $key ] + ( $days * DAY_IN_SECONDS ) ) > time();
	}

	/**
	 * Decides which widgets reach the page, and marks the ones the user dismissed.
	 *
	 * A promo that is dismissed, or that a member should not see, is removed here
	 * so its markup and copy are never sent. Any other dismissed widget stays in
	 * the list with `dismissed` set: another widget may wait on it (`show_after`).
	 *
	 * @param array  $widgets   The widget definitions of one dashboard section.
	 * @param string $page_slug The page the section is on.
	 * @param bool   $is_member Whether the site has an active membership.
	 * @return array The widgets to send to the page.
	 */
	public static function prepare_widgets( array $widgets, $page_slug, $is_member ) {
		$dismissed = self::get_dismissed( get_current_user_id() );
		$prepared  = [];

		foreach ( $widgets as $widget ) {
			if ( ! is_array( $widget ) || empty( $widget['id'] ) ) {
				continue;
			}

			$is_dismissed = self::is_dismissed( $widget, $page_slug, $dismissed );
			$is_promo     = isset( $widget['type'] ) && 'promo' === $widget['type'];

			if ( $is_promo && ( $is_dismissed || ( ! empty( $widget['hide_if_member'] ) && $is_member ) ) ) {
				continue;
			}

			$widget['dismissed'] = $is_dismissed;
			$prepared[]          = $widget;
		}

		return $prepared;
	}

	/**
	 * The newest items of a feed, for a `news` widget.
	 *
	 * A product calls this from its own REST route with a feed address it chose:
	 * the address must never come from the request. The answer is cached, and a
	 * failed read is cached too (for an hour), so a feed that is down is not
	 * asked again on every page view.
	 *
	 * @param string $feed_url The feed to read.
	 * @param int    $limit    How many items to return, 1 to 10.
	 * @return array<int,array{title:string,url:string,date:string,image:string,image_full:string}> Empty when the feed could not be read.
	 */
	public static function get_news_items( $feed_url, $limit = 3 ) {
		$feed_url = esc_url_raw( (string) $feed_url );
		$limit    = max( 1, min( 10, (int) $limit ) );

		if ( '' === $feed_url ) {
			return [];
		}

		$cache_key = 'ayecode_dash_news_' . md5( $feed_url . '|' . $limit );
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		include_once ABSPATH . WPINC . '/feed.php';

		$feed  = fetch_feed( $feed_url );
		$items = [];

		if ( ! is_wp_error( $feed ) ) {
			foreach ( $feed->get_items( 0, $feed->get_item_quantity( $limit ) ) as $item ) {
				$url = esc_url_raw( (string) $item->get_permalink() );

				if ( '' === $url ) {
					continue;
				}

				$image = self::get_item_image( $item );

				$items[] = [
					'title'      => wp_strip_all_tags( html_entity_decode( (string) $item->get_title(), ENT_QUOTES, 'UTF-8' ) ),
					'url'        => $url,
					'date'       => (string) $item->get_date( 'c' ),
					'image'      => self::get_thumbnail_url( $image ),
					'image_full' => $image,
				];
			}
		}

		set_transient( $cache_key, $items, $items ? self::NEWS_TTL : HOUR_IN_SECONDS );

		return $items;
	}

	/**
	 * The picture of a feed item: its thumbnail, or the first image in its content.
	 *
	 * @param \SimplePie\Item|\SimplePie_Item $item The feed item.
	 * @return string The image address, or '' when the item has none.
	 */
	private static function get_item_image( $item ) {
		$thumbnail = $item->get_thumbnail();

		if ( ! empty( $thumbnail['url'] ) ) {
			return esc_url_raw( (string) $thumbnail['url'] );
		}

		$enclosure = $item->get_enclosure();

		if ( $enclosure && 0 === strpos( (string) $enclosure->get_type(), 'image/' ) && $enclosure->get_link() ) {
			return esc_url_raw( (string) $enclosure->get_link() );
		}

		if ( preg_match( '/<img[^>]+src=[\'"]([^\'"]+)[\'"]/i', (string) $item->get_content(), $matches ) ) {
			return esc_url_raw( html_entity_decode( $matches[1], ENT_QUOTES, 'UTF-8' ) );
		}

		return '';
	}

	/**
	 * The small square version of an image on a WordPress site.
	 *
	 * A guess from the way WordPress names its sizes: the card falls back to the
	 * full image (`image_full`) when this one does not load.
	 *
	 * @param string $image_url The full image address.
	 * @return string
	 */
	private static function get_thumbnail_url( $image_url ) {
		if ( '' === $image_url || ! preg_match( '/^(.*?)(?:-\d+x\d+)?\.(jpe?g|png|gif|webp)$/i', $image_url, $matches ) ) {
			return $image_url;
		}

		return $matches[1] . '-150x150.' . $matches[2];
	}
}

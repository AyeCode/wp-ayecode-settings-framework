<?php
/**
 * Blueprint Exporter
 *
 * Writes a blueprint from the site it runs on. This class builds the generic parts,
 * the title and front page, the extra pages, the blog posts and the navigation menus,
 * and asks each product and builder for its own part through a filter. The result is
 * checked against the schema before it is handed back, so an export that returns is
 * one that applies.
 *
 * Page content is never exported: it belongs to the design. Neither is anything that
 * is the site owner's own, such as permalinks or the time zone. Blog post content is
 * exported, since nothing else carries it.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Blueprint_Exporter {

	/**
	 * The most menus one blueprint holds, and the most items at one level of a
	 * menu, as the schema caps them.
	 */
	const MAX_MENUS      = 5;
	const MAX_MENU_ITEMS = 30;

	/**
	 * The most blog posts one blueprint holds, and the longest post content, as
	 * the schema caps them.
	 */
	const MAX_POSTS        = 20;
	const MAX_POST_CONTENT = 100000;

	/**
	 * The posts per page count of a new WordPress site. A site still on it
	 * exports no count.
	 */
	const DEFAULT_POSTS_PER_PAGE = 10;

	/**
	 * Top-level keys the framework knows, in the order they are written. Product
	 * keys follow in alphabetical order, so the file is the same every time.
	 */
	const KEY_ORDER = [ '$schema', 'version', 'meta', 'requires', 'site', 'plugins', 'theme', 'design', 'users', 'pages', 'posts', 'menus' ];

	/**
	 * Exports this site as a blueprint. Checks no capability: the caller does.
	 *
	 * @param string $product The product key, for example 'geodirectory'.
	 * @param array  $args    {
	 *     @type string|string[] $include  Top-level keys to export. Empty for everything.
	 *     @type int             $listings Most sample items per type a product exports. Default 200.
	 *     @type int             $posts    Most blog posts exported, newest first. Default and most 20.
	 *                                     0 exports none.
	 *     @type bool            $reviews  False asks products to leave reviews out. Default true.
	 *     @type string          $media    'urls' (default) or 'tokens'. With tokens, a file in this
	 *                                     site's uploads is written as file:./media/<name>.
	 * }
	 *
	 * @return array|\WP_Error {
	 *     @type array                $blueprint The blueprint.
	 *     @type array<string,string> $media     Token name to the absolute path of the source file.
	 *     @type string[]             $notes     What was left out or is worth a look.
	 * }
	 */
	public static function export( string $product, array $args = [] ) {
		if ( ! Blueprint_Registry::is_enabled( $product ) ) {
			return new \WP_Error( 'asf_blueprint_not_enabled', __( 'Blueprints are not enabled for this product.', 'ayecode-connect' ), [ 'status' => 404 ] );
		}

		$export = new Blueprint_Export( $product, $args );

		$blueprint = [
			'version' => 1,
			'meta'    => [
				'name'      => self::clip( (string) get_option( 'blogname' ), 120, __( 'Exported site', 'ayecode-connect' ) ),
				'source'    => 'export',
				'generator' => 'blueprint_export/' . ( defined( 'WP_AYECODE_SETTINGS_FRAMEWORK_VERSION' ) ? WP_AYECODE_SETTINGS_FRAMEWORK_VERSION : '0' ),
			],
		];

		// Pages come before the site options, which point at them by ref.
		$pages = $export->wants( 'pages' ) ? self::pages( $export ) : [];

		if ( $export->wants( 'site' ) ) {
			$blueprint['site'] = self::site( $export );
		}

		if ( $pages ) {
			$blueprint['pages'] = $pages;
		}

		$posts = $export->wants( 'posts' ) ? self::posts( $export ) : [];

		if ( $posts ) {
			$blueprint['posts'] = $posts;
		}

		/**
		 * Filters a blueprint being exported. Each product and builder adds its own
		 * top-level key here, and returns the blueprint untouched when
		 * `$export->wants()` says its key was not asked for.
		 *
		 * Menus are built after this, so menu items can point at refs made here.
		 *
		 * @param array            $blueprint The blueprint so far.
		 * @param Blueprint_Export $export    The export in progress.
		 * @param string           $product   The product key the export runs under.
		 */
		$filtered  = apply_filters( 'ayecode_blueprint_export', $blueprint, $export, $product );
		$blueprint = is_array( $filtered ) ? $filtered : $blueprint;

		if ( $export->wants( 'menus' ) ) {
			$menus = self::menus( $export );

			if ( $menus ) {
				$blueprint['menus'] = $menus;
			}
		}

		$blueprint = self::order( $blueprint, $export );

		// Checked with the tokens swapped for an address, since a token is not one.
		// What fails here would fail on the site it is applied to.
		$valid = Blueprint_Schema::validate( self::swap_tokens( $blueprint ), $product );

		if ( is_wp_error( $valid ) ) {
			return new \WP_Error(
				'asf_blueprint_export_invalid',
				/* translators: %s: what the schema check reported. */
				sprintf( __( 'The export does not make a valid blueprint: %s', 'ayecode-connect' ), $valid->get_error_message() ),
				[ 'status' => 500 ]
			);
		}

		return [
			'blueprint' => $blueprint,
			'media'     => $export->get_media(),
			'notes'     => $export->get_notes(),
		];
	}

	/**
	 * The site's title and tagline, its front and posts pages as refs, and the
	 * number of posts on a page when it is not the WordPress default.
	 *
	 * Nothing else from Settings is exported: permalinks, the time zone, date
	 * formats and search engine visibility are the site owner's own. The posts
	 * per page count is the exception because it belongs to the layout: an
	 * archive in 3 columns needs a page size that fills its last row.
	 *
	 * @param Blueprint_Export $export The export.
	 *
	 * @return array
	 */
	private static function site( Blueprint_Export $export ): array {
		$site    = [ 'title' => self::clip( (string) get_option( 'blogname' ), 120 ) ];
		$tagline = self::clip( (string) get_option( 'blogdescription' ), 200 );
		$options = [];

		if ( '' !== $tagline ) {
			$site['tagline'] = $tagline;
		}

		if ( 'page' === get_option( 'show_on_front' ) ) {
			foreach ( [
				'front_page' => 'page_on_front',
				'posts_page' => 'page_for_posts',
			] as $key => $name ) {
				$page_id = (int) get_option( $name );

				if ( ! $page_id ) {
					continue;
				}

				$ref = $export->get_ref( 'page', $page_id );

				if ( null !== $ref ) {
					$options[ $key ] = $ref;
					continue;
				}

				$export->note(
					sprintf(
						/* translators: 1: front_page or posts_page, 2: page title. */
						__( 'site.options.%1$s was left out: the page "%2$s" is not among the exported pages.', 'ayecode-connect' ),
						$key,
						get_the_title( $page_id )
					)
				);
			}
		}

		// Only a count someone chose. Writing the default as well would put 10
		// over the owner's own setting on every site the blueprint is applied to.
		$per_page = (int) get_option( 'posts_per_page' );

		if ( $per_page >= 1 && self::DEFAULT_POSTS_PER_PAGE !== $per_page ) {
			$options['posts_per_page'] = $per_page;
		}

		// Never an empty list: it has to read as an object, or be absent.
		if ( $options ) {
			$site['options'] = $options;
		}

		return $site;
	}

	/**
	 * The extra pages, as ref, title and slug. Never their content.
	 *
	 * @param Blueprint_Export $export The export.
	 *
	 * @return array
	 */
	private static function pages( Blueprint_Export $export ): array {
		$items = [];

		foreach ( $export->get_pages() as $page ) {
			$item = [
				'ref'   => $export->ref( 'page', (string) $page->post_name, (int) $page->ID ),
				'title' => (string) $page->post_title,
				'slug'  => (string) $page->post_name,
			];

			/**
			 * Filters one exported page. A builder adds `design_page` when the page
			 * is a page of the active design, which is where its content lives.
			 *
			 * @param array            $item   The page item: ref, title, slug.
			 * @param \WP_Post         $page   The page.
			 * @param Blueprint_Export $export The export in progress.
			 */
			$filtered = apply_filters( 'ayecode_blueprint_export_page', $item, $page, $export );
			$item     = is_array( $filtered ) && ! empty( $filtered['ref'] ) ? $filtered : $item;

			if ( empty( $item['design_page'] ) ) {
				/* translators: %s: page title. */
				$export->note( sprintf( __( 'Page "%s" is not a page of the design, so only its title was exported.', 'ayecode-connect' ), $page->post_title ) );
			}

			if ( $page->post_parent ) {
				/* translators: %s: page title. */
				$export->note( sprintf( __( 'Page "%s" sits under another page. A blueprint has no page tree, so it is exported as a top-level page.', 'ayecode-connect' ), $page->post_title ) );
			}

			$items[] = $item;
		}

		return $items;
	}

	/**
	 * The published blog posts, newest first, as the posts section applies them:
	 * title, slug, content, excerpt, date, category and tag names, and the
	 * featured image by its address (or a media token).
	 *
	 * @param Blueprint_Export $export The export.
	 *
	 * @return array
	 */
	private static function posts( Blueprint_Export $export ): array {
		$limit = min( self::MAX_POSTS, max( 0, (int) $export->get_arg( 'posts', self::MAX_POSTS ) ) );

		if ( ! $limit ) {
			return [];
		}

		$found = get_posts(
			[
				'post_type'        => 'post',
				'post_status'      => 'publish',
				'orderby'          => [
					'date' => 'DESC',
					'ID'   => 'DESC',
				],
				'posts_per_page'   => $limit + 1,
				'has_password'     => false,
				'suppress_filters' => true,
			]
		);

		if ( count( $found ) > $limit ) {
			array_pop( $found );
			/* translators: %d: how many posts were exported. */
			$export->note( sprintf( __( 'Only the newest %d blog posts were exported.', 'ayecode-connect' ), $limit ) );
		}

		$default = (int) get_option( 'default_category' );
		$uploads = wp_get_upload_dir();
		$base    = (string) preg_replace( '#^https?:#i', '', (string) ( $uploads['baseurl'] ?? '' ) );
		$items   = [];

		foreach ( $found as $post ) {
			$content = (string) $post->post_content;
			$title   = self::clip( (string) $post->post_title, 200 );

			if ( '' === $title || strlen( $content ) > self::MAX_POST_CONTENT ) {
				/* translators: %s: post title or id. */
				$export->note( sprintf( __( 'Blog post "%s" was left out: it has no title, or more content than a blueprint holds.', 'ayecode-connect' ), '' !== $title ? $title : '#' . (int) $post->ID ) );
				continue;
			}

			// Files inside the content keep this site's address. A blueprint
			// carries only the featured image.
			if ( '' !== $base && false !== strpos( $content, $base ) ) {
				/* translators: %s: post title. */
				$export->note( sprintf( __( 'Blog post "%s" shows files from this site in its content. They keep this site\'s address.', 'ayecode-connect' ), $title ) );
			}

			$item = [
				'title'   => $title,
				'slug'    => (string) $post->post_name,
				'content' => $content,
			];

			$excerpt = trim( (string) $post->post_excerpt );

			if ( '' !== $excerpt ) {
				$item['excerpt'] = self::clip( $excerpt, 1000 );
			}

			$item['date'] = (string) $post->post_date;

			// The default category is left out: every site has one, under its own
			// name, and a post with no category is filed there anyway.
			$categories = array_filter(
				(array) get_the_category( $post->ID ),
				static function ( $term ) use ( $default ) {
					return (int) $term->term_id !== $default;
				}
			);

			if ( $categories ) {
				$item['categories'] = array_slice( self::term_names( $categories ), 0, 5 );
			}

			$tags = get_the_tags( $post->ID );

			if ( is_array( $tags ) && $tags ) {
				$item['tags'] = array_slice( self::term_names( $tags ), 0, 10 );
			}

			$thumbnail = (int) get_post_thumbnail_id( $post );
			$url       = $thumbnail ? (string) wp_get_attachment_image_url( $thumbnail, 'full' ) : '';

			if ( '' !== $url ) {
				$image = [ 'url' => $export->media( $url ) ];
				$alt   = self::clip( (string) get_post_meta( $thumbnail, '_wp_attachment_image_alt', true ), 200 );

				if ( '' !== $alt ) {
					$image['alt'] = $alt;
				}

				$item['image'] = $image;
			}

			$items[] = $item;
		}

		return $items;
	}

	/**
	 * Term names as plain text, sorted, so the file is the same every time.
	 *
	 * @param \WP_Term[] $terms The terms.
	 *
	 * @return string[]
	 */
	private static function term_names( array $terms ): array {
		$names = [];

		foreach ( $terms as $term ) {
			$name = self::clip( (string) $term->name, 100 );

			if ( '' !== $name ) {
				$names[] = $name;
			}
		}

		sort( $names );

		return $names;
	}

	/**
	 * The classic navigation menus. Block themes that keep their navigation in
	 * template parts have none, and then nothing is exported.
	 *
	 * @param Blueprint_Export $export The export.
	 *
	 * @return array
	 */
	private static function menus( Blueprint_Export $export ): array {
		$menus = wp_get_nav_menus(
			[
				'orderby' => 'term_id',
				'order'   => 'ASC',
			]
		);

		if ( ! is_array( $menus ) || ! $menus ) {
			return [];
		}

		// Menu id to the theme location it sits in. Sorted, so a menu placed in
		// two locations reports the same one every time.
		$locations = (array) get_nav_menu_locations();
		ksort( $locations );
		$placed = [];

		foreach ( $locations as $location => $menu_id ) {
			if ( $menu_id && ! isset( $placed[ (int) $menu_id ] ) ) {
				$placed[ (int) $menu_id ] = (string) $location;
			}
		}

		$out = [];

		foreach ( $menus as $menu ) {
			if ( count( $out ) >= self::MAX_MENUS ) {
				/* translators: 1: menu name, 2: how many menus a blueprint holds. */
				$export->note( sprintf( __( 'Menu "%1$s" was left out: a blueprint holds %2$d menus.', 'ayecode-connect' ), $menu->name, self::MAX_MENUS ) );
				continue;
			}

			$posts    = wp_get_nav_menu_items( $menu->term_id, [ 'post_status' => 'publish' ] );
			$children = [];

			foreach ( is_array( $posts ) ? $posts : [] as $post ) {
				$children[ (int) $post->menu_item_parent ][] = $post;
			}

			$items = self::menu_items( $export, $children, 0, 1, (string) $menu->name );

			if ( ! $items ) {
				/* translators: %s: menu name. */
				$export->note( sprintf( __( 'Menu "%s" was left out: it has no items a blueprint can hold.', 'ayecode-connect' ), $menu->name ) );
				continue;
			}

			$entry = [ 'name' => (string) $menu->name ];

			if ( isset( $placed[ (int) $menu->term_id ] ) ) {
				$entry['location'] = $placed[ (int) $menu->term_id ];
			}

			$entry['items'] = $items;
			$out[]          = $entry;
		}

		return $out;
	}

	/**
	 * One level of a menu, then the levels under it.
	 *
	 * @param Blueprint_Export $export    The export.
	 * @param array            $children  Menu item posts by the id of their parent item.
	 * @param int              $parent_id The parent item, 0 at the top.
	 * @param int              $depth     The current depth, 1 at the top.
	 * @param string           $menu      The menu's name, for notes.
	 *
	 * @return array
	 */
	private static function menu_items( Blueprint_Export $export, array $children, int $parent_id, int $depth, string $menu ): array {
		$out = [];

		foreach ( $children[ $parent_id ] ?? [] as $post ) {
			$title = trim( wp_strip_all_tags( (string) $post->title ) );
			$item  = self::menu_item( $export, $post );

			if ( '' === $title || ! $item ) {
				$export->note(
					sprintf(
						/* translators: 1: menu item title, 2: menu name. */
						__( 'Menu item "%1$s" in "%2$s" was left out, with anything under it: nothing could say what it points at.', 'ayecode-connect' ),
						'' !== $title ? $title : '#' . (int) $post->ID,
						$menu
					)
				);
				continue;
			}

			if ( 1 === $depth && count( $out ) >= self::MAX_MENU_ITEMS ) {
				/* translators: 1: menu item title, 2: menu name, 3: how many items a menu holds. */
				$export->note( sprintf( __( 'Menu item "%1$s" in "%2$s" was left out: a blueprint menu holds %3$d items.', 'ayecode-connect' ), $title, $menu, self::MAX_MENU_ITEMS ) );
				continue;
			}

			$item = array_merge( [ 'title' => $title ], $item );

			if ( ! empty( $children[ (int) $post->ID ] ) ) {
				if ( $depth < Blueprint_Menus_Section::MAX_DEPTH ) {
					$below = self::menu_items( $export, $children, (int) $post->ID, $depth + 1, $menu );

					if ( $below ) {
						$item['children'] = $below;
					}
				} else {
					/* translators: 1: menu item title, 2: menu name, 3: how many levels a menu has. */
					$export->note( sprintf( __( 'The items under "%1$s" in "%2$s" were left out: a blueprint menu goes %3$d levels deep.', 'ayecode-connect' ), $title, $menu, Blueprint_Menus_Section::MAX_DEPTH ) );
				}
			}

			$out[] = $item;
		}

		return $out;
	}

	/**
	 * What one menu item points at, in the blueprint's terms.
	 *
	 * @param Blueprint_Export $export The export.
	 * @param \WP_Post         $post   The menu item, as wp_get_nav_menu_items() set it up.
	 *
	 * @return array page, url or target. Empty when it points at nothing a blueprint can name.
	 */
	private static function menu_item( Blueprint_Export $export, $post ): array {
		if ( 'post_type' === $post->type && 'page' === $post->object ) {
			$ref = $export->get_ref( 'page', (int) $post->object_id );

			if ( null !== $ref ) {
				return [ 'page' => $ref ];
			}
		}

		if ( 'custom' === $post->type ) {
			$url = self::local_url( (string) $post->url );

			return '' !== $url ? [ 'url' => $url ] : [];
		}

		/**
		 * Names a menu item that points at something a product owns: an archive, a
		 * category, a page the product created itself.
		 *
		 * @param string           $target    A product target such as geodirectory:archive:gd_place,
		 *                                    or '' to leave the item out.
		 * @param \WP_Post         $menu_item The menu item.
		 * @param Blueprint_Export $export    The export in progress.
		 */
		$target = (string) apply_filters( 'ayecode_blueprint_export_menu_target', '', $post, $export );

		return '' !== $target ? [ 'target' => $target ] : [];
	}

	/**
	 * Writes a link inside this site from the site root, so it lands on whichever
	 * site the blueprint is applied to. Any other link is left as it is.
	 *
	 * @param string $url The link.
	 *
	 * @return string
	 */
	private static function local_url( string $url ): string {
		$url  = trim( $url );
		$home = untrailingslashit( home_url() );
		$rest = (string) preg_replace( '#^https?:#i', '', $url );
		$base = (string) preg_replace( '#^https?:#i', '', $home );

		if ( '' === $base || 0 !== stripos( $rest, $base ) ) {
			return $url;
		}

		$path = (string) substr( $rest, strlen( $base ) );

		// example.com/shop is inside example.com; example.com.au is another site.
		if ( '' !== $path && ! in_array( $path[0], [ '/', '?', '#' ], true ) ) {
			return $url;
		}

		return '/' . ltrim( $path, '/' );
	}

	/**
	 * Puts the top-level keys in a fixed order and drops any that were not asked
	 * for, whatever a callback added.
	 *
	 * @param array            $blueprint The blueprint.
	 * @param Blueprint_Export $export    The export.
	 *
	 * @return array
	 */
	private static function order( array $blueprint, Blueprint_Export $export ): array {
		$out = [];

		foreach ( self::KEY_ORDER as $key ) {
			if ( array_key_exists( $key, $blueprint ) ) {
				$out[ $key ] = $blueprint[ $key ];
				unset( $blueprint[ $key ] );
			}
		}

		ksort( $blueprint );

		foreach ( $blueprint as $key => $value ) {
			$out[ $key ] = $value;
		}

		foreach ( array_keys( $out ) as $key ) {
			if ( ! in_array( $key, [ '$schema', 'version', 'meta' ], true ) && ! $export->wants( (string) $key ) ) {
				unset( $out[ $key ] );
			}
		}

		return $out;
	}

	/**
	 * A copy of the blueprint with every media token replaced by an address, for
	 * the schema check only.
	 *
	 * @param mixed $value The blueprint, or a part of it.
	 *
	 * @return mixed
	 */
	private static function swap_tokens( $value ) {
		if ( is_array( $value ) ) {
			return array_map( [ __CLASS__, 'swap_tokens' ], $value );
		}

		if ( is_string( $value ) && 0 === strpos( $value, Blueprint_Export::MEDIA_TOKEN ) ) {
			return 'https://example.invalid/media/' . substr( $value, strlen( Blueprint_Export::MEDIA_TOKEN ) );
		}

		return $value;
	}

	/**
	 * Plain text cut to the length the schema allows.
	 *
	 * @param string $text     The text.
	 * @param int    $length   The most characters.
	 * @param string $fallback Used when the text is empty.
	 *
	 * @return string
	 */
	private static function clip( string $text, int $length, string $fallback = '' ): string {
		$text = trim( wp_specialchars_decode( wp_strip_all_tags( $text ), ENT_QUOTES ) );
		$text = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $length ) : substr( $text, 0, $length );

		return '' !== $text ? $text : $fallback;
	}
}

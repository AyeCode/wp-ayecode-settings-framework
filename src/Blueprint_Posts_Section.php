<?php
/**
 * Blueprint Posts Section
 *
 * Creates the blueprint's blog posts, so a demo's blog page, post template and
 * latest posts blocks have something to show. Each post is published as the person
 * applying, with its categories, tags and featured image. A post whose slug already
 * exists is reused and left alone, as a page is.
 *
 * Sample posts only go on a blog with nothing of the owner's on it. A blog that
 * holds a post of its own gets none of them, and a blog holding only the post
 * WordPress installs has that post moved to the trash first.
 *
 * Runs at 35: after pages (30), so the blog page a post list lives on is already
 * there, and before the site options (40) and menus (90), which run late so they
 * can point at anything the content sections made.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Blueprint_Posts_Section extends Abstract_Blueprint_Section {

	protected $key        = 'posts';
	protected $priority   = 35;
	protected $batch_size = 5;

	/**
	 * A post may download its featured image.
	 *
	 * @var int
	 */
	protected $weight = 3;

	/**
	 * How far back posts without a date are spread, in days.
	 */
	const SPREAD_DAYS = 42;

	/**
	 * @inheritdoc
	 */
	public function get_label(): string {
		return __( 'Adding blog posts', 'ayecode-connect' );
	}

	/**
	 * The schema checks the shape of a date. This checks it is one.
	 *
	 * @inheritdoc
	 */
	public function check( Blueprint_Context $context ): array {
		$problems = [];

		foreach ( $this->get_items( $context ) as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['date'] ) ) {
				continue;
			}

			if ( null === self::parse_date( (string) $item['date'] ) ) {
				/* translators: 1: post title, 2: the date as given. */
				$problems[] = sprintf( __( 'Post %1$s: "%2$s" is not a date.', 'ayecode-connect' ), (string) ( $item['title'] ?? '' ), (string) $item['date'] );
			}
		}

		return $problems;
	}

	/**
	 * Leaves every post out when the blog already holds one of the owner's, so
	 * sample posts are never mixed in among real ones. Asked once, as the run is
	 * planned: asked per post, the first one added would block the rest.
	 *
	 * @inheritdoc
	 */
	public function left_out( Blueprint_Context $context ): array {
		if ( ! $this->get_items( $context ) || ! self::blog_has_own_posts() ) {
			return [];
		}

		return [
			'what'   => __( 'Blog posts', 'ayecode-connect' ),
			'reason' => __( 'This site already has blog posts of its own.', 'ayecode-connect' ),
		];
	}

	/**
	 * Moves the post WordPress installs to the trash before the first sample post
	 * is added, so the two do not sit side by side. It is not recorded: undo leaves
	 * it in the trash, where it can be restored by hand.
	 *
	 * @inheritdoc
	 */
	public function apply( Blueprint_Context $context, int $offset, int $limit ): void {
		// With the trash switched off, wp_trash_post() deletes for good.
		if ( 0 === $offset && EMPTY_TRASH_DAYS && ! self::blog_has_own_posts() ) {
			$default = self::default_post_id();

			if ( $default && 'trash' !== get_post_status( $default ) ) {
				wp_trash_post( $default );
			}
		}

		parent::apply( $context, $offset, $limit );
	}

	/**
	 * Whether the blog holds a post that is the owner's: any post outside the trash
	 * that no blueprint run stamped and that is not the one WordPress installs. A
	 * stamped post is sample content from an earlier run, so it does not count.
	 *
	 * @return bool
	 */
	public static function blog_has_own_posts(): bool {
		$found = get_posts(
			[
				'post_type'        => 'post',
				'post_status'      => array_values( array_diff( get_post_stati(), [ 'trash', 'auto-draft', 'inherit' ] ) ),
				'posts_per_page'   => 2,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'fields'           => 'ids',
				'suppress_filters' => true,
				'no_found_rows'    => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Two rows at most, once per run.
				'meta_query'       => [
					[
						'key'     => Blueprint_Run::META_KEY,
						'compare' => 'NOT EXISTS',
					],
				],
			]
		);

		if ( ! $found ) {
			return false;
		}

		return count( $found ) > 1 || self::default_post_id() !== (int) $found[0];
	}

	/**
	 * The id of the post WordPress installs ("Hello world!"), when it is still as
	 * installed. 0 when it is gone or cannot be told from a post someone wrote.
	 *
	 * It is post 1 and has never been saved since, and then either keeps the English
	 * slug or still has the comment WordPress installs with it, whose author address
	 * is the same in every language. The translated slug is not tested: it lives in
	 * the admin translations, which a REST or CLI request does not load. In doubt the
	 * answer is 0, and the post counts as the owner's: keeping "Hello world!" costs
	 * nothing, removing a real post does.
	 *
	 * @return int
	 */
	public static function default_post_id(): int {
		$post = get_post( 1 );

		if ( ! $post || 'post' !== $post->post_type || $post->post_date_gmt !== $post->post_modified_gmt ) {
			return 0;
		}

		if ( 'hello-world' === $post->post_name ) {
			return 1;
		}

		$installed = get_comments(
			[
				'post_id'      => 1,
				'author_email' => 'wapuu@wordpress.example',
				'status'       => 'all',
				'number'       => 1,
				'fields'       => 'ids',
			]
		);

		return $installed ? 1 : 0;
	}

	/**
	 * @inheritdoc
	 */
	protected function item_label( array $item ): string {
		return isset( $item['title'] ) ? sanitize_text_field( (string) $item['title'] ) : '';
	}

	/**
	 * @inheritdoc
	 */
	protected function apply_item( Blueprint_Context $context, array $item, int $index ): void {
		$title = sanitize_text_field( (string) $item['title'] );
		$slug  = sanitize_title( (string) ( $item['slug'] ?? $title ) );

		// Found before anything is created, terms included, so applying the same
		// blueprint again adds nothing.
		if ( '' !== $slug && get_page_by_path( $slug, OBJECT, 'post' ) ) {
			return;
		}

		/* translators: %s: post title. */
		$what = sprintf( __( 'Post %s', 'ayecode-connect' ), $title );

		$post_id = wp_insert_post(
			[
				'post_type'     => 'post',
				'post_title'    => $title,
				'post_name'     => $slug,
				// Always filtered, whoever is applying: the markup may have been
				// written by another system.
				'post_content'  => wp_kses_post( (string) ( $item['content'] ?? '' ) ),
				'post_excerpt'  => wp_kses_post( (string) ( $item['excerpt'] ?? '' ) ),
				'post_status'   => 'publish',
				'post_author'   => $context->get_user_id(),
				'post_date'     => $this->post_date( $item, $index, count( $this->get_items( $context ) ) ),
				// Empty leaves WordPress to file it under the default category.
				'post_category' => $this->term_ids( $context, (array) ( $item['categories'] ?? [] ), 'category', $what ),
			],
			true
		);

		if ( is_wp_error( $post_id ) ) {
			$context->skip( $what, $post_id->get_error_message() );
			return;
		}

		$context->record( 'post', (int) $post_id );

		$tags = $this->term_ids( $context, (array) ( $item['tags'] ?? [] ), 'post_tag', $what );

		if ( $tags ) {
			wp_set_object_terms( (int) $post_id, $tags, 'post_tag' );
		}

		if ( ! empty( $item['image'] ) ) {
			$this->featured_image( $context, (int) $post_id, $item['image'], $title, $what );
		}
	}

	/**
	 * Downloads the post's image and makes it the featured image. An image that
	 * cannot be had is noted and the post keeps going without one.
	 *
	 * @param Blueprint_Context $context The run context.
	 * @param int               $post_id The post.
	 * @param mixed             $image   The blueprint image value.
	 * @param string            $title   The post title, for the media item.
	 * @param string            $what    The post, as the skipped list names it.
	 *
	 * @return void
	 */
	private function featured_image( Blueprint_Context $context, int $post_id, $image, string $title, string $what ): void {
		$attachment_id = Blueprint_Media::sideload( $image, $post_id, $title );

		if ( is_wp_error( $attachment_id ) ) {
			/* translators: %s: the post, as "Post <title>". */
			$context->skip( sprintf( __( '%s: featured image', 'ayecode-connect' ), $what ), $attachment_id->get_error_message() );
			return;
		}

		// Recorded after the post, so undo, newest first, removes the image and its
		// files before the post.
		$context->record( 'post', $attachment_id );
		set_post_thumbnail( $post_id, $attachment_id );
	}

	/**
	 * The ids of terms by name, creating the ones the site does not have.
	 *
	 * A term the site already has, by name or slug, is used as it is and never
	 * recorded, so undo leaves it. A term made here is recorded and stamped with the
	 * run, and undo removes it once the posts are gone.
	 *
	 * @param Blueprint_Context $context  The run context.
	 * @param array             $names    Term names from the blueprint.
	 * @param string            $taxonomy category or post_tag.
	 * @param string            $what     The post, as the skipped list names it.
	 *
	 * @return int[]
	 */
	private function term_ids( Blueprint_Context $context, array $names, string $taxonomy, string $what ): array {
		$ids = [];

		foreach ( $names as $name ) {
			$name = sanitize_text_field( is_scalar( $name ) ? (string) $name : '' );

			if ( '' === $name ) {
				continue;
			}

			$found = get_term_by( 'name', $name, $taxonomy );
			$found = $found ? $found : get_term_by( 'slug', sanitize_title( $name ), $taxonomy );

			if ( $found ) {
				$ids[] = (int) $found->term_id;
				continue;
			}

			$made = wp_insert_term( $name, $taxonomy );

			if ( is_wp_error( $made ) ) {
				/* translators: 1: the post, as "Post <title>", 2: term name. */
				$context->skip( sprintf( __( '%1$s: term %2$s', 'ayecode-connect' ), $what, $name ), $made->get_error_message() );
				continue;
			}

			$context->record( 'term', (int) $made['term_id'], [ 'taxonomy' => $taxonomy ] );
			$ids[] = (int) $made['term_id'];
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * The post's date in the site's time zone.
	 *
	 * A date the blueprint gives is used, brought back to now when it is in the
	 * future so the post is published rather than scheduled. A post with no date
	 * is spread over the last few weeks by its place in the list, the first the
	 * newest, with a time of day taken from its title, so the same blueprint gives
	 * the same spacing each time.
	 *
	 * @param array $item  The post.
	 * @param int   $index Its place in the list.
	 * @param int   $count How many posts the list holds.
	 *
	 * @return string Y-m-d H:i:s.
	 */
	private function post_date( array $item, int $index, int $count ): string {
		$now   = current_datetime();
		$given = isset( $item['date'] ) ? self::parse_date( (string) $item['date'] ) : null;

		if ( $given ) {
			return ( $given > $now ? $now : $given )->format( 'Y-m-d H:i:s' );
		}

		$step = max( 1, intdiv( self::SPREAD_DAYS, max( 1, $count ) ) );
		$seed = abs( crc32( (string) ( $item['title'] ?? '' ) ) );
		$date = $now->setTime( 8 + $seed % 10, $seed % 60 )->modify( '-' . ( 1 + $index * $step ) . ' days' );

		return $date->format( 'Y-m-d H:i:s' );
	}

	/**
	 * A blueprint date in the site's time zone: Y-m-d, with an optional time after
	 * a space or a T. A date without a time is taken as 9 in the morning.
	 *
	 * @param string $date The date as given.
	 *
	 * @return \DateTimeImmutable|null Null when it is not a real date.
	 */
	private static function parse_date( string $date ): ?\DateTimeImmutable {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?$/', trim( $date ), $parts ) ) {
			return null;
		}

		if ( ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
			return null;
		}

		$hour   = isset( $parts[4] ) ? (int) $parts[4] : 9;
		$minute = isset( $parts[5] ) ? (int) $parts[5] : 0;
		$second = isset( $parts[6] ) ? (int) $parts[6] : 0;

		if ( $hour > 23 || $minute > 59 || $second > 59 ) {
			return null;
		}

		return ( new \DateTimeImmutable( 'now', wp_timezone() ) )->setDate( (int) $parts[1], (int) $parts[2], (int) $parts[3] )->setTime( $hour, $minute, $second );
	}
}

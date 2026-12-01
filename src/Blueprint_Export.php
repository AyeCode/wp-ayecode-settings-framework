<?php
/**
 * Blueprint Export
 *
 * One export in progress. Every callback that adds to an exported blueprint gets
 * this object: it says which parts were asked for, hands out refs so no database id
 * ever reaches the file, decides what to write for a media file, and collects notes
 * about anything left out.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Blueprint_Export {

	/**
	 * What a media token starts with. The name after it is a file in the media
	 * folder that travels beside the blueprint.
	 */
	const MEDIA_TOKEN = 'file:./media/';

	/**
	 * The most pages one blueprint holds, as the schema caps the list.
	 */
	const MAX_PAGES = 30;

	/**
	 * File types that may travel as media. Anything else keeps its address.
	 */
	const MEDIA_TYPES = [ 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif' ];

	/**
	 * The product the export runs under.
	 *
	 * @var string
	 */
	private $product;

	/**
	 * The export arguments, with defaults filled in.
	 *
	 * @var array
	 */
	private $args;

	/**
	 * Top-level keys asked for. Empty means everything.
	 *
	 * @var string[]
	 */
	private $include;

	/**
	 * Refs handed out, by namespace: ref to the id it stands for.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private $refs = [];

	/**
	 * The same, the other way round: id to ref.
	 *
	 * @var array<string,array<string,string>>
	 */
	private $ref_ids = [];

	/**
	 * Media files, token name to absolute source path.
	 *
	 * @var array<string,string>
	 */
	private $media = [];

	/**
	 * Notes, in the order they were made.
	 *
	 * @var string[]
	 */
	private $notes = [];

	/**
	 * The pages this export covers, once worked out.
	 *
	 * @var \WP_Post[]|null
	 */
	private $pages = null;

	/**
	 * @param string $product The product key.
	 * @param array  $args    include (string or string[]), listings (int), media ('urls'|'tokens').
	 */
	public function __construct( string $product, array $args = [] ) {
		$include = $args['include'] ?? [];
		$include = is_array( $include ) ? $include : explode( ',', (string) $include );

		$this->product = $product;
		$this->include = array_values( array_unique( array_filter( array_map( 'sanitize_key', array_map( 'strval', $include ) ) ) ) );
		$this->args    = array_merge(
			$args,
			[
				'include'  => $this->include,
				'listings' => max( 0, (int) ( $args['listings'] ?? 200 ) ),
				'media'    => 'tokens' === ( $args['media'] ?? '' ) ? 'tokens' : 'urls',
			]
		);
	}

	/**
	 * The product the export runs under.
	 *
	 * @return string
	 */
	public function get_product(): string {
		return $this->product;
	}

	/**
	 * Whether a top-level key was asked for. A callback returns the blueprint
	 * untouched when its key is not wanted.
	 *
	 * @param string $key The top-level blueprint key, for example 'pages'.
	 *
	 * @return bool
	 */
	public function wants( string $key ): bool {
		return ! $this->include || in_array( $key, $this->include, true );
	}

	/**
	 * An export argument, for example 'listings'.
	 *
	 * @param string $key      The argument.
	 * @param mixed  $fallback Returned when it was not passed.
	 *
	 * @return mixed
	 */
	public function get_arg( string $key, $fallback = null ) {
		return array_key_exists( $key, $this->args ) ? $this->args[ $key ] : $fallback;
	}

	/**
	 * Makes a ref and remembers which id it stands for.
	 *
	 * Pass the object's slug as the text, so the ref is the same from one export to
	 * the next. Asking again for an id that already has a ref returns that ref.
	 *
	 * @param string          $ref_namespace Mirrors the namespace apply uses, for example 'page'.
	 * @param string          $text          What to make the ref from, normally the slug.
	 * @param int|string|null $id            The database id it stands for, when it has one.
	 *
	 * @return string
	 */
	public function ref( string $ref_namespace, string $text, $id = null ): string {
		$known = null !== $id ? $this->get_ref( $ref_namespace, $id ) : null;

		if ( null !== $known ) {
			return $known;
		}

		$base = substr( sanitize_title( $text ), 0, 64 );

		// A slug in another script comes out percent encoded, which a ref cannot
		// hold. Fall back to a name built from the namespace and the id.
		if ( ! preg_match( '/^[a-z0-9][a-z0-9_-]{0,63}$/', $base ) ) {
			$segments = explode( '.', $ref_namespace );
			$prefix   = preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) end( $segments ) ) );
			$prefix   = '' !== $prefix && preg_match( '/^[a-z0-9]/', $prefix ) ? $prefix : 'item';
			$number   = null !== $id && preg_match( '/^[0-9]+$/', (string) $id ) ? (string) $id : (string) ( count( $this->refs[ $ref_namespace ] ?? [] ) + 1 );
			$base     = substr( $prefix, 0, 63 - strlen( $number ) ) . '-' . $number;
		}

		$ref    = $base;
		$suffix = 2;

		while ( isset( $this->refs[ $ref_namespace ][ $ref ] ) ) {
			$tail = '-' . $suffix;
			$ref  = substr( $base, 0, 64 - strlen( $tail ) ) . $tail;
			++$suffix;
		}

		$this->refs[ $ref_namespace ][ $ref ] = $id;

		if ( null !== $id ) {
			$this->ref_ids[ $ref_namespace ][ (string) $id ] = $ref;
		}

		return $ref;
	}

	/**
	 * The ref made for an id.
	 *
	 * @param string     $ref_namespace The ref namespace.
	 * @param int|string $id            The database id.
	 *
	 * @return string|null Null when no ref was made for it.
	 */
	public function get_ref( string $ref_namespace, $id ): ?string {
		return $this->ref_ids[ $ref_namespace ][ (string) $id ] ?? null;
	}

	/**
	 * What to write in the blueprint for a file.
	 *
	 * With the `tokens` argument, an image that sits in this site's uploads folder
	 * is registered and comes back as `file:./media/<name>`; whoever called the
	 * export copies the file. Everything else comes back as it was given: another
	 * site's address, an external image (a leading #), a file that is not on disk.
	 *
	 * @param string $url The file's address.
	 *
	 * @return string
	 */
	public function media( string $url ): string {
		$url = trim( $url );

		if ( '' === $url || 'tokens' !== $this->args['media'] || 0 === strpos( $url, '#' ) ) {
			return $url;
		}

		$uploads = wp_get_upload_dir();

		if ( ! empty( $uploads['error'] ) || empty( $uploads['baseurl'] ) || empty( $uploads['basedir'] ) ) {
			return $url;
		}

		// The scheme is not part of where a file lives: an http address on a site
		// that has since moved to https still names the same file.
		$base  = trailingslashit( (string) preg_replace( '#^https?:#i', '', (string) $uploads['baseurl'] ) );
		$clean = (string) preg_replace( '#^https?:#i', '', (string) strtok( $url, '?#' ) );

		if ( 0 !== strpos( $clean, $base ) ) {
			return $url;
		}

		$relative = rawurldecode( substr( $clean, strlen( $base ) ) );
		$root     = realpath( (string) $uploads['basedir'] );
		$path     = realpath( trailingslashit( (string) $uploads['basedir'] ) . $relative );

		// realpath() resolves any ../ in the address, so this also keeps the file
		// inside the uploads folder.
		if ( false === $root || false === $path || 0 !== strpos( $path, trailingslashit( $root ) ) || ! is_file( $path ) ) {
			$this->note(
				/* translators: %s: a file address. */
				sprintf( __( 'The file %s is not on disk, so its address was left as it is.', 'ayecode-connect' ), $url )
			);

			return $url;
		}

		if ( ! in_array( strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) ), self::MEDIA_TYPES, true ) ) {
			$this->note(
				/* translators: %s: a file address. */
				sprintf( __( 'The file %s is not an image, so it does not travel with the blueprint and its address was left as it is.', 'ayecode-connect' ), $url )
			);

			return $url;
		}

		$name = array_search( $path, $this->media, true );

		if ( false === $name ) {
			$name                 = $this->media_name( $path );
			$this->media[ $name ] = $path;
		}

		return self::MEDIA_TOKEN . $name;
	}

	/**
	 * A flat, lowercase name for a media file, unique within this export.
	 *
	 * @param string $path The source file.
	 *
	 * @return string
	 */
	private function media_name( string $path ): string {
		$name = (string) preg_replace( '/[^a-z0-9._-]+/', '-', strtolower( wp_basename( $path ) ) );
		$name = ltrim( $name, '.-' );
		$name = '' !== $name ? $name : 'file';
		$dot  = strrpos( $name, '.' );
		$stem = false !== $dot && $dot > 0 ? substr( $name, 0, $dot ) : $name;
		$ext  = false !== $dot && $dot > 0 ? substr( $name, $dot ) : '';

		$unique = $name;
		$suffix = 2;

		while ( isset( $this->media[ $unique ] ) ) {
			$unique = $stem . '-' . $suffix . $ext;
			++$suffix;
		}

		return $unique;
	}

	/**
	 * Notes something that was left out or is worth a look.
	 *
	 * @param string $message The note, in words a person can read.
	 *
	 * @return void
	 */
	public function note( string $message ): void {
		$message = trim( $message );

		if ( '' !== $message && ! in_array( $message, $this->notes, true ) ) {
			$this->notes[] = $message;
		}
	}

	/**
	 * The pages this export covers: published pages, oldest first, without the
	 * ones a product creates for itself. A design export uses the same list to
	 * decide which pages are the design's pages.
	 *
	 * @return \WP_Post[]
	 */
	public function get_pages(): array {
		if ( null !== $this->pages ) {
			return $this->pages;
		}

		$found = get_posts(
			[
				'post_type'        => 'page',
				'post_status'      => 'publish',
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'posts_per_page'   => -1,
				'suppress_filters' => true,
			]
		);

		$privacy     = (int) get_option( 'wp_page_for_privacy_policy' );
		$this->pages = [];
		$left_out    = 0;

		foreach ( $found as $page ) {
			$skip = ( $privacy && $privacy === (int) $page->ID ) || 'sample-page' === $page->post_name;

			/**
			 * Filters whether a page is left out of a blueprint export.
			 *
			 * A product returns true for every page it creates itself, since
			 * applying the blueprint makes those again.
			 *
			 * @param bool     $skip Default true for the privacy policy page and the slug sample-page.
			 * @param \WP_Post $page The page.
			 */
			if ( apply_filters( 'ayecode_blueprint_export_skip_page', $skip, $page ) ) {
				continue;
			}

			if ( count( $this->pages ) >= self::MAX_PAGES ) {
				++$left_out;
				continue;
			}

			$this->pages[] = $page;
		}

		if ( $left_out ) {
			$this->note(
				sprintf(
					/* translators: 1: how many pages a blueprint holds, 2: how many were left out. */
					__( 'A blueprint holds %1$d pages. The %2$d newest were left out.', 'ayecode-connect' ),
					self::MAX_PAGES,
					$left_out
				)
			);
		}

		return $this->pages;
	}

	/**
	 * The media files the export named, token name to absolute source path.
	 *
	 * @return array<string,string>
	 */
	public function get_media(): array {
		return $this->media;
	}

	/**
	 * The notes made so far.
	 *
	 * @return string[]
	 */
	public function get_notes(): array {
		return $this->notes;
	}
}

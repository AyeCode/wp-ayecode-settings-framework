<?php
/**
 * Blueprint Media
 *
 * Brings a blueprint image onto the site as a media library item. A blueprint can
 * come from another system, so an image is only ever fetched from a short list of
 * hosts, never from an address the blueprint picks. The list is the
 * ayecode_blueprint_image_hosts filter: a product with its own list (GeoDirectory
 * has one) adds it there, so every section that imports an image agrees.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Blueprint_Media {

	/**
	 * File types an image may be. Checked on the address before anything is
	 * fetched, and again on the file by WordPress once it is.
	 */
	const IMAGE_TYPES = [ 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif' ];

	/**
	 * Seconds a download may take.
	 */
	const TIMEOUT = 10;

	/**
	 * The hosts a blueprint may download images from, lowercase.
	 *
	 * @return string[]
	 */
	public static function allowed_hosts(): array {
		/**
		 * Filters the hosts a blueprint may download images from. A host also
		 * allows its subdomains.
		 *
		 * @param string[] $hosts Lowercase host names.
		 */
		$hosts = (array) apply_filters( 'ayecode_blueprint_image_hosts', [ 'ayecode.io', 'ayecode.b-cdn.net' ] );

		return array_values( array_unique( array_filter( array_map( 'strtolower', array_map( 'strval', $hosts ) ) ) ) );
	}

	/**
	 * An image address when it may be fetched, or an empty string.
	 *
	 * The address must be https and sit on an allowed host or a subdomain of one.
	 * Plain http is accepted for one host only, this site's own, so a dev or test
	 * site without TLS can load files from a checkout. That host still has to be
	 * on the allowed list, which it never is by default.
	 *
	 * @param string $url The address, without a leading #.
	 *
	 * @return string The cleaned address, empty when it is refused.
	 */
	public static function clean_url( string $url ): string {
		$url  = esc_url_raw( trim( $url ), [ 'http', 'https' ] );
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );

		if ( '' === $url || '' === $host ) {
			return '';
		}

		$own_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );

		if ( 'https' !== strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ) && $own_host !== $host ) {
			return '';
		}

		foreach ( self::allowed_hosts() as $allowed ) {
			// The host itself or any subdomain of it, never a look-alike such as
			// "notayecode.io".
			if ( $host === $allowed || substr( $host, -strlen( '.' . $allowed ) ) === '.' . $allowed ) {
				return $url;
			}
		}

		return '';
	}

	/**
	 * Downloads a blueprint image and adds it to the media library.
	 *
	 * Only a downloadable address is used. An external image (a leading #) is
	 * shown from its address and has no media library item to give, and an image
	 * given as library tags is not resolved here, so both come back as an error
	 * for the caller to note.
	 *
	 * @param mixed  $image     The blueprint image value, as `#/$defs/image` describes it.
	 * @param int    $parent_id The post the image belongs to, 0 for none.
	 * @param string $title     The title to give the media item when the image has none.
	 *
	 * @return int|\WP_Error The attachment id.
	 */
	public static function sideload( $image, int $parent_id = 0, string $title = '' ) {
		if ( ! is_array( $image ) || empty( $image['url'] ) || ! is_string( $image['url'] ) ) {
			return new \WP_Error( 'asf_blueprint_image_unsupported', __( 'Only an image with an address can be added to the media library.', 'ayecode-connect' ) );
		}

		$given = trim( $image['url'] );

		if ( 0 === strpos( $given, '#' ) ) {
			return new \WP_Error( 'asf_blueprint_image_external', __( 'The image is external (its address starts with #), so there is no media library item to use.', 'ayecode-connect' ) );
		}

		$url = self::clean_url( $given );

		if ( '' === $url ) {
			/* translators: %s: host name. */
			return new \WP_Error( 'asf_blueprint_image_host', sprintf( __( 'Images are not downloaded from %s.', 'ayecode-connect' ), (string) wp_parse_url( $given, PHP_URL_HOST ) ) );
		}

		$name = sanitize_file_name( wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );

		if ( ! in_array( strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) ), self::IMAGE_TYPES, true ) ) {
			return new \WP_Error( 'asf_blueprint_image_type', __( 'The address does not end in an image file name.', 'ayecode-connect' ) );
		}

		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		// Through wp_safe_remote_get(), so a private address is refused unless it
		// is this site's own.
		$file = download_url( $url, self::TIMEOUT );

		if ( is_wp_error( $file ) ) {
			/* translators: 1: image address, 2: the error. */
			return new \WP_Error( 'asf_blueprint_image_download', sprintf( __( 'The image %1$s could not be downloaded: %2$s', 'ayecode-connect' ), $url, $file->get_error_message() ) );
		}

		$text = sanitize_text_field( (string) ( $image['title'] ?? '' ) );
		$text = '' !== $text ? $text : sanitize_text_field( $title );

		// WordPress checks the file's real type against its name here and refuses
		// anything that is not what it says it is.
		$attachment_id = media_handle_sideload(
			[
				'name'     => $name,
				'tmp_name' => $file,
			],
			$parent_id,
			'' !== $text ? $text : null,
			isset( $image['caption'] ) ? [ 'post_excerpt' => sanitize_text_field( (string) $image['caption'] ) ] : []
		);

		// A sideload that worked has moved the file; one that failed leaves it.
		if ( file_exists( $file ) ) {
			wp_delete_file( $file );
		}

		if ( is_wp_error( $attachment_id ) ) {
			return $attachment_id;
		}

		$alt = sanitize_text_field( (string) ( $image['alt'] ?? '' ) );

		if ( '' !== $alt ) {
			update_post_meta( (int) $attachment_id, '_wp_attachment_image_alt', $alt );
		}

		return (int) $attachment_id;
	}
}

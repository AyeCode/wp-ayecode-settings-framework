<?php
/**
 * Blueprint Edits
 *
 * Applies the changes a person made on a review screen to a blueprint: values they
 * retyped and parts they switched off. The edits travel beside the blueprint and
 * are applied here, on the server, so the result is validated like any other
 * blueprint and a product gets one place to tidy up after a removal.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Blueprint_Edits {

	/**
	 * Applies edits to a blueprint.
	 *
	 * @param array  $blueprint The blueprint.
	 * @param array  $set       Dot path to new value. Only existing scalar values can be replaced.
	 * @param array  $exclude   Dot paths to remove, for example 'users.2' or 'my_product.listings'.
	 * @param string $product   The product key, passed to the filter.
	 *
	 * @return array The edited blueprint.
	 */
	public static function apply( array $blueprint, array $set, array $exclude, string $product ): array {
		// Values first: a removal shifts list positions, and the paths were written
		// against the blueprint as it was sent.
		foreach ( $set as $path => $value ) {
			if ( is_scalar( $value ) ) {
				self::set_path( $blueprint, self::segments( (string) $path ), $value );
			}
		}

		$exclude = array_values( array_unique( array_filter( array_map( 'strval', $exclude ) ) ) );

		// Deepest and highest index first, so removing one item never moves another
		// that is still waiting to be removed.
		usort(
			$exclude,
			static function ( string $a, string $b ) {
				return strnatcmp( $b, $a );
			}
		);

		$lists = [];

		foreach ( $exclude as $path ) {
			$segments = self::segments( $path );

			if ( self::unset_path( $blueprint, $segments ) && is_numeric( end( $segments ) ) ) {
				$lists[ implode( '.', array_slice( $segments, 0, -1 ) ) ] = true;
			}
		}

		// Lists must stay lists: a gap in the keys would turn one into an object.
		foreach ( array_keys( $lists ) as $list_path ) {
			self::reindex( $blueprint, self::segments( $list_path ) );
		}

		/**
		 * Filters a blueprint after review edits were applied.
		 *
		 * A product uses this to tidy what a removal left behind, such as a ref that
		 * now points at nothing.
		 *
		 * @param array  $blueprint The edited blueprint.
		 * @param array  $exclude   The paths that were removed.
		 * @param string $product   The product key.
		 */
		return (array) apply_filters( 'ayecode_blueprint_edited', $blueprint, $exclude, $product );
	}

	/**
	 * Splits a dot path, refusing anything that is not a plain key or index.
	 *
	 * @param string $path The dot path.
	 *
	 * @return string[] Empty when the path is malformed.
	 */
	private static function segments( string $path ): array {
		$segments = explode( '.', $path );

		foreach ( $segments as $segment ) {
			if ( ! preg_match( '/^[A-Za-z0-9_-]+$/', $segment ) ) {
				return [];
			}
		}

		return $segments;
	}

	/**
	 * Replaces an existing scalar value.
	 *
	 * @param array    $data     The blueprint, by reference.
	 * @param string[] $segments The path.
	 * @param mixed    $value    The new value.
	 *
	 * @return void
	 */
	private static function set_path( array &$data, array $segments, $value ): void {
		if ( ! $segments ) {
			return;
		}

		$node = &$data;

		foreach ( $segments as $index => $segment ) {
			if ( ! is_array( $node ) || ! array_key_exists( $segment, $node ) ) {
				return;
			}

			if ( count( $segments ) - 1 === $index ) {
				if ( is_scalar( $node[ $segment ] ) ) {
					$node[ $segment ] = $value;
				}
				return;
			}

			$node = &$node[ $segment ];
		}
	}

	/**
	 * Removes the value at a path.
	 *
	 * @param array    $data     The blueprint, by reference.
	 * @param string[] $segments The path.
	 *
	 * @return bool True when something was removed.
	 */
	private static function unset_path( array &$data, array $segments ): bool {
		if ( ! $segments ) {
			return false;
		}

		$node = &$data;
		$last = array_pop( $segments );

		foreach ( $segments as $segment ) {
			if ( ! is_array( $node ) || ! array_key_exists( $segment, $node ) ) {
				return false;
			}

			$node = &$node[ $segment ];
		}

		if ( ! is_array( $node ) || ! array_key_exists( $last, $node ) ) {
			return false;
		}

		unset( $node[ $last ] );

		return true;
	}

	/**
	 * Renumbers a list after items were removed from it.
	 *
	 * @param array    $data     The blueprint, by reference.
	 * @param string[] $segments The path of the list.
	 *
	 * @return void
	 */
	private static function reindex( array &$data, array $segments ): void {
		$node = &$data;

		foreach ( $segments as $segment ) {
			if ( ! is_array( $node ) || ! array_key_exists( $segment, $node ) ) {
				return;
			}

			$node = &$node[ $segment ];
		}

		if ( is_array( $node ) ) {
			$node = array_values( $node );
		}
	}
}

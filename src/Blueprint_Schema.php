<?php
/**
 * Blueprint Schema
 *
 * Builds the JSON Schema a product's blueprints are checked against and validates
 * a blueprint with it. The schema files are the single source of truth: the same
 * composed schema is handed to anything that writes blueprints (an exporter, an AI
 * service) through the blueprint_schema tool.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Blueprint_Schema {

	/**
	 * How many times one definition may nest inside itself (menu items, tabs)
	 * before the resolver stops checking deeper levels.
	 */
	const MAX_RECURSION = 3;

	/**
	 * Every JSON type, used where a schema node names none.
	 */
	const ANY_TYPE = [ 'string', 'number', 'integer', 'boolean', 'array', 'object', 'null' ];

	/**
	 * Composed schemas, by product.
	 *
	 * @var array
	 */
	private static $composed = [];

	/**
	 * The composed schema for a product: the generic base plus every product
	 * section schema registered for it, still carrying $ref and $defs.
	 *
	 * @param string $product The product key.
	 *
	 * @return array
	 */
	public static function for_product( string $product ): array {
		if ( isset( self::$composed[ $product ] ) ) {
			return self::$composed[ $product ];
		}

		$schema = self::read_file( dirname( __DIR__ ) . '/schemas/blueprint.schema.json' );

		foreach ( Blueprint_Registry::schemas( $product ) as $key => $file ) {
			$part = self::read_file( $file );

			if ( empty( $part ) ) {
				continue;
			}

			$defs = isset( $part['$defs'] ) && is_array( $part['$defs'] ) ? $part['$defs'] : [];
			unset( $part['$defs'], $part['$schema'], $part['$id'] );

			// A product may reuse the base definitions (ref, image, requires_product)
			// but never replace them.
			$schema['$defs']              = array_merge( $defs, $schema['$defs'] );
			$schema['properties'][ $key ] = $part;
		}

		/**
		 * Filters the composed blueprint schema for a product.
		 *
		 * @param array  $schema  The composed JSON Schema.
		 * @param string $product The product key.
		 */
		self::$composed[ $product ] = (array) apply_filters( 'ayecode_blueprint_schema', $schema, $product );

		return self::$composed[ $product ];
	}

	/**
	 * Validates a blueprint against a product's schema.
	 *
	 * @param array  $blueprint The decoded blueprint.
	 * @param string $product   The product key.
	 *
	 * @return true|\WP_Error
	 */
	public static function validate( array $blueprint, string $product ) {
		$schema = self::for_product( $product );

		if ( empty( $schema ) ) {
			return new \WP_Error( 'asf_blueprint_no_schema', __( 'The blueprint schema could not be loaded.', 'ayecode-connect' ), [ 'status' => 500 ] );
		}

		$defs     = isset( $schema['$defs'] ) && is_array( $schema['$defs'] ) ? $schema['$defs'] : [];
		$resolved = self::resolve( $schema, $defs, [] );
		$valid    = rest_validate_value_from_schema( $blueprint, $resolved, 'blueprint' );

		if ( is_wp_error( $valid ) ) {
			return new \WP_Error( 'asf_blueprint_invalid', $valid->get_error_message(), [ 'status' => 400 ] );
		}

		return true;
	}

	/**
	 * Turns a draft 2020-12 node into one WordPress can validate: references are
	 * inlined, const becomes a one-value enum, and keywords the WordPress validator
	 * does not know are dropped. Rules those keywords carried (a refused role, a
	 * refused settings key) are enforced by the sections in code, which is where
	 * they have to live anyway.
	 *
	 * @param array $node  The schema node.
	 * @param array $defs  The schema's definitions.
	 * @param array $stack Definitions currently being expanded, for recursion.
	 *
	 * @return array
	 */
	private static function resolve( array $node, array $defs, array $stack ): array {
		if ( isset( $node['$ref'] ) && is_string( $node['$ref'] ) ) {
			$name = substr( $node['$ref'], strlen( '#/$defs/' ) );

			if ( ! isset( $defs[ $name ] ) || ! is_array( $defs[ $name ] ) ) {
				return [ 'type' => self::ANY_TYPE ];
			}

			if ( count( array_keys( $stack, $name, true ) ) >= self::MAX_RECURSION ) {
				return [ 'type' => 'object' ];
			}

			$stack[] = $name;
			$node    = $defs[ $name ];
		}

		unset( $node['$schema'], $node['$id'], $node['$defs'], $node['title'], $node['not'], $node['propertyNames'] );

		if ( array_key_exists( 'const', $node ) ) {
			$node['enum'] = [ $node['const'] ];
			unset( $node['const'] );
		}

		foreach ( [ 'properties', 'patternProperties' ] as $keyword ) {
			if ( isset( $node[ $keyword ] ) && is_array( $node[ $keyword ] ) ) {
				foreach ( $node[ $keyword ] as $key => $child ) {
					$node[ $keyword ][ $key ] = is_array( $child ) ? self::resolve( $child, $defs, $stack ) : [ 'type' => self::ANY_TYPE ];
				}
			}
		}

		foreach ( [ 'items', 'additionalProperties' ] as $keyword ) {
			if ( isset( $node[ $keyword ] ) && is_array( $node[ $keyword ] ) ) {
				$node[ $keyword ] = self::resolve( $node[ $keyword ], $defs, $stack );
			}
		}

		foreach ( [ 'oneOf', 'anyOf' ] as $keyword ) {
			if ( isset( $node[ $keyword ] ) && is_array( $node[ $keyword ] ) ) {
				foreach ( $node[ $keyword ] as $index => $child ) {
					$node[ $keyword ][ $index ] = self::resolve( (array) $child, $defs, $stack );
				}
			}
		}

		if ( ! isset( $node['type'] ) && ! isset( $node['oneOf'] ) && ! isset( $node['anyOf'] ) ) {
			$node['type'] = self::infer_type( $node );
		}

		return $node;
	}

	/**
	 * The type of a node that does not state one.
	 *
	 * @param array $node The schema node.
	 *
	 * @return string|array
	 */
	private static function infer_type( array $node ) {
		if ( isset( $node['properties'] ) || isset( $node['additionalProperties'] ) ) {
			return 'object';
		}

		if ( isset( $node['items'] ) ) {
			return 'array';
		}

		if ( ! empty( $node['enum'] ) && is_array( $node['enum'] ) ) {
			$first = reset( $node['enum'] );

			if ( is_string( $first ) ) {
				return 'string';
			}

			if ( is_int( $first ) ) {
				return 'integer';
			}

			if ( is_bool( $first ) ) {
				return 'boolean';
			}
		}

		return self::ANY_TYPE;
	}

	/**
	 * Reads and decodes a schema file.
	 *
	 * @param string $file Absolute path.
	 *
	 * @return array Empty when the file is missing or not JSON.
	 */
	private static function read_file( string $file ): array {
		if ( '' === $file || ! is_readable( $file ) ) {
			return [];
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file shipped with the package.
		$decoded = json_decode( (string) file_get_contents( $file ), true );

		return is_array( $decoded ) ? $decoded : [];
	}
}

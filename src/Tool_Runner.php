<?php
/**
 * Tool Runner
 *
 * Executes registered tools. Everything a tool needs to trust, validated arguments,
 * the admin file APIs, and the state carried between steps, is set up here so the
 * UI, REST and CLI surfaces stay thin.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Tool_Runner {

	/**
	 * How long the between-steps state for a run is kept.
	 */
	const RUN_STATE_TTL = HOUR_IN_SECONDS;

	/**
	 * The transient prefix for a run's carried state.
	 */
	const RUN_STATE_PREFIX = 'asf_tool_run_';

	/**
	 * Runs a single step of a tool.
	 *
	 * @param string $product The product key.
	 * @param string $id      The tool action id.
	 * @param array  $input   Raw arguments, validated against the tool's schema.
	 * @param int    $step    The step index, zero starts a new run.
	 * @param string $run_id  The run id, empty on the first step.
	 * @param string $context   ui|rest|cli.
	 * @param string $page_slug The settings page the run was started from, UI only.
	 *
	 * @return Tool_Result|\WP_Error
	 */
	public static function run( string $product, string $id, array $input = [], int $step = 0, string $run_id = '', string $context = 'rest', string $page_slug = '' ) {
		$tool = Tool_Registry::get( $product, $id );

		if ( ! $tool ) {
			return new \WP_Error(
				'asf_tool_not_found',
				sprintf( __( 'No tool named "%s" is registered.', 'ayecode-connect' ), $id ),
				[ 'status' => 404 ]
			);
		}

		$step = max( 0, $step );

		// A new run gets its own id; later steps must bring one back with them.
		if ( 0 === $step || '' === $run_id ) {
			$run_id = self::generate_run_id();
			$state  = [ 'total' => 0, 'data' => [] ];
		} else {
			$run_id = self::sanitize_run_id( $run_id );
			$state  = self::get_run_state( $run_id );
		}

		if ( '' === $run_id ) {
			return new \WP_Error(
				'asf_tool_invalid_run',
				__( 'Invalid tool run id.', 'ayecode-connect' ),
				[ 'status' => 400 ]
			);
		}

		$args = self::prepare_args( $tool, $input );

		if ( is_wp_error( $args ) ) {
			return $args;
		}

		// Whatever the tool handed back on an earlier step is server authored, so it
		// is merged in after validation: it wins over anything the client echoed back,
		// and it survives even when the schema does not declare it.
		$args = array_merge( $args, (array) $state['data'] );

		self::load_admin_file_apis();

		$request = new Tool_Request(
			$id,
			$args,
			$step,
			(int) $state['total'],
			$run_id,
			self::sanitize_context( $context ),
			$product,
			self::page_slug_for_context( $product, $context, $page_slug )
		);

		try {
			$result = $tool->run( $request );
		} catch ( \Throwable $e ) {
			return new \WP_Error(
				'asf_tool_exception',
				$e->getMessage(),
				[ 'status' => 500 ]
			);
		}

		$result->set_run_id( $run_id );

		if ( $result->is_complete() ) {
			self::clear_run_state( $run_id );
		} else {
			self::save_run_state( $run_id, [
				'total' => $result->get_total() ? $result->get_total() : (int) $state['total'],
				'data'  => array_merge( (array) $state['data'], $result->get_data() ),
			] );
		}

		return $result;
	}

	/**
	 * Drives a batched tool to completion, or as far as the time budget allows.
	 *
	 * Outside WP-CLI it also stops at a step that needs a fresh request. Either way
	 * the partial result carries next_step and run_id to continue from.
	 *
	 * @param string        $product      The product key.
	 * @param string        $id           The tool action id.
	 * @param array         $input        Raw arguments.
	 * @param callable|null $on_step      Called with each Tool_Result as it arrives.
	 * @param int           $time_budget  Seconds to keep looping for, 0 for no limit.
	 * @param string        $context      ui|rest|cli.
	 * @param int           $step         The step to start from, zero starts a new run.
	 * @param string        $run_id       The run to continue, with a step above zero.
	 *
	 * @return Tool_Result|\WP_Error
	 */
	public static function run_all( string $product, string $id, array $input = [], ?callable $on_step = null, int $time_budget = 20, string $context = 'cli', int $step = 0, string $run_id = '' ) {
		$started = microtime( true );

		while ( true ) {
			$result = self::run( $product, $id, $input, $step, $run_id, $context );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$run_id = $result->get_run_id();

			if ( is_callable( $on_step ) ) {
				call_user_func( $on_step, $result );
			}

			if ( $result->is_complete() ) {
				return $result;
			}

			// Code activated by that step is not loaded in this request, so the
			// caller sends the next step in a new one. WP-CLI has only the one
			// process, and its runs expect the code to be active before they start.
			if ( 'cli' !== $context && $result->needs_fresh_request() ) {
				return $result;
			}

			$step = (int) $result->get_next_step();

			if ( $time_budget > 0 && ( microtime( true ) - $started ) >= $time_budget ) {
				// Out of budget: hand back a resumable partial result.
				return $result;
			}
		}
	}

	/**
	 * Validates and sanitizes raw input against a tool's argument schema.
	 *
	 * A tool with an empty schema takes responsibility for its own arguments and
	 * receives the input untouched, which is what the legacy handlers always did.
	 *
	 * @param Tool_Interface $tool  The tool.
	 * @param array          $input Raw input.
	 *
	 * @return array|\WP_Error
	 */
	private static function prepare_args( Tool_Interface $tool, array $input ) {
		$schema = $tool->args_schema();

		if ( empty( $schema ) ) {
			return $input;
		}

		$args = [];

		foreach ( $schema as $key => $definition ) {
			if ( ! is_array( $definition ) ) {
				$definition = [];
			}

			if ( ! array_key_exists( $key, $input ) || null === $input[ $key ] ) {
				if ( ! empty( $definition['required'] ) ) {
					return new \WP_Error(
						'rest_missing_callback_param',
						sprintf( __( 'Missing required argument: %s', 'ayecode-connect' ), $key ),
						[ 'status' => 400, 'params' => [ $key ] ]
					);
				}

				if ( array_key_exists( 'default', $definition ) ) {
					$args[ $key ] = $definition['default'];
				}

				continue;
			}

			$value = $input[ $key ];

			// A form post sends everything as a string; let the schema coerce it.
			$valid = rest_validate_value_from_schema( $value, $definition, $key );

			if ( is_wp_error( $valid ) ) {
				$valid->add_data( [ 'status' => 400 ] );

				return $valid;
			}

			$args[ $key ] = rest_sanitize_value_from_schema( $value, $definition, $key );
		}

		return $args;
	}

	/**
	 * Loads the admin file, image and media APIs, and the framework path constants, so
	 * tools can use them from any context.
	 *
	 * @return void
	 */
	private static function load_admin_file_apis() {
		// Tools run outside the admin from REST and CLI, where nothing has defined the
		// import temp paths yet.
		Settings_Framework::define_path_constants();

		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
		}
	}

	/**
	 * A new run id.
	 *
	 * @return string
	 */
	private static function generate_run_id(): string {
		return str_replace( '-', '', wp_generate_uuid4() );
	}

	/**
	 * Keeps a client supplied run id to the shape we generate.
	 *
	 * @param string $run_id The run id.
	 *
	 * @return string Empty when the id is not one of ours.
	 */
	private static function sanitize_run_id( string $run_id ): string {
		$run_id = preg_replace( '/[^a-f0-9]/', '', strtolower( $run_id ) );

		return strlen( (string) $run_id ) === 32 ? $run_id : '';
	}

	/**
	 * Normalises the calling context.
	 *
	 * @param string $context The raw context.
	 *
	 * @return string
	 */
	private static function sanitize_context( string $context ): string {
		return in_array( $context, [ 'ui', 'rest', 'cli' ], true ) ? $context : 'rest';
	}

	/**
	 * The page slug to report on the request. Only a UI run has a real one, and the
	 * bridge overrides it with the page that fired the action.
	 *
	 * @param string $product   The product key.
	 * @param string $context   The calling context.
	 * @param string $page_slug The page slug supplied by the caller.
	 *
	 * @return string
	 */
	private static function page_slug_for_context( string $product, string $context, string $page_slug = '' ): string {
		if ( '' !== $page_slug ) {
			return sanitize_key( $page_slug );
		}

		return 'ui' === $context ? Tool_Registry::default_page_slug( $product ) : '';
	}

	/**
	 * The state carried between the steps of a run.
	 *
	 * @param string $run_id The run id.
	 *
	 * @return array
	 */
	private static function get_run_state( string $run_id ): array {
		if ( '' === $run_id ) {
			return [ 'total' => 0, 'data' => [] ];
		}

		$state = get_transient( self::RUN_STATE_PREFIX . $run_id );

		if ( ! is_array( $state ) ) {
			return [ 'total' => 0, 'data' => [] ];
		}

		return [
			'total' => isset( $state['total'] ) ? (int) $state['total'] : 0,
			'data'  => isset( $state['data'] ) && is_array( $state['data'] ) ? $state['data'] : [],
		];
	}

	/**
	 * Stores the state carried to the next step of a run.
	 *
	 * @param string $run_id The run id.
	 * @param array  $state  The state.
	 *
	 * @return void
	 */
	private static function save_run_state( string $run_id, array $state ) {
		if ( '' === $run_id ) {
			return;
		}

		set_transient( self::RUN_STATE_PREFIX . $run_id, $state, self::RUN_STATE_TTL );
	}

	/**
	 * Drops a finished run's state.
	 *
	 * @param string $run_id The run id.
	 *
	 * @return void
	 */
	private static function clear_run_state( string $run_id ) {
		if ( '' !== $run_id ) {
			delete_transient( self::RUN_STATE_PREFIX . $run_id );
		}
	}
}

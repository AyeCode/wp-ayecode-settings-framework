<?php
/**
 * Tool CLI Command
 *
 * Runs a product's registered tools from WP-CLI. One instance is registered per
 * product, under that product's own command, e.g. `wp geodir tool run import_posts`.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Tool_Cli_Command {

	/**
	 * The product whose tools this command serves.
	 *
	 * @var string
	 */
	private $product;

	/**
	 * Constructor.
	 *
	 * @param string $product The product key.
	 */
	public function __construct( string $product ) {
		$this->product = $product;
	}

	/**
	 * Lists the registered tools.
	 *
	 * ## OPTIONS
	 *
	 * [--group=<group>]
	 * : Only list tools in this group.
	 *
	 * [--format=<format>]
	 * : Render output in a particular format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 *   - count
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp geodir tool list
	 *     wp geodir tool list --group=import --format=json
	 *
	 * @subcommand list
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 *
	 * @return void
	 */
	public function list_items( $args, $assoc_args ) {
		$group  = (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'group', '' );
		$format = (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' );
		$items  = [];

		foreach ( Tool_Registry::all( $this->product ) as $id => $tool ) {
			$described = $tool->describe();

			if ( empty( $described['cli'] ) ) {
				continue;
			}

			if ( '' !== $group && $group !== ( $described['group'] ?? '' ) ) {
				continue;
			}

			$items[] = [
				'id'          => $id,
				'name'        => $described['name'] ?? $id,
				'group'       => $described['group'] ?? '',
				'batched'     => ! empty( $described['batched'] ) ? 'yes' : 'no',
				'description' => $described['description'] ?? '',
			];
		}

		if ( empty( $items ) ) {
			\WP_CLI::log( __( 'No tools are registered.', 'ayecode-connect' ) );

			return;
		}

		\WP_CLI\Utils\format_items( $format, $items, [ 'id', 'name', 'group', 'batched', 'description' ] );
	}

	/**
	 * Shows a tool's description and its arguments.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : The tool id.
	 *
	 * [--format=<format>]
	 * : Render output in a particular format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp geodir tool describe import_posts
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 *
	 * @return void
	 */
	public function describe( $args, $assoc_args ) {
		$id   = isset( $args[0] ) ? (string) $args[0] : '';
		$tool = Tool_Registry::get( $this->product, $id );

		if ( ! $tool ) {
			\WP_CLI::error( sprintf( __( 'No tool named "%s" is registered.', 'ayecode-connect' ), $id ) );
		}

		$described = $tool->describe();
		$format    = (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' );

		\WP_CLI::log( sprintf( '%s (%s)', $described['name'] ?? $id, $id ) );

		if ( ! empty( $described['description'] ) ) {
			\WP_CLI::log( $described['description'] );
		}

		\WP_CLI::log( '' );

		$rows = [];

		foreach ( $tool->args_schema() as $key => $definition ) {
			$rows[] = [
				'argument'    => $key,
				'type'        => is_array( $definition ) && isset( $definition['type'] ) ? ( is_array( $definition['type'] ) ? implode( '|', $definition['type'] ) : $definition['type'] ) : 'string',
				'required'    => ! empty( $definition['required'] ) ? 'yes' : 'no',
				'default'     => isset( $definition['default'] ) ? $this->stringify( $definition['default'] ) : '',
				'description' => $definition['description'] ?? '',
			];
		}

		if ( empty( $rows ) ) {
			\WP_CLI::log( __( 'This tool takes no arguments.', 'ayecode-connect' ) );

			return;
		}

		\WP_CLI\Utils\format_items( $format, $rows, [ 'argument', 'type', 'required', 'default', 'description' ] );
	}

	/**
	 * Runs a tool to completion.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : The tool id.
	 *
	 * [--<field>=<value>]
	 * : Any argument declared by the tool's schema.
	 *
	 * [--file=<path>]
	 * : Path to a local file to feed the tool. It is copied into the framework's
	 * temp directory and passed to the tool as import_filename.
	 *
	 * [--single-step]
	 * : Run one step only and report where the run got to.
	 *
	 * [--step=<step>]
	 * : With --single-step, the step to run. Defaults to 0.
	 *
	 * [--run_id=<run_id>]
	 * : With --single-step, the run id reported by the previous step.
	 *
	 * [--yes]
	 * : Skip the confirmation prompt.
	 *
	 * ## EXAMPLES
	 *
	 *     wp geodir tool run rebuild_index --yes
	 *     wp geodir tool run import_posts --file=./posts.csv --overwrite=1 --yes
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 *
	 * @return void
	 */
	public function run( $args, $assoc_args ) {
		$id   = isset( $args[0] ) ? (string) $args[0] : '';
		$tool = Tool_Registry::get( $this->product, $id );

		if ( ! $tool ) {
			\WP_CLI::error( sprintf( __( 'No tool named "%s" is registered.', 'ayecode-connect' ), $id ) );
		}

		$described = $tool->describe();

		if ( isset( $described['cli'] ) && ! $described['cli'] ) {
			\WP_CLI::error( sprintf( __( 'The tool "%s" cannot be run from the command line.', 'ayecode-connect' ), $id ) );
		}

		$input = $this->map_args( $tool, $assoc_args );

		$file = (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'file', '' );

		if ( '' !== $file ) {
			$input['import_filename'] = $this->stage_file( $file );
		} elseif ( ! empty( $described['requires_file'] ) && empty( $input['import_filename'] ) ) {
			\WP_CLI::error( sprintf( __( 'The tool "%s" needs a file. Pass --file=<path>.', 'ayecode-connect' ), $id ) );
		}

		\WP_CLI::confirm( sprintf( __( 'Run "%s" on this site?', 'ayecode-connect' ), $described['name'] ?? $id ), $assoc_args );

		$single = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'single-step', false );

		if ( $single ) {
			$step   = (int) \WP_CLI\Utils\get_flag_value( $assoc_args, 'step', 0 );
			$run_id = (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'run_id', '' );

			$result = Tool_Runner::run( $this->product, $id, $input, $step, $run_id, 'cli' );
			$this->report( $result, $id );

			return;
		}

		$progress = null;
		$ticked   = 0;

		$on_step = function ( $result ) use ( &$progress, &$ticked, $described, $id ) {
			if ( empty( $described['batched'] ) ) {
				// The final message is reported once the run ends; only log the steps
				// a single shot tool takes on the way there.
				if ( $result->get_message() && ! $result->is_complete() ) {
					\WP_CLI::log( $result->get_message() );
				}

				return;
			}

			if ( null === $progress ) {
				$progress = \WP_CLI\Utils\make_progress_bar( $described['name'] ?? $id, 100 );
			}

			$target = $result->get_progress();

			while ( $ticked < $target ) {
				$progress->tick();
				$ticked++;
			}
		};

		// No time budget: the CLI is the one place a long run is welcome.
		$result = Tool_Runner::run_all( $this->product, $id, $input, $on_step, 0, 'cli' );

		if ( $progress ) {
			$progress->finish();
		}

		$this->report( $result, $id );
	}

	/**
	 * Prints the outcome of a run and sets the exit code.
	 *
	 * @param Tool_Result|\WP_Error $result The run result.
	 * @param string                $id     The tool id.
	 *
	 * @return void
	 */
	private function report( $result, string $id ) {
		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_message() );
		}

		if ( ! $result->is_success() ) {
			\WP_CLI::error( $result->get_message() ? $result->get_message() : sprintf( __( 'The tool "%s" failed.', 'ayecode-connect' ), $id ) );
		}

		$file = $result->get_file();

		if ( ! empty( $file['url'] ) ) {
			\WP_CLI::log( sprintf( __( 'File: %s', 'ayecode-connect' ), $file['url'] ) );
		}

		if ( ! $result->is_complete() ) {
			\WP_CLI::warning( sprintf(
				/* translators: 1: next step number, 2: run id */
				__( 'Run paused at step %1$d. Resume with --single-step --step=%1$d --run_id=%2$s.', 'ayecode-connect' ),
				(int) $result->get_next_step(),
				$result->get_run_id()
			) );

			return;
		}

		\WP_CLI::success( $result->get_message() ? $result->get_message() : __( 'Done.', 'ayecode-connect' ) );
	}

	/**
	 * Maps CLI flags onto the tool's declared arguments. Flags the schema does not
	 * declare are ignored, so a typo does not silently become an argument.
	 *
	 * @param Tool_Interface $tool       The tool.
	 * @param array          $assoc_args The flags.
	 *
	 * @return array
	 */
	private function map_args( Tool_Interface $tool, array $assoc_args ): array {
		$schema   = $tool->args_schema();
		$reserved = [ 'file', 'single-step', 'step', 'run_id', 'yes', 'format', 'group' ];
		$input    = [];

		if ( empty( $schema ) ) {
			foreach ( $assoc_args as $key => $value ) {
				if ( ! in_array( $key, $reserved, true ) ) {
					$input[ $key ] = $value;
				}
			}

			return $input;
		}

		foreach ( $schema as $key => $definition ) {
			// Accept both --my_arg and --my-arg.
			$dashed = str_replace( '_', '-', $key );

			if ( array_key_exists( $key, $assoc_args ) ) {
				$input[ $key ] = $assoc_args[ $key ];
			} elseif ( array_key_exists( $dashed, $assoc_args ) ) {
				$input[ $key ] = $assoc_args[ $dashed ];
			}
		}

		return $input;
	}

	/**
	 * Copies a local file into the framework's temp directory, using the same
	 * validation the browser uploader applies.
	 *
	 * @param string $path The local path.
	 *
	 * @return string The stored filename.
	 */
	private function stage_file( string $path ): string {
		$path = trim( $path );

		if ( ! file_exists( $path ) || ! is_readable( $path ) ) {
			\WP_CLI::error( sprintf( __( 'Cannot read the file: %s', 'ayecode-connect' ), $path ) );
		}

		$stored = Settings_Framework::store_temp_upload(
			Tool_Registry::default_page_slug( $this->product ),
			[
				'name'     => wp_basename( $path ),
				'tmp_name' => $path,
				'size'     => (int) filesize( $path ),
			],
			false
		);

		if ( is_wp_error( $stored ) ) {
			\WP_CLI::error( $stored->get_error_message() );
		}

		return $stored['filename'];
	}

	/**
	 * Flattens a schema default for display.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private function stringify( $value ): string {
		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}

		if ( is_scalar( $value ) ) {
			return (string) $value;
		}

		return (string) wp_json_encode( $value );
	}
}

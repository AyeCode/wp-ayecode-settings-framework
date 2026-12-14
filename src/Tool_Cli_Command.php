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

		$taken = $this->global_clashes( array_keys( $tool->args_schema() ) );

		if ( $taken ) {
			\WP_CLI::log(
				sprintf(
					/* translators: 1: argument names, 2: an example of the --input flag. */
					__( 'WP-CLI keeps these names for its own flags, so they cannot be sent as flags: %1$s. Send them with %2$s', 'ayecode-connect' ),
					implode( ', ', $taken ),
					"--input='" . wp_json_encode( array_fill_keys( $taken, '...' ) ) . "'"
				)
			);
			\WP_CLI::log( '' );
		}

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
	 * : Any argument declared by the tool's schema. An argument of type object or
	 * array takes JSON, and an array also takes a comma separated list.
	 *
	 * [--input=<json>]
	 * : The tool's arguments as one JSON object of name to value. The only way to
	 * send an argument named like a WP-CLI global flag, such as prompt or context.
	 * An argument also given as its own flag takes the flag's value.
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
	 * [--format=<format>]
	 * : With json, print the tool's final result as one line of JSON and nothing
	 * else: no progress bar, no messages. The exit code is 1 when the result is a
	 * failure.
	 *
	 * [--result-file=<path>]
	 * : Also write the final result to this file as JSON. Scripts should read the
	 * file, since anything else that prints to stdout breaks a pipe.
	 *
	 * ## EXAMPLES
	 *
	 *     wp geodir tool run rebuild_index --yes
	 *     wp geodir tool run import_posts --file=./posts.csv --overwrite=1 --yes
	 *     wp geodir tool run blueprint_apply --file=./site.json --options='{"sample_listings":false}' --yes --result-file=/tmp/apply.json
	 *     wp geodir tool run blueprint_generate --input='{"prompt":"Dog friendly cafes in Glasgow","context":{"location":"Glasgow"}}' --yes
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
		$json  = 'json' === (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'format', '' );
		$save  = (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'result-file', '' );

		$file = (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'file', '' );

		$staged = '';

		if ( '' !== $file ) {
			$input['import_filename'] = $this->stage_file( $file );
			$staged                   = AYECODE_SF_IMPORT_TEMP_DIR . Tool_Registry::default_page_slug( $this->product ) . '/' . $input['import_filename'];
		} elseif ( ! empty( $described['requires_file'] ) && empty( $input['import_filename'] ) ) {
			\WP_CLI::error( sprintf( __( 'The tool "%s" needs a file. Pass --file=<path>.', 'ayecode-connect' ), $id ) );
		}

		\WP_CLI::confirm( sprintf( __( 'Run "%s" on this site?', 'ayecode-connect' ), $described['name'] ?? $id ), $assoc_args );

		$single = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'single-step', false );

		if ( $single ) {
			$step   = (int) \WP_CLI\Utils\get_flag_value( $assoc_args, 'step', 0 );
			$run_id = (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'run_id', '' );

			$result = Tool_Runner::run( $this->product, $id, $input, $step, $run_id, 'cli' );
			$this->report( $result, $id, $json, $save );

			return;
		}

		$progress = null;
		$ticked   = 0;

		$on_step = function ( $result ) use ( &$progress, &$ticked, $described, $id, $json ) {
			// JSON output is the final result and nothing else.
			if ( $json ) {
				return;
			}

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

		// The run is over, so the copy made for it has done its job. A single step
		// run keeps its copy for the steps still to come; the daily clean up takes it.
		if ( '' !== $staged && is_file( $staged ) ) {
			wp_delete_file( $staged );
		}

		$this->report( $result, $id, $json, $save );
	}

	/**
	 * Prints the outcome of a run and sets the exit code.
	 *
	 * @param Tool_Result|\WP_Error $result The run result.
	 * @param string                $id     The tool id.
	 * @param bool                  $json   Print the result as one line of JSON and nothing else.
	 * @param string                $save   A path to also write the result to, as JSON.
	 *
	 * @return void
	 */
	private function report( $result, string $id, bool $json = false, string $save = '' ) {
		$data = $this->result_data( $result );

		if ( '' !== $save ) {
			$this->write_result( $save, $data, $json );
		}

		if ( $json ) {
			// Straight to stdout: WP_CLI::line() is the one output call --quiet leaves alone.
			\WP_CLI::line( (string) wp_json_encode( $data ) );

			if ( empty( $data['success'] ) ) {
				\WP_CLI::halt( 1 );
			}

			return;
		}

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
	 * The result as scripts read it: Tool_Result::to_array(), the same shape REST
	 * returns. An error from the runner itself is given that shape too.
	 *
	 * @param Tool_Result|\WP_Error $result The run result.
	 *
	 * @return array
	 */
	private function result_data( $result ): array {
		if ( is_wp_error( $result ) ) {
			return [
				'success' => false,
				'message' => $result->get_error_message(),
				'code'    => (string) $result->get_error_code(),
			];
		}

		return $result->to_array();
	}

	/**
	 * Writes the result to a file, pretty printed.
	 *
	 * @param string $path  Where to write.
	 * @param array  $data  The result.
	 * @param bool   $quiet True when nothing but the result may be printed.
	 *
	 * @return void
	 */
	private function write_result( string $path, array $data, bool $quiet ) {
		$encoded = wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A path the person running the command chose, on their own machine.
		if ( false === $encoded || false === file_put_contents( $path, $encoded . "\n" ) ) {
			// To stderr, so JSON on stdout stays clean. Not fatal: the run itself is over.
			/* translators: %s: file path. */
			\WP_CLI::warning( sprintf( __( 'Could not write the result to %s.', 'ayecode-connect' ), $path ) );

			return;
		}

		if ( ! $quiet ) {
			/* translators: %s: file path. */
			\WP_CLI::log( sprintf( __( 'Result: %s', 'ayecode-connect' ), $path ) );
		}
	}

	/**
	 * Reads a flag for an argument the schema types as an object or an array. The
	 * shell only passes strings, so these arrive as JSON, and a list may also be
	 * written with commas. Anything else is handed on as it came, and the schema
	 * check reports it.
	 *
	 * @param mixed $value      The flag's value.
	 * @param mixed $definition The argument's schema.
	 *
	 * @return mixed
	 */
	private function decode_arg( $value, $definition ) {
		if ( ! is_string( $value ) || ! is_array( $definition ) || empty( $definition['type'] ) ) {
			return $value;
		}

		$types = (array) $definition['type'];

		if ( ! array_intersect( [ 'object', 'array' ], $types ) ) {
			return $value;
		}

		$decoded = json_decode( $value, true );

		if ( is_array( $decoded ) ) {
			return $decoded;
		}

		if ( in_array( 'array', $types, true ) ) {
			return array_values( array_filter( array_map( 'trim', explode( ',', $value ) ), 'strlen' ) );
		}

		return $value;
	}

	/**
	 * Maps CLI flags onto the tool's declared arguments. Flags the schema does not
	 * declare are ignored, so a typo does not silently become an argument.
	 *
	 * --input is read first and a plain flag for the same argument wins, as the
	 * more specific thing typed. Its values are already typed, so they go to the
	 * schema check as they are.
	 *
	 * @param Tool_Interface $tool       The tool.
	 * @param array          $assoc_args The flags.
	 *
	 * @return array
	 */
	private function map_args( Tool_Interface $tool, array $assoc_args ): array {
		$schema   = $tool->args_schema();
		$reserved = [ 'file', 'single-step', 'step', 'run_id', 'yes', 'format', 'result-file', 'group', 'input' ];
		$input    = $this->read_input( $assoc_args );

		if ( empty( $schema ) ) {
			foreach ( $assoc_args as $key => $value ) {
				if ( ! in_array( $key, $reserved, true ) ) {
					$input[ $key ] = $value;
				}
			}

			return $input;
		}

		$unknown = array_diff( array_keys( $input ), array_keys( $schema ) );

		if ( $unknown ) {
			\WP_CLI::error(
				sprintf(
					/* translators: %s: argument names. */
					__( '--input names arguments this tool does not take: %s', 'ayecode-connect' ),
					implode( ', ', $unknown )
				)
			);
		}

		foreach ( $schema as $key => $definition ) {
			// Accept both --my_arg and --my-arg.
			$dashed = str_replace( '_', '-', $key );

			// These belong to the command, whatever a tool calls its arguments.
			if ( in_array( $key, $reserved, true ) ) {
				continue;
			}

			if ( array_key_exists( $key, $assoc_args ) ) {
				$input[ $key ] = $this->decode_arg( $assoc_args[ $key ], $definition );
			} elseif ( array_key_exists( $dashed, $assoc_args ) ) {
				$input[ $key ] = $this->decode_arg( $assoc_args[ $dashed ], $definition );
			}
		}

		return $input;
	}

	/**
	 * Reads --input: every tool argument as one JSON object, so an argument can be
	 * sent whatever it is called. WP-CLI takes its global flags (--prompt, --context,
	 * --user and the rest) for itself before the command sees them.
	 *
	 * @param array $assoc_args The flags.
	 *
	 * @return array Argument name to value. Empty when the flag was not given.
	 */
	private function read_input( array $assoc_args ): array {
		if ( ! array_key_exists( 'input', $assoc_args ) ) {
			return [];
		}

		$raw = $assoc_args['input'];

		// An object, not a list or a bare value: `{}` and `[]` both decode to an
		// empty array, so the type is read before the values are.
		if ( ! is_string( $raw ) || ! is_object( json_decode( $raw ) ) ) {
			\WP_CLI::error( __( '--input must be a JSON object of argument name to value, for example --input=\'{"name":"value"}\'.', 'ayecode-connect' ) );
		}

		return (array) json_decode( $raw, true );
	}

	/**
	 * The arguments, of those given, that WP-CLI would take for one of its own
	 * global flags, in either spelling: --skip_plugins is also --skip-plugins.
	 *
	 * @param string[] $keys Argument names.
	 *
	 * @return string[]
	 */
	private function global_clashes( array $keys ): array {
		// Handled before any command runs, and not in the spec.
		$globals = [ 'help' ];

		foreach ( \WP_CLI::get_configurator()->get_spec() as $name => $details ) {
			if ( false !== ( $details['runtime'] ?? false ) ) {
				$globals[] = (string) $name;
			}
		}

		return array_values(
			array_filter(
				$keys,
				static function ( $key ) use ( $globals ) {
					return in_array( (string) $key, $globals, true ) || in_array( str_replace( '_', '-', (string) $key ), $globals, true );
				}
			)
		);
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

<?php
/**
 * Blueprint Apply Tool
 *
 * Applies a blueprint to the site in batches. Send the blueprint as the `blueprint`
 * argument (REST, the admin UI) or as an uploaded JSON file (the CLI --file flag,
 * the upload route). The first step validates and plans; the run is stored on the
 * server, so later steps carry nothing but the run id.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Blueprint_Apply_Tool extends Abstract_Tool {

	protected $action  = 'blueprint_apply';
	protected $group   = 'blueprint';
	protected $batched = true;

	/**
	 * Seconds one step keeps working before it hands back. Short, so whoever is
	 * watching sees the bar move and most items named as they go in, and well
	 * inside any request timeout.
	 */
	const TIME_BUDGET = 1;

	/**
	 * @inheritdoc
	 */
	public function describe(): array {
		return array_merge(
			parent::describe(),
			[
				'name'        => __( 'Apply blueprint', 'ayecode-connect' ),
				'description' => __( 'Builds the site a blueprint describes. Everything it creates is recorded and can be removed with blueprint_undo.', 'ayecode-connect' ),
			]
		);
	}

	/**
	 * @inheritdoc
	 */
	public function args_schema(): array {
		return [
			'blueprint'       => [
				'type'        => 'object',
				'description' => __( 'The blueprint. Leave out when sending a file.', 'ayecode-connect' ),
			],
			'import_filename' => [
				'type'              => 'string',
				'description'       => __( 'An uploaded blueprint JSON file, as an alternative to the blueprint argument.', 'ayecode-connect' ),
				'sanitize_callback' => 'sanitize_file_name',
			],
			'dry_run'         => [
				'type'        => 'boolean',
				'description' => __( 'Validate and report the plan without changing anything.', 'ayecode-connect' ),
				'default'     => false,
			],
			'options'         => [
				'type'        => 'object',
				'description' => __( 'Choices a blueprint leaves to whoever applies it, for example activate_theme. Also carries review edits: set (dot path to new value) and exclude (dot paths to leave out).', 'ayecode-connect' ),
				'default'     => [],
			],
		];
	}

	/**
	 * @inheritdoc
	 */
	public function run( Tool_Request $request ): Tool_Result {
		$product = $request->get_product();

		if ( 0 === $request->get_step() ) {
			$blueprint = self::read_blueprint( $request );

			if ( is_wp_error( $blueprint ) ) {
				return $this->failed( $blueprint->get_error_message(), (string) $blueprint->get_error_code() );
			}

			if ( $request->get_arg( 'dry_run', false ) ) {
				$preview = Blueprint_Runner::preview( $product, $blueprint, (array) $request->get_arg( 'options', [] ) );

				return is_wp_error( $preview )
					? $this->failed( $preview->get_error_message(), (string) $preview->get_error_code() )
					: $this->done( __( 'The blueprint is valid. Nothing was changed.', 'ayecode-connect' ), $preview );
			}

			$run = Blueprint_Runner::start( $product, $blueprint, (array) $request->get_arg( 'options', [] ) );

			if ( is_wp_error( $run ) ) {
				return $this->failed( $run->get_error_message(), (string) $run->get_error_code() );
			}

			if ( 0 === $run->get_total() ) {
				$run->delete();

				return $this->done( __( 'The blueprint has nothing to apply.', 'ayecode-connect' ) );
			}

			return $this->step(
				__( 'Getting ready', 'ayecode-connect' ),
				1,
				0,
				$run->get_total(),
				// Server authored state: the runner hands it back on every later
				// step, so the blueprint itself is never sent twice.
				[
					'blueprint_run' => $run->get_id(),
					'blueprint'     => null,
				]
			);
		}

		$run = Blueprint_Run::load( (string) $request->get_arg( 'blueprint_run', '' ) );

		if ( ! $run || $run->get( 'product' ) !== $product ) {
			return $this->failed( __( 'The blueprint run could not be found. Start again.', 'ayecode-connect' ), 'asf_blueprint_run_missing' );
		}

		$started = microtime( true );

		do {
			$recorded = count( (array) $run->get( 'records' ) );
			$progress = Blueprint_Runner::step( $run );
		} while ( ! $progress['done'] && ! self::changed_code( $run, $recorded ) && ( microtime( true ) - $started ) < self::TIME_BUDGET );

		if ( ! $progress['done'] ) {
			// Progress is counted in weighted units, so the bar moves at an even
			// pace through quick sections and slow ones alike.
			$result = $this->step( $progress['label'], $request->get_step() + 1, $progress['work_done'], $progress['work_total'], [ 'detail' => $progress['detail'] ] );

			return self::changed_code( $run, $recorded ) ? $result->require_fresh_request() : $result;
		}

		/**
		 * Filters where to send someone once a blueprint is applied.
		 *
		 * A blueprint can change addresses, so an address worked out before the
		 * run may no longer exist. Empty leaves the caller's own choice in place.
		 *
		 * @param string        $url The address. Empty by default.
		 * @param Blueprint_Run $run The finished run.
		 */
		$done_url = (string) apply_filters( 'ayecode_blueprint_done_url', '', $run );

		return $this->done(
			__( 'Your site is ready.', 'ayecode-connect' ),
			array_filter(
				[
					'blueprint_run' => $run->get_id(),
					'created'       => $run->count_records(),
					'skipped'       => (array) $run->get( 'skipped' ),
					'done_url'      => esc_url_raw( $done_url ),
				],
				static function ( $value ) {
					return '' !== $value;
				}
			)
		);
	}

	/**
	 * Whether the step just taken activated a plugin or switched theme.
	 *
	 * Code that became active during this PHP request is not loaded in it, so its
	 * hooks are missing. The design section asks a builder plugin to apply the
	 * design, and the product sections may need an addon the blueprint installed.
	 * Handing back here lets the next step start in a fresh request with all of it
	 * loaded. WP-CLI drives every step in one process, so there the plugins have to
	 * be active before the run starts.
	 *
	 * @param Blueprint_Run $run      The run.
	 * @param int           $recorded How many records the run held before the step.
	 *
	 * @return bool
	 */
	private static function changed_code( Blueprint_Run $run, int $recorded ): bool {
		foreach ( array_slice( (array) $run->get( 'records' ), $recorded ) as $record ) {
			if ( in_array( $record['section'] ?? '', [ 'plugins', 'theme' ], true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The blueprint from the request: the argument, or the uploaded file.
	 *
	 * @param Tool_Request $request The request.
	 *
	 * @return array|\WP_Error
	 */
	public static function read_blueprint( Tool_Request $request ) {
		$blueprint = $request->get_arg( 'blueprint' );

		if ( is_array( $blueprint ) && $blueprint ) {
			return $blueprint;
		}

		$path = $request->get_file_path();

		if ( '' === $path ) {
			return new \WP_Error( 'asf_blueprint_missing', __( 'No blueprint was sent.', 'ayecode-connect' ) );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local upload already confined to the import directory.
		$decoded = json_decode( (string) file_get_contents( $path ), true );

		if ( ! is_array( $decoded ) ) {
			return new \WP_Error( 'asf_blueprint_not_json', __( 'The file is not valid JSON.', 'ayecode-connect' ) );
		}

		return $decoded;
	}
}

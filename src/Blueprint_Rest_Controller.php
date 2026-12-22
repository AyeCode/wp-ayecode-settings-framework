<?php
/**
 * Blueprint REST Controller
 *
 * One route per blueprint operation on the product's own namespace, so an agent
 * or a script builds a site without the setup screen: read the schema, apply a
 * blueprint (or check one with dry_run), and undo a run. Each route runs the
 * blueprint tool of the same name, so the work is never written twice; what the
 * routes add is a real argument schema per operation, which the abilities bridge
 * reads, in place of the tools route's single untyped `args`.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Blueprint_Rest_Controller {

	/**
	 * Seconds one request keeps applying before it hands back a partial result.
	 */
	const TIME_BUDGET = 20;

	/**
	 * The product whose blueprints this controller serves.
	 *
	 * @var string
	 */
	private $product;

	/**
	 * The REST namespace, e.g. 'geodir/v3'.
	 *
	 * @var string
	 */
	private $namespace;

	/**
	 * Constructor.
	 *
	 * @param string $product   The product key.
	 * @param string $namespace The product's REST namespace.
	 */
	public function __construct( string $product, string $namespace ) {
		$this->product   = $product;
		$this->namespace = trim( $namespace, '/' );
	}

	/**
	 * Registers the routes for a product once its REST namespace is known.
	 *
	 * @param string $product The product key.
	 *
	 * @return void
	 */
	public static function hook( string $product ) {
		add_action(
			'rest_api_init',
			static function () use ( $product ) {
				$namespace = (string) Tool_Registry::meta_value( $product, 'rest_namespace', '' );

				if ( '' !== $namespace ) {
					( new self( $product, $namespace ) )->register_routes();
				}
			}
		);
	}

	/**
	 * Registers the blueprint routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/blueprint/schema',
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_schema' ],
					'permission_callback' => [ $this, 'permissions_check' ],
					'args'                => [],
				],
			]
		);

		register_rest_route(
			$this->namespace,
			'/blueprint/apply',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'apply' ],
					'permission_callback' => [ $this, 'permissions_check' ],
					'args'                => array_merge(
						[
							'blueprint' => [
								'type'        => 'object',
								'description' => __( 'The blueprint, as the blueprint schema describes it. Required to start; leave out when continuing a run.', 'ayecode-connect' ),
							],
							'dry_run'   => [
								'type'        => 'boolean',
								'default'     => false,
								'description' => __( 'Validate the blueprint and report what it would create, without changing anything.', 'ayecode-connect' ),
							],
							'options'   => [
								'type'        => 'object',
								'default'     => [],
								'description' => __( 'Choices for this run. exclude lists dot paths of the blueprint to leave out, for example theme, plugins and design to keep the current look. set maps dot paths to new values.', 'ayecode-connect' ),
								'properties'  => [
									'exclude' => [
										'type'  => 'array',
										'items' => [ 'type' => 'string' ],
									],
									'set'     => [
										'type' => 'object',
									],
								],
							],
						],
						self::continue_args()
					),
				],
			]
		);

		register_rest_route(
			$this->namespace,
			'/blueprint/undo',
			[
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'undo' ],
					'permission_callback' => [ $this, 'permissions_check' ],
					'args'                => array_merge(
						[
							'blueprint_run' => [
								'type'        => 'string',
								'default'     => '',
								'description' => __( 'The run to undo, as blueprint/apply returned it. Leave out for the most recent run.', 'ayecode-connect' ),
							],
							'all'           => [
								'type'        => 'boolean',
								'default'     => false,
								'description' => __( 'Undo every run, newest first, so the site is as it was before the first one.', 'ayecode-connect' ),
							],
							'keep'          => [
								'type'        => 'array',
								'items'       => [ 'type' => 'string' ],
								'default'     => [],
								'description' => __( 'Section keys whose work stays, for example design, theme and plugins to remove the sample content and keep the look. What is kept can no longer be undone.', 'ayecode-connect' ),
							],
						],
						self::continue_args()
					),
				],
			]
		);
	}

	/**
	 * The arguments that continue a run that handed back before it finished.
	 *
	 * @return array
	 */
	private static function continue_args(): array {
		return [
			'step'   => [
				'type'        => 'integer',
				'default'     => 0,
				'minimum'     => 0,
				'description' => __( 'Leave out to start. While a response has complete false, send its next_step here.', 'ayecode-connect' ),
			],
			'run_id' => [
				'type'        => 'string',
				'default'     => '',
				'description' => __( 'Leave out to start. While a response has complete false, send its run_id here.', 'ayecode-connect' ),
			],
		];
	}

	/**
	 * Capability check for every blueprint route.
	 *
	 * @return bool|\WP_Error
	 */
	public function permissions_check() {
		if ( ! current_user_can( Tool_Registry::capability( $this->product ) ) ) {
			return new \WP_Error(
				'asf_blueprint_forbidden',
				__( 'You are not allowed to build this site from a blueprint.', 'ayecode-connect' ),
				[ 'status' => rest_authorization_required_code() ]
			);
		}

		return true;
	}

	/**
	 * The JSON schema a blueprint for this product follows.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_schema() {
		$result = Tool_Runner::run( $this->product, 'blueprint_schema', [], 0, '', 'rest' );

		if ( is_wp_error( $result ) || ! $result->is_success() ) {
			return $this->failure( $result );
		}

		return rest_ensure_response( (array) ( $result->get_data()['schema'] ?? [] ) );
	}

	/**
	 * Applies a blueprint, or continues applying one.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function apply( $request ) {
		$input = [
			'dry_run' => rest_sanitize_boolean( $request->get_param( 'dry_run' ) ),
			'options' => (array) $request->get_param( 'options' ),
		];

		$blueprint = $request->get_param( 'blueprint' );

		if ( is_array( $blueprint ) && $blueprint ) {
			$input['blueprint'] = $blueprint;
		}

		return $this->run_steps( 'blueprint_apply', $input, $request );
	}

	/**
	 * Removes what a blueprint run created, or continues removing it.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function undo( $request ) {
		return $this->run_steps(
			'blueprint_undo',
			[
				'blueprint_run' => (string) $request->get_param( 'blueprint_run' ),
				'all'           => rest_sanitize_boolean( $request->get_param( 'all' ) ),
				'keep'          => array_map( 'sanitize_key', (array) $request->get_param( 'keep' ) ),
			],
			$request
		);
	}

	/**
	 * Runs as many steps of a tool as one request allows.
	 *
	 * @param string           $id      The tool id.
	 * @param array            $input   The tool's arguments.
	 * @param \WP_REST_Request $request The request, for step and run_id.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function run_steps( string $id, array $input, $request ) {
		$result = Tool_Runner::run_all(
			$this->product,
			$id,
			$input,
			null,
			self::TIME_BUDGET,
			'rest',
			(int) $request->get_param( 'step' ),
			(string) $request->get_param( 'run_id' )
		);

		if ( is_wp_error( $result ) || ! $result->is_success() ) {
			return $this->failure( $result );
		}

		$payload             = $result->to_array();
		$payload['complete'] = $result->is_complete();

		return rest_ensure_response( $payload );
	}

	/**
	 * A failed run as a REST error. A tool failure is the request's fault (a
	 * blueprint that does not validate, a run that is gone), so it is a 400.
	 *
	 * @param Tool_Result|\WP_Error $result The failed result.
	 *
	 * @return \WP_Error
	 */
	private function failure( $result ): \WP_Error {
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$code = $result->get_code();

		return new \WP_Error(
			0 === strpos( $code, 'asf_' ) ? $code : 'asf_blueprint_failed',
			$result->get_message() ? $result->get_message() : __( 'The blueprint could not be applied.', 'ayecode-connect' ),
			array_merge( $result->to_array(), [ 'status' => 400 ] )
		);
	}
}

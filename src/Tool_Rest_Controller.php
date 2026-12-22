<?php
/**
 * Tool REST Controller
 *
 * Exposes a product's registered tools on that product's own REST namespace. One
 * controller is built per product, so routes read as /geodirectory/v2/tools rather
 * than sitting under a framework namespace nobody would think to look in.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Tool_Rest_Controller {

	/**
	 * The product whose tools this controller serves.
	 *
	 * @var string
	 */
	private $product;

	/**
	 * The REST namespace, e.g. 'geodirectory/v2'.
	 *
	 * @var string
	 */
	private $namespace;

	/**
	 * The route base beneath the namespace.
	 *
	 * @var string
	 */
	private $rest_base = 'tools';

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
	 * Registers the tool routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route( $this->namespace, '/' . $this->rest_base, [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_items' ],
				'permission_callback' => [ $this, 'permissions_check' ],
				'args'                => [
					'group' => [
						'type'        => 'string',
						'description' => __( 'Only return tools in this group.', 'ayecode-connect' ),
					],
				],
			],
		] );

		register_rest_route( $this->namespace, '/' . $this->rest_base . '/(?P<id>[\w-]+)', [
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_item' ],
				'permission_callback' => [ $this, 'permissions_check' ],
				'args'                => [
					'id' => [
						'type'        => 'string',
						'required'    => true,
						'description' => __( 'The tool id.', 'ayecode-connect' ),
					],
				],
			],
		] );

		register_rest_route( $this->namespace, '/' . $this->rest_base . '/(?P<id>[\w-]+)/run', [
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'run_item' ],
				'permission_callback' => [ $this, 'permissions_check' ],
				'args'                => [
					'id'     => [
						'type'        => 'string',
						'required'    => true,
						'description' => __( 'The tool id.', 'ayecode-connect' ),
					],
					'args'   => [
						'type'        => [ 'object', 'string' ],
						'description' => __( 'The options of the tool, by name, as the tool lists them. A multipart request sends them JSON encoded.', 'ayecode-connect' ),
					],
					'step'   => [
						'type'        => 'integer',
						'default'     => 0,
						'minimum'     => 0,
						'description' => __( 'The step to run, zero starts a new run.', 'ayecode-connect' ),
					],
					'run_id' => [
						'type'        => 'string',
						'default'     => '',
						'description' => __( 'The run id returned by the previous step.', 'ayecode-connect' ),
					],
					'all'    => [
						'type'        => 'boolean',
						'default'     => false,
						'description' => __( 'Run as many steps as one request can. It stops early when time runs out or a step activated a plugin or theme; then complete is false, and the run continues from next_step with the same run_id.', 'ayecode-connect' ),
					],
				],
			],
		] );

		register_rest_route( $this->namespace, '/' . $this->rest_base . '/upload', [
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'upload_file' ],
				'permission_callback' => [ $this, 'permissions_check' ],
				'args'                => [
					'page_slug' => [
						'type'        => 'string',
						'default'     => '',
						'description' => __( 'The settings page the upload belongs to.', 'ayecode-connect' ),
					],
				],
			],
		] );
	}

	/**
	 * Capability check for every tool route.
	 *
	 * @return bool|\WP_Error
	 */
	public function permissions_check() {
		$capability = Tool_Registry::capability( $this->product );

		if ( ! current_user_can( $capability ) ) {
			return new \WP_Error(
				'asf_tool_forbidden',
				__( 'You are not allowed to run tools on this site.', 'ayecode-connect' ),
				[ 'status' => rest_authorization_required_code() ]
			);
		}

		return true;
	}

	/**
	 * Lists the product's tools.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_items( $request ) {
		$group = (string) $request->get_param( 'group' );
		$items = [];

		foreach ( Tool_Registry::all( $this->product ) as $id => $tool ) {
			$described = $this->describe_tool( $id, $tool );

			if ( '' !== $group && $group !== ( $described['group'] ?? '' ) ) {
				continue;
			}

			$items[] = $described;
		}

		return rest_ensure_response( $items );
	}

	/**
	 * Returns one tool's description and argument schema.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_item( $request ) {
		$id   = (string) $request->get_param( 'id' );
		$tool = Tool_Registry::get( $this->product, $id );

		if ( ! $tool ) {
			return $this->not_found( $id );
		}

		return rest_ensure_response( $this->describe_tool( $id, $tool ) );
	}

	/**
	 * Runs a tool, either one step or the whole thing.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function run_item( $request ) {
		$id = (string) $request->get_param( 'id' );

		if ( ! Tool_Registry::has( $this->product, $id ) ) {
			return $this->not_found( $id );
		}

		$args = $request->get_param( 'args' );

		if ( is_string( $args ) ) {
			// Multipart bodies cannot nest, so the args arrive JSON encoded.
			$decoded = json_decode( $args, true );
			$args    = is_array( $decoded ) ? $decoded : [];
		}

		if ( ! is_array( $args ) ) {
			$args = [];
		}

		$step   = (int) $request->get_param( 'step' );
		$run_id = (string) $request->get_param( 'run_id' );
		$all    = rest_sanitize_boolean( $request->get_param( 'all' ) );

		if ( $all ) {
			$result = Tool_Runner::run_all( $this->product, $id, $args, null, 20, 'rest', $step, $run_id );
		} else {
			$result = Tool_Runner::run( $this->product, $id, $args, $step, $run_id, 'rest' );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$payload = $result->to_array();

		if ( ! $result->is_success() ) {
			return new \WP_Error(
				'asf_tool_failed',
				$result->get_message() ? $result->get_message() : __( 'The tool reported a failure.', 'ayecode-connect' ),
				array_merge( $payload, [ 'status' => 500 ] )
			);
		}

		$payload['id'] = $id;

		// One field to loop on, whether one step was asked for or all of them: while
		// it is false, POST again with next_step as step and the same run_id.
		$payload['complete'] = $result->is_complete();

		return rest_ensure_response( $payload );
	}

	/**
	 * Accepts an import file, storing it exactly where the admin uploader does so a
	 * REST or CLI run and a browser run see the same temp directory.
	 *
	 * @param \WP_REST_Request $request The request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function upload_file( $request ) {
		$files = $request->get_file_params();

		if ( empty( $files['import_file'] ) && ! empty( $files['file'] ) ) {
			$files['import_file'] = $files['file'];
		}

		if ( empty( $files['import_file'] ) ) {
			return new \WP_Error(
				'asf_tool_no_file',
				__( 'No file was uploaded.', 'ayecode-connect' ),
				[ 'status' => 400 ]
			);
		}

		$page_slug = (string) $request->get_param( 'page_slug' );

		if ( '' === $page_slug || ! Tool_Registry::owns_page( $this->product, $page_slug ) ) {
			$page_slug = Tool_Registry::default_page_slug( $this->product );
		}

		$stored = Settings_Framework::store_temp_upload( $page_slug, $files['import_file'] );

		if ( is_wp_error( $stored ) ) {
			return $stored;
		}

		return rest_ensure_response( [
			'import_filename' => $stored['filename'],
			'filename'        => $stored['filename'],
			'size'            => $stored['size'],
			'mime'            => $stored['mime'],
			'message'         => $stored['message'],
		] );
	}

	/**
	 * Builds the listing entry for a tool.
	 *
	 * @param string         $id   The tool id.
	 * @param Tool_Interface $tool The tool.
	 *
	 * @return array
	 */
	private function describe_tool( string $id, Tool_Interface $tool ): array {
		$described = $tool->describe();

		$described['id']     = $id;
		$described['action'] = ! empty( $described['action'] ) ? $described['action'] : $id;
		$described['args']   = $tool->args_schema();

		return $described;
	}

	/**
	 * The standard not-found error.
	 *
	 * @param string $id The tool id that was asked for.
	 *
	 * @return \WP_Error
	 */
	private function not_found( string $id ): \WP_Error {
		return new \WP_Error(
			'asf_tool_not_found',
			sprintf( __( 'No tool named "%s" is registered.', 'ayecode-connect' ), $id ),
			[ 'status' => 404 ]
		);
	}
}

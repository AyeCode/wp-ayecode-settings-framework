<?php
/**
 * Blueprint Validate Tool
 *
 * Checks a blueprint against the product's schema and the sections' own rules, and
 * reports what applying it would do. Changes nothing.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Blueprint_Validate_Tool extends Abstract_Tool {

	protected $action = 'blueprint_validate';
	protected $group  = 'blueprint';

	/**
	 * @inheritdoc
	 */
	public function describe(): array {
		return array_merge(
			parent::describe(),
			[
				'name'        => __( 'Validate blueprint', 'ayecode-connect' ),
				'description' => __( 'Checks a blueprint and reports the plan, and what would be left out, without changing anything.', 'ayecode-connect' ),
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
		];
	}

	/**
	 * @inheritdoc
	 */
	public function run( Tool_Request $request ): Tool_Result {
		$blueprint = Blueprint_Apply_Tool::read_blueprint( $request );

		if ( is_wp_error( $blueprint ) ) {
			return $this->failed( $blueprint->get_error_message(), (string) $blueprint->get_error_code() );
		}

		$preview = Blueprint_Runner::preview( $request->get_product(), $blueprint );

		if ( is_wp_error( $preview ) ) {
			return $this->failed( $preview->get_error_message(), (string) $preview->get_error_code() );
		}

		return $this->done( __( 'The blueprint is valid.', 'ayecode-connect' ), $preview );
	}
}

<?php
/**
 * Blueprint Schema Tool
 *
 * Returns the JSON Schema this site validates blueprints against: the generic base
 * plus every registered product section. Anything that writes blueprints, such as
 * an exporter or an AI service, reads the schema from here.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Blueprint_Schema_Tool extends Abstract_Tool {

	protected $action = 'blueprint_schema';
	protected $group  = 'blueprint';

	/**
	 * @inheritdoc
	 */
	public function describe(): array {
		return array_merge(
			parent::describe(),
			[
				'name'        => __( 'Blueprint schema', 'ayecode-connect' ),
				'description' => __( 'Returns the JSON Schema blueprints are validated against on this site.', 'ayecode-connect' ),
			]
		);
	}

	/**
	 * @inheritdoc
	 */
	public function run( Tool_Request $request ): Tool_Result {
		$schema = Blueprint_Schema::for_product( $request->get_product() );

		if ( empty( $schema ) ) {
			return $this->failed( __( 'The blueprint schema could not be loaded.', 'ayecode-connect' ), 'asf_blueprint_no_schema' );
		}

		return $this->done( '', [ 'schema' => $schema ] );
	}
}

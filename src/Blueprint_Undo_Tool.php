<?php
/**
 * Blueprint Undo Tool
 *
 * Removes what a blueprint run created and restores the options it changed. It
 * touches only what the run recorded and what still carries the run's stamp.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Blueprint_Undo_Tool extends Abstract_Tool {

	protected $action  = 'blueprint_undo';
	protected $group   = 'blueprint';
	protected $batched = true;

	/**
	 * @inheritdoc
	 */
	public function describe(): array {
		return array_merge(
			parent::describe(),
			[
				'name'        => __( 'Undo blueprint', 'ayecode-connect' ),
				'description' => __( 'Removes everything a blueprint run created and nothing else.', 'ayecode-connect' ),
			]
		);
	}

	/**
	 * @inheritdoc
	 */
	public function args_schema(): array {
		return [
			'blueprint_run' => [
				'type'        => 'string',
				'description' => __( 'The run to undo. Defaults to the most recent one.', 'ayecode-connect' ),
				'default'     => '',
			],
		];
	}

	/**
	 * @inheritdoc
	 */
	public function run( Tool_Request $request ): Tool_Result {
		$product = $request->get_product();
		$id      = (string) $request->get_arg( 'blueprint_run', '' );
		$run     = '' !== $id ? Blueprint_Run::load( $id ) : Blueprint_Run::latest( $product );

		if ( ! $run || $run->get( 'product' ) !== $product ) {
			return $this->failed( __( 'There is no blueprint run to undo.', 'ayecode-connect' ), 'asf_blueprint_run_missing' );
		}

		$total = 0 === $request->get_step() ? count( (array) $run->get( 'records' ) ) : $request->get_total();
		$state = Blueprint_Runner::undo_step( $run );

		if ( $state['done'] ) {
			return $this->done( __( 'Everything the blueprint created has been removed.', 'ayecode-connect' ) );
		}

		return $this->step(
			__( 'Removing what the blueprint created...', 'ayecode-connect' ),
			$request->get_step() + 1,
			$total - $state['remaining'],
			$total,
			// Pinned on the first step so a later step cannot drift to a newer run.
			[ 'blueprint_run' => $run->get_id() ]
		);
	}
}

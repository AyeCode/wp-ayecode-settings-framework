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
			'all'           => [
				'type'        => 'boolean',
				'description' => __( 'Undo every run of this product, newest first, so the site is as it was before the first one.', 'ayecode-connect' ),
				'default'     => false,
			],
			'keep'          => [
				'type'        => 'array',
				'items'       => [ 'type' => 'string' ],
				'description' => __( 'Section keys whose work stays on the site, for example design, theme and plugins to remove sample content and keep the look. What is kept is forgotten: no later undo removes it.', 'ayecode-connect' ),
				'default'     => [],
			],
		];
	}

	/**
	 * @inheritdoc
	 */
	public function run( Tool_Request $request ): Tool_Result {
		$product = $request->get_product();
		$id      = (string) $request->get_arg( 'blueprint_run', '' );
		$all     = '' === $id && (bool) $request->get_arg( 'all', false );
		$keep    = array_values( array_filter( array_map( 'sanitize_text_field', (array) $request->get_arg( 'keep', [] ) ) ) );
		$run     = '' !== $id ? Blueprint_Run::load( $id ) : Blueprint_Run::latest( $product );

		if ( ! $run || $run->get( 'product' ) !== $product ) {
			return $this->failed( __( 'There is no blueprint run to undo.', 'ayecode-connect' ), 'asf_blueprint_run_missing' );
		}

		$total = $request->get_total();

		if ( 0 === $request->get_step() ) {
			$total = 0;

			foreach ( $all ? Blueprint_Run::all( $product ) : [ $run ] as $counted ) {
				$total += count( (array) $counted->get( 'records' ) );
			}
		}

		$state     = Blueprint_Runner::undo_step( $run, $keep );
		$remaining = $state['remaining'];

		// Newest first: a later run recorded the settings an earlier one left, so
		// only this order puts back what was there before the first.
		if ( $all ) {
			foreach ( Blueprint_Run::all( $product ) as $earlier ) {
				if ( $earlier->get_id() !== $run->get_id() ) {
					$remaining += count( (array) $earlier->get( 'records' ) );
				}
			}
		}

		if ( $state['done'] && ( ! $all || ! Blueprint_Run::latest( $product ) ) ) {
			return $this->done(
				$keep
					? __( 'What the blueprint created has been removed, apart from the parts you chose to keep.', 'ayecode-connect' )
					: __( 'Everything the blueprint created has been removed.', 'ayecode-connect' )
			);
		}

		return $this->step(
			__( 'Removing what the blueprint created...', 'ayecode-connect' ),
			$request->get_step() + 1,
			max( 0, $total - $remaining ),
			$total,
			// Pinned on the first step so a later step cannot drift to a newer run.
			// When every run is going there is nothing to drift to.
			// What to keep is pinned too, so a client that sends it once is enough.
			array_merge( $all ? [ 'all' => true ] : [ 'blueprint_run' => $run->get_id() ], [ 'keep' => $keep ] )
		);
	}
}

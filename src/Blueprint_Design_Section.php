<?php
/**
 * Blueprint Design Section
 *
 * Applies the blueprint's design: a named look that a page builder integration puts
 * on the site, such as a BlockStrap design kit. The framework knows no builder. It
 * asks through a filter, and the integration for the named builder answers.
 *
 * Runs after plugins and theme, so the builder and its theme are in place, and
 * before pages, so the pages a design brings exist when the pages section looks
 * for them.
 *
 * Whether the section runs at all is the person's choice: a caller that declines the
 * design sends `exclude: [ 'design' ]` with the apply options.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Blueprint_Design_Section extends Abstract_Blueprint_Section {

	protected $key        = 'design';
	protected $priority   = 16;
	protected $batch_size = 1;

	/**
	 * Switching a design copies templates and images, as long as many small writes.
	 *
	 * @var int
	 */
	protected $weight = 10;

	/**
	 * @inheritdoc
	 */
	public function get_label(): string {
		return __( 'Applying the design', 'ayecode-connect' );
	}

	/**
	 * The design is one unit of work.
	 *
	 * @inheritdoc
	 */
	protected function get_items( Blueprint_Context $context ): array {
		$design = $context->get( 'design' );

		return is_array( $design ) && ! empty( $design['builder'] ) && ! empty( $design['name'] ) ? [ $design ] : [];
	}

	/**
	 * @inheritdoc
	 */
	protected function apply_item( Blueprint_Context $context, array $item, int $index ): void {
		$design = [
			'builder' => sanitize_key( (string) $item['builder'] ),
			'name'    => sanitize_title( (string) $item['name'] ),
		];

		if ( isset( $item['version'] ) ) {
			$design['version'] = sanitize_text_field( (string) $item['version'] );
		}

		if ( isset( $item['pro'] ) ) {
			$design['pro'] = (bool) $item['pro'];
		}

		/**
		 * Applies a blueprint's design. A builder integration answers for its own
		 * builder and leaves every other value untouched.
		 *
		 * A plugin activated or a theme switched earlier in the same PHP request is
		 * not loaded yet, so its listener is missing. The apply tool ends the request
		 * after such a step, so over REST and in the admin the design runs in a fresh
		 * one. WP-CLI runs every step in one process: there the builder has to be
		 * active before the blueprint is applied.
		 *
		 * @param null|array|\WP_Error $result  Null: nobody handled it yet.
		 * @param array                $design  builder, name, and optionally version and pro.
		 * @param Blueprint_Context    $context The run context.
		 *
		 * @return null|array|\WP_Error Array: applied; whatever undo needs. WP_Error: could not apply.
		 */
		$result = apply_filters( 'ayecode_blueprint_apply_design', null, $design, $context );

		if ( is_wp_error( $result ) ) {
			$context->skip( $design['name'], $result->get_error_message() );
			return;
		}

		if ( ! is_array( $result ) ) {
			/* translators: %s: the builder a design is made for, for example blockstrap. */
			$context->skip( $design['name'], sprintf( __( 'Nothing on this site applies designs for "%s".', 'ayecode-connect' ), $design['builder'] ) );
			return;
		}

		$context->record( 'design', $design['builder'] . ':' . $design['name'], $result );
	}

	/**
	 * Hands the record back to the builder that applied it. What switching back
	 * means, and which of its pages it keeps, is the builder's to decide.
	 *
	 * @inheritdoc
	 */
	public function undo( Blueprint_Context $context, array $record ): void {
		if ( 'design' !== ( $record['type'] ?? '' ) ) {
			return;
		}

		$record['extra'] = isset( $record['extra'] ) && is_array( $record['extra'] ) ? $record['extra'] : [];

		/**
		 * Undoes a design a blueprint run applied.
		 *
		 * @param array             $record  type 'design', id '<builder>:<name>', extra = the array apply returned.
		 * @param Blueprint_Context $context The run context.
		 */
		do_action( 'ayecode_blueprint_undo_design', $record, $context );
	}
}

<?php
/**
 * Blueprint Runner
 *
 * Validates a blueprint, plans which sections have work, applies them a batch at a
 * time and undoes a finished run. The tools are thin wrappers over this, so the
 * same code serves the admin UI, REST and WP-CLI.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Blueprint_Runner {

	/**
	 * Records undone per undo step.
	 */
	const UNDO_BATCH = 50;

	/**
	 * Checks a blueprint without changing anything.
	 *
	 * @param string $product   The product key.
	 * @param array  $blueprint The decoded blueprint.
	 * @param array  $options   Apply options; `set` and `exclude` are applied first.
	 *
	 * @return array|\WP_Error The plan, as a list of [ key, label, total ].
	 */
	public static function validate( string $product, array $blueprint, array $options = [] ) {
		$run = self::prepare( $product, $blueprint, $options );

		return is_wp_error( $run ) ? $run : (array) $run->get( 'plan' );
	}

	/**
	 * Checks a blueprint as validate() does, and also says what an apply would
	 * leave out for reasons already known, so it can be shown before the build.
	 *
	 * @param string $product   The product key.
	 * @param array  $blueprint The decoded blueprint.
	 * @param array  $options   Apply options; `set` and `exclude` are applied first.
	 *
	 * @return array|\WP_Error {
	 *     @type array $plan    The plan, as a list of [ key, label, total ].
	 *     @type array $skipped A list of [ what, reason ].
	 * }
	 */
	public static function preview( string $product, array $blueprint, array $options = [] ) {
		$run = self::prepare( $product, $blueprint, $options );

		if ( is_wp_error( $run ) ) {
			return $run;
		}

		return [
			'plan'    => (array) $run->get( 'plan' ),
			'skipped' => (array) $run->get( 'skipped' ),
		];
	}

	/**
	 * Validates and plans a blueprint and stores the run, ready for step().
	 *
	 * @param string $product   The product key.
	 * @param array  $blueprint The decoded blueprint.
	 * @param array  $options   Apply options, readable by sections.
	 *
	 * @return Blueprint_Run|\WP_Error
	 */
	public static function start( string $product, array $blueprint, array $options = [] ) {
		$run = self::prepare( $product, $blueprint, $options );

		if ( ! is_wp_error( $run ) ) {
			$run->save();
		}

		return $run;
	}

	/**
	 * Builds an unsaved run: schema check, the sections' own checks, then the plan.
	 *
	 * @param string $product   The product key.
	 * @param array  $blueprint The decoded blueprint.
	 * @param array  $options   Apply options.
	 *
	 * @return Blueprint_Run|\WP_Error
	 */
	private static function prepare( string $product, array $blueprint, array $options ) {
		if ( ! Blueprint_Registry::is_enabled( $product ) ) {
			return new \WP_Error( 'asf_blueprint_not_enabled', __( 'Blueprints are not enabled for this product.', 'ayecode-connect' ), [ 'status' => 404 ] );
		}

		// First of all, so review edits and the schema see one place for the design
		// whichever way the blueprint was written.
		$blueprint = self::upgrade_design( $blueprint );

		// Review edits are applied before anything is checked, so an edited blueprint
		// has to pass exactly what an unedited one does.
		if ( ! empty( $options['set'] ) || ! empty( $options['exclude'] ) ) {
			$blueprint = Blueprint_Edits::apply( $blueprint, (array) ( $options['set'] ?? [] ), (array) ( $options['exclude'] ?? [] ), $product );
		}

		unset( $options['set'], $options['exclude'] );

		$valid = Blueprint_Schema::validate( $blueprint, $product );

		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$unmet = self::unmet_requirements( $blueprint );

		if ( $unmet ) {
			return new \WP_Error( 'asf_blueprint_requirements', implode( ' ', $unmet ), [ 'status' => 409 ] );
		}

		$run      = Blueprint_Run::create( $product, $blueprint, $options );
		$context  = new Blueprint_Context( $run );
		$problems = [];
		$plan     = [];

		foreach ( Blueprint_Registry::sections( $product ) as $section ) {
			if ( null === $context->get( $section->get_path() ) ) {
				continue;
			}

			$problems = array_merge( $problems, $section->check( $context ) );

			// A section that already knows it will add nothing here is kept out of
			// the plan and reported once. Decided now, so the answer is the same for
			// every batch of the run and progress does not count work never done.
			// Not part of the interface, so a section written before this still plans.
			$left_out = method_exists( $section, 'left_out' ) ? (array) $section->left_out( $context ) : [];

			if ( ! empty( $left_out['what'] ) ) {
				$run->add_skipped( (string) $left_out['what'], (string) ( $left_out['reason'] ?? '' ) );
				continue;
			}

			$total = $section->count( $context );

			if ( $total > 0 ) {
				$plan[] = [
					'key'    => $section->get_key(),
					'label'  => $section->get_label(),
					'total'  => $total,
					// Not part of the interface, so a section written before
					// weights existed still plans.
					'weight' => method_exists( $section, 'get_weight' ) ? $section->get_weight() : 1,
				];
			}
		}

		if ( $problems ) {
			return new \WP_Error( 'asf_blueprint_invalid', implode( ' ', array_slice( $problems, 0, 10 ) ), [ 'status' => 400 ] );
		}

		$run->set( 'plan', $plan );

		// A top-level key no section reads is reported rather than dropped in
		// silence: the blueprint may have been written for a product or an addon
		// this site does not run.
		$paths = array_map(
			static function ( Blueprint_Section_Interface $section ) {
				return strtok( $section->get_path(), '.' );
			},
			Blueprint_Registry::sections( $product )
		);

		foreach ( array_keys( $blueprint ) as $key ) {
			if ( ! in_array( $key, [ '$schema', 'version', 'meta', 'requires' ], true ) && ! in_array( $key, $paths, true ) ) {
				$run->add_skipped( (string) $key, __( 'Nothing on this site handles this section.', 'ayecode-connect' ) );
			}
		}

		return $run;
	}

	/**
	 * Copies a design written the old way, as `theme.kit`, to the top-level `design`
	 * key. `theme.kit` only ever held a BlockStrap design kit, so that is the builder.
	 * It is left in place: nothing reads it any more, and a blueprint that is stored
	 * or sent on stays as it was written.
	 *
	 * @param array $blueprint The blueprint.
	 *
	 * @return array
	 */
	private static function upgrade_design( array $blueprint ): array {
		$theme = isset( $blueprint['theme'] ) && is_array( $blueprint['theme'] ) ? $blueprint['theme'] : [];
		$kit   = isset( $theme['kit'] ) && is_array( $theme['kit'] ) ? $theme['kit'] : [];

		if ( isset( $blueprint['design'] ) || empty( $kit['slug'] ) || ! is_string( $kit['slug'] ) || 'no' === ( $theme['activate'] ?? '' ) ) {
			return $blueprint;
		}

		// The old slot took any string. One the new slot would refuse is dropped
		// here, so a blueprint that used to validate still does.
		if ( ! preg_match( '/^[a-z0-9][a-z0-9-]{0,59}$/', $kit['slug'] ) ) {
			return $blueprint;
		}

		$design = [
			'builder' => 'blockstrap',
			'name'    => $kit['slug'],
		];

		if ( isset( $kit['version'] ) && is_string( $kit['version'] ) ) {
			$design['version'] = $kit['version'];
		}

		if ( isset( $kit['pro'] ) && is_bool( $kit['pro'] ) ) {
			$design['pro'] = $kit['pro'];
		}

		$blueprint['design'] = $design;

		return $blueprint;
	}

	/**
	 * Applies the next batch of the run's current section and stores the progress.
	 *
	 * @param Blueprint_Run $run The run.
	 *
	 * @return array {
	 *     @type bool   $done      True when nothing is left.
	 *     @type string $label     The section being worked on next, or the last one.
	 *     @type string $detail    The unit being worked on next, when it has a name.
	 *     @type int    $processed Units handled so far.
	 *     @type int    $total     Units in the whole run.
	 *     @type int    $work_done  Weighted units handled so far.
	 *     @type int    $work_total Weighted units in the whole run.
	 * }
	 */
	public static function step( Blueprint_Run $run ): array {
		$plan                = (array) $run->get( 'plan' );
		list( $at, $offset ) = array_map( 'intval', (array) $run->get( 'cursor' ) );
		$total               = $run->get_total();

		if ( ! isset( $plan[ $at ] ) ) {
			$run->set( 'status', 'complete' );
			$run->save();

			return [
				'done'       => true,
				'label'      => '',
				'detail'     => '',
				'processed'  => $total,
				'total'      => $total,
				'work_done'  => 1,
				'work_total' => 1,
			];
		}

		$entry   = $plan[ $at ];
		$section = Blueprint_Registry::section( (string) $run->get( 'product' ), (string) $entry['key'] );
		$limit   = $section ? $section->get_batch_size() : (int) $entry['total'];
		$handled = min( $limit, (int) $entry['total'] - $offset );

		if ( $section && $handled > 0 ) {
			$context = new Blueprint_Context( $run );
			$context->set_section( $section->get_key() );
			$section->apply( $context, $offset, $handled );
		}

		$offset += max( 0, $handled );

		if ( $offset >= (int) $entry['total'] ) {
			++$at;
			$offset = 0;
		}

		$processed = (int) $run->get( 'processed' ) + max( 0, $handled );
		$done      = ! isset( $plan[ $at ] );

		$run->set( 'cursor', [ $at, $offset ] );
		$run->set( 'processed', $processed );

		if ( $done ) {
			$run->set( 'status', 'complete' );
		}

		$run->save();

		if ( $done ) {
			/**
			 * Fires when a blueprint run has applied everything.
			 *
			 * @param Blueprint_Run $run The finished run.
			 */
			do_action( 'ayecode_blueprint_applied', $run );
		}

		// Whoever is watching sees this while the next step runs, so it names what
		// that step will be working on, not what this one finished.
		$next   = $done ? $entry : $plan[ $at ];
		$detail = '';

		if ( ! $done ) {
			$upcoming = Blueprint_Registry::section( (string) $run->get( 'product' ), (string) $next['key'] );
			$name     = $upcoming && method_exists( $upcoming, 'get_item_label' ) ? (string) $upcoming->get_item_label( new Blueprint_Context( $run ), $offset ) : '';

			if ( '' !== $name ) {
				/* translators: 1: the name of the thing being created, 2: its position, 3: how many there are. */
				$detail = sprintf( __( '%1$s (%2$d of %3$d)', 'ayecode-connect' ), $name, $offset + 1, (int) $next['total'] );
			}
		}

		$work_done  = 0;
		$work_total = 0;

		foreach ( $plan as $index => $planned ) {
			$weight      = max( 1, (int) ( $planned['weight'] ?? 1 ) );
			$work_total += (int) $planned['total'] * $weight;

			if ( $index < $at ) {
				$work_done += (int) $planned['total'] * $weight;
			} elseif ( $index === $at ) {
				$work_done += $offset * $weight;
			}
		}

		return [
			'done'       => $done,
			'label'      => (string) $next['label'],
			'detail'     => $detail,
			'processed'  => $processed,
			'total'      => $total,
			'work_done'  => $work_done,
			'work_total' => $work_total,
		];
	}

	/**
	 * Undoes the next batch of a run's records, newest first, so listings go before
	 * the categories and users they point at.
	 *
	 * @param Blueprint_Run $run  The run.
	 * @param string[]      $keep Section keys whose records are left in place and
	 *                            forgotten: what they created stays on the site and
	 *                            no later undo touches it. A top-level key such as
	 *                            `my_product` covers every section under it.
	 *
	 * @return array {
	 *     @type bool $done      True when every record has been undone.
	 *     @type int  $remaining Records still to undo.
	 * }
	 */
	public static function undo_step( Blueprint_Run $run, array $keep = [] ): array {
		$records = (array) $run->get( 'records' );
		$context = new Blueprint_Context( $run );
		$product = (string) $run->get( 'product' );
		$keep    = array_filter( array_map( 'strval', $keep ) );

		for ( $i = 0; $i < self::UNDO_BATCH && $records; $i++ ) {
			$record = (array) array_pop( $records );
			$key    = (string) ( $record['section'] ?? '' );

			if ( $keep && ( in_array( $key, $keep, true ) || in_array( (string) strtok( $key, '.' ), $keep, true ) ) ) {
				continue;
			}

			if ( ! self::undo_generic( $run, $record ) ) {
				$section = Blueprint_Registry::section( $product, (string) ( $record['section'] ?? '' ) );

				if ( $section ) {
					$context->set_section( $section->get_key() );
					$section->undo( $context, $record );
				}
			}
		}

		$run->set( 'records', $records );

		if ( ! $records ) {
			$run->delete();

			/**
			 * Fires when a blueprint run has been undone and removed.
			 *
			 * @param Blueprint_Run $run The run that was undone.
			 */
			do_action( 'ayecode_blueprint_undone', $run );

			return [
				'done'      => true,
				'remaining' => 0,
			];
		}

		$run->set( 'status', 'undoing' );
		$run->save();

		return [
			'done'      => false,
			'remaining' => count( $records ),
		];
	}

	/**
	 * Undoes a record of one of the generic types.
	 *
	 * @param Blueprint_Run $run    The run.
	 * @param array         $record The record.
	 *
	 * @return bool False when the type is not generic and belongs to its section.
	 */
	private static function undo_generic( Blueprint_Run $run, array $record ): bool {
		$id    = $record['id'] ?? 0;
		$extra = isset( $record['extra'] ) && is_array( $record['extra'] ) ? $record['extra'] : [];

		switch ( $record['type'] ?? '' ) {
			case 'post':
				if ( get_post_meta( (int) $id, Blueprint_Run::META_KEY, true ) === $run->get_id() ) {
					wp_delete_post( (int) $id, true );
				}
				return true;

			case 'term':
				if ( get_term_meta( (int) $id, Blueprint_Run::META_KEY, true ) === $run->get_id() && ! empty( $extra['taxonomy'] ) ) {
					wp_delete_term( (int) $id, (string) $extra['taxonomy'] );
				}
				return true;

			case 'nav_menu':
				if ( get_term_meta( (int) $id, Blueprint_Run::META_KEY, true ) === $run->get_id() ) {
					wp_delete_nav_menu( (int) $id );
				}
				return true;

			case 'user':
				if ( get_user_meta( (int) $id, Blueprint_Run::META_KEY, true ) === $run->get_id() ) {
					if ( ! function_exists( 'wp_delete_user' ) ) {
						require_once ABSPATH . 'wp-admin/includes/user.php';
					}

					// Anything of theirs that survived, because someone kept it, moves
					// to whoever ran the blueprint rather than being deleted with them.
					wp_delete_user( (int) $id, (int) $run->get( 'user_id' ) );
				}
				return true;

			case 'option':
				if ( empty( $extra['name'] ) ) {
					return true;
				}

				if ( ! empty( $extra['existed'] ) ) {
					update_option( (string) $extra['name'], $extra['previous'] ?? '' );
				} else {
					delete_option( (string) $extra['name'] );
				}
				return true;
		}

		return false;
	}

	/**
	 * What the blueprint's `requires` block asks for that this site does not have.
	 *
	 * @param array $blueprint The blueprint.
	 *
	 * @return string[] One message per unmet requirement.
	 */
	private static function unmet_requirements( array $blueprint ): array {
		$requires = isset( $blueprint['requires'] ) && is_array( $blueprint['requires'] ) ? $blueprint['requires'] : [];
		$unmet    = [];

		if ( ! empty( $requires['wp'] ) && version_compare( get_bloginfo( 'version' ), (string) $requires['wp'], '<' ) ) {
			/* translators: %s: version number. */
			$unmet[] = sprintf( __( 'This blueprint needs WordPress %s or newer.', 'ayecode-connect' ), $requires['wp'] );
		}

		if ( ! empty( $requires['php'] ) && version_compare( PHP_VERSION, (string) $requires['php'], '<' ) ) {
			/* translators: %s: version number. */
			$unmet[] = sprintf( __( 'This blueprint needs PHP %s or newer.', 'ayecode-connect' ), $requires['php'] );
		}

		foreach ( (array) ( $requires['products'] ?? [] ) as $slug => $min ) {
			/**
			 * Filters the installed version of a product a blueprint requires.
			 *
			 * @param string $version Empty when the product is not active.
			 * @param string $slug    The product slug.
			 */
			$have = (string) apply_filters( 'ayecode_blueprint_product_version', '', (string) $slug );

			if ( '' === $have || version_compare( $have, (string) $min, '<' ) ) {
				/* translators: 1: product slug, 2: version number. */
				$unmet[] = sprintf( __( 'This blueprint needs %1$s %2$s or newer.', 'ayecode-connect' ), $slug, $min );
			}
		}

		return $unmet;
	}
}

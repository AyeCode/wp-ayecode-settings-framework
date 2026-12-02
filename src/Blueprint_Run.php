<?php
/**
 * Blueprint Run
 *
 * The stored record of one apply: the blueprint, where the run has got to, what it
 * created and what it skipped. This is what makes a run resumable and undoable.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Blueprint_Run {

	/**
	 * Option prefix for a stored run.
	 */
	const OPTION_PREFIX = 'asf_blueprint_run_';

	/**
	 * Option prefix for the id of a product's most recent run.
	 */
	const LATEST_PREFIX = 'asf_blueprint_latest_';

	/**
	 * Meta key stamped on every post, term and user a run creates. Undo deletes an
	 * object only while it still carries the id of the run being undone.
	 */
	const META_KEY = '_asf_blueprint_run';

	/**
	 * Transient that remembers whether any blog post carries a run's stamp: "yes"
	 * or "no". Forgotten whenever the stamp is added to or removed from a post.
	 */
	const HAS_POSTS_TRANSIENT = 'asf_blueprint_has_posts';

	/**
	 * The run's stored state.
	 *
	 * @var array
	 */
	private $state;

	/**
	 * @param array $state The stored state.
	 */
	private function __construct( array $state ) {
		$this->state = wp_parse_args(
			$state,
			[
				'id'        => '',
				'product'   => '',
				'status'    => 'running',
				'created'   => time(),
				'user_id'   => 0,
				'blueprint' => [],
				'options'   => [],
				'plan'      => [],
				'cursor'    => [ 0, 0 ],
				'processed' => 0,
				'refs'      => [],
				'records'   => [],
				'skipped'   => [],
			]
		);
	}

	/**
	 * Starts a new run. Nothing is stored until save().
	 *
	 * @param string $product   The product key.
	 * @param array  $blueprint The validated blueprint.
	 * @param array  $options   Apply options.
	 *
	 * @return Blueprint_Run
	 */
	public static function create( string $product, array $blueprint, array $options = [] ): Blueprint_Run {
		return new self(
			[
				'id'        => str_replace( '-', '', wp_generate_uuid4() ),
				'product'   => $product,
				'user_id'   => get_current_user_id(),
				'blueprint' => $blueprint,
				'options'   => $options,
			]
		);
	}

	/**
	 * Loads a stored run.
	 *
	 * @param string $id The run id.
	 *
	 * @return Blueprint_Run|null
	 */
	public static function load( string $id ): ?Blueprint_Run {
		$id = self::sanitize_id( $id );

		if ( '' === $id ) {
			return null;
		}

		$state = get_option( self::OPTION_PREFIX . $id );

		return is_array( $state ) && ! empty( $state['id'] ) ? new self( $state ) : null;
	}

	/**
	 * The most recent run for a product that has not been undone.
	 *
	 * @param string $product The product key.
	 *
	 * @return Blueprint_Run|null
	 */
	public static function latest( string $product ): ?Blueprint_Run {
		$run = self::load( (string) get_option( self::LATEST_PREFIX . sanitize_key( $product ), '' ) );

		if ( $run ) {
			return $run;
		}

		// The pointer names one run. When that one is undone an earlier run may
		// still be on the site, and it is then the latest.
		$runs = self::all( $product );

		return $runs ? $runs[0] : null;
	}

	/**
	 * Every stored run for a product, newest first.
	 *
	 * @param string $product The product key.
	 *
	 * @return Blueprint_Run[]
	 */
	public static function all( string $product ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Runs are options with a shared prefix; core has no lookup by prefix.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::OPTION_PREFIX ) . '%' ) );
		$runs  = [];

		foreach ( (array) $names as $name ) {
			$run = self::load( substr( (string) $name, strlen( self::OPTION_PREFIX ) ) );

			if ( $run && $run->get( 'product' ) === $product ) {
				$runs[] = $run;
			}
		}

		usort(
			$runs,
			static function ( Blueprint_Run $a, Blueprint_Run $b ) {
				return (int) $b->get( 'created' ) <=> (int) $a->get( 'created' );
			}
		);

		return $runs;
	}

	/**
	 * Keeps a run id to the shape create() generates.
	 *
	 * @param string $id The run id.
	 *
	 * @return string Empty when the id is not one of ours.
	 */
	public static function sanitize_id( string $id ): string {
		$id = (string) preg_replace( '/[^a-f0-9]/', '', strtolower( $id ) );

		return 32 === strlen( $id ) ? $id : '';
	}

	/**
	 * Stores the run. Not autoloaded: a blueprint can hold hundreds of listings.
	 *
	 * @return void
	 */
	public function save(): void {
		update_option( self::OPTION_PREFIX . $this->state['id'], $this->state, false );
		update_option( self::LATEST_PREFIX . sanitize_key( $this->state['product'] ), $this->state['id'], false );
	}

	/**
	 * Removes the stored run, once it has been undone.
	 *
	 * @return void
	 */
	public function delete(): void {
		delete_option( self::OPTION_PREFIX . $this->state['id'] );

		if ( get_option( self::LATEST_PREFIX . sanitize_key( $this->state['product'] ) ) === $this->state['id'] ) {
			delete_option( self::LATEST_PREFIX . sanitize_key( $this->state['product'] ) );
		}
	}

	/**
	 * Reads a top-level state value.
	 *
	 * @param string $key The state key.
	 *
	 * @return mixed
	 */
	public function get( string $key ) {
		return $this->state[ $key ] ?? null;
	}

	/**
	 * Writes a top-level state value.
	 *
	 * @param string $key   The state key.
	 * @param mixed  $value The value.
	 *
	 * @return void
	 */
	public function set( string $key, $value ): void {
		$this->state[ $key ] = $value;
	}

	/**
	 * The run id.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return (string) $this->state['id'];
	}

	/**
	 * The sum of every planned section's units.
	 *
	 * @return int
	 */
	public function get_total(): int {
		return (int) array_sum( wp_list_pluck( (array) $this->state['plan'], 'total' ) );
	}

	/**
	 * Remembers which database id a ref became.
	 *
	 * @param string     $type A ref namespace, for example 'user' or 'page'.
	 * @param string     $ref  The ref from the blueprint.
	 * @param int|string $id   What it resolved to.
	 *
	 * @return void
	 */
	public function set_ref( string $type, string $ref, $id ): void {
		$this->state['refs'][ $type ][ $ref ] = $id;
	}

	/**
	 * Looks a ref up.
	 *
	 * @param string $type The ref namespace.
	 * @param string $ref  The ref from the blueprint.
	 *
	 * @return int|string|null Null when nothing was registered under it.
	 */
	public function get_ref( string $type, string $ref ) {
		return $this->state['refs'][ $type ][ $ref ] ?? null;
	}

	/**
	 * Adds something the run created to the list undo works through.
	 *
	 * @param string     $section The section key that created it.
	 * @param string     $type    The record type.
	 * @param int|string $id      The object id.
	 * @param array      $extra   Anything undo needs beyond the id.
	 *
	 * @return void
	 */
	public function add_record( string $section, string $type, $id, array $extra = [] ): void {
		$this->state['records'][] = [
			'section' => $section,
			'type'    => $type,
			'id'      => $id,
			'extra'   => $extra,
		];
	}

	/**
	 * Notes a part of the blueprint that was left out, and why.
	 *
	 * @param string $what   What was skipped, in words a person can read.
	 * @param string $reason Why.
	 *
	 * @return void
	 */
	public function add_skipped( string $what, string $reason ): void {
		$this->state['skipped'][] = [
			'what'   => $what,
			'reason' => $reason,
		];
	}

	/**
	 * Whether the site holds blog posts a blueprint run created, such as a demo's
	 * sample posts, so a product can remind people to remove them before the site
	 * goes live. A post in the trash does not count. One query, then cached until
	 * a post gains or loses the stamp, or goes into or comes out of the trash.
	 *
	 * @return bool
	 */
	public static function site_has_demo_posts(): bool {
		$known = get_transient( self::HAS_POSTS_TRANSIENT );

		if ( 'yes' === $known || 'no' === $known ) {
			return 'yes' === $known;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One existence check, cached in a transient.
		$has = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_type = 'post' AND p.post_status <> 'trash' LIMIT 1", self::META_KEY ) );

		set_transient( self::HAS_POSTS_TRANSIENT, $has ? 'yes' : 'no', DAY_IN_SECONDS );

		return $has;
	}

	/**
	 * Forgets the cached answer of site_has_demo_posts() when the run stamp is
	 * added to or removed from a post. Hooked to added_post_meta and
	 * deleted_post_meta, which a post's deletion fires for each of its meta.
	 *
	 * @param mixed  $meta_ids  The meta ids.
	 * @param int    $object_id The post id.
	 * @param string $meta_key  The meta key.
	 *
	 * @return void
	 */
	public static function forget_demo_posts( $meta_ids, $object_id, $meta_key ): void {
		if ( self::META_KEY === $meta_key ) {
			delete_transient( self::HAS_POSTS_TRANSIENT );
		}
	}

	/**
	 * Forgets the cached answer of site_has_demo_posts() when a post goes into or
	 * comes out of the trash. Hooked to trashed_post and untrashed_post.
	 *
	 * @return void
	 */
	public static function forget_demo_posts_on_trash(): void {
		delete_transient( self::HAS_POSTS_TRANSIENT );
	}

	/**
	 * How many of each record type the run created.
	 *
	 * @return array<string,int>
	 */
	public function count_records(): array {
		return array_count_values( wp_list_pluck( (array) $this->state['records'], 'type' ) );
	}
}

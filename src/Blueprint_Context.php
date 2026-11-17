<?php
/**
 * Blueprint Context
 *
 * What a section is handed while it works: the blueprint to read from, the refs
 * other sections resolved, and the place to record what it creates or skips.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Blueprint_Context {

	/**
	 * The run being worked on.
	 *
	 * @var Blueprint_Run
	 */
	private $run;

	/**
	 * The key of the section currently running, used to attribute records.
	 *
	 * @var string
	 */
	private $section = '';

	/**
	 * Answers to can_use(), by product slug.
	 *
	 * @var array<string,bool>
	 */
	private $usable = [];

	/**
	 * @param Blueprint_Run $run The run.
	 */
	public function __construct( Blueprint_Run $run ) {
		$this->run = $run;
	}

	/**
	 * The run behind this context.
	 *
	 * @return Blueprint_Run
	 */
	public function get_run(): Blueprint_Run {
		return $this->run;
	}

	/**
	 * The product the blueprint is being applied for.
	 *
	 * @return string
	 */
	public function get_product(): string {
		return (string) $this->run->get( 'product' );
	}

	/**
	 * The user who started the run.
	 *
	 * @return int
	 */
	public function get_user_id(): int {
		return (int) $this->run->get( 'user_id' );
	}

	/**
	 * Sets the section records are attributed to. Called by the runner.
	 *
	 * @param string $key The section key.
	 *
	 * @return void
	 */
	public function set_section( string $key ): void {
		$this->section = $key;
	}

	/**
	 * Reads from the blueprint by dot path, for example 'site.options'.
	 *
	 * @param string $path    The dot path. Empty returns the whole blueprint.
	 * @param mixed  $fallback Returned when the path is absent.
	 *
	 * @return mixed
	 */
	public function get( string $path = '', $fallback = null ) {
		$value = $this->run->get( 'blueprint' );

		if ( '' === $path ) {
			return $value;
		}

		foreach ( explode( '.', $path ) as $segment ) {
			if ( ! is_array( $value ) || ! array_key_exists( $segment, $value ) ) {
				return $fallback;
			}

			$value = $value[ $segment ];
		}

		return $value;
	}

	/**
	 * An option passed to the apply tool, for example 'activate_theme'.
	 *
	 * @param string $key     The option key.
	 * @param mixed  $fallback Returned when it was not passed.
	 *
	 * @return mixed
	 */
	public function get_option( string $key, $fallback = null ) {
		$options = (array) $this->run->get( 'options' );

		return array_key_exists( $key, $options ) ? $options[ $key ] : $fallback;
	}

	/**
	 * Remembers which database id a ref became, for later sections.
	 *
	 * @param string     $type A ref namespace, for example 'user'.
	 * @param string     $ref  The ref from the blueprint.
	 * @param int|string $id   What it resolved to.
	 *
	 * @return void
	 */
	public function set_ref( string $type, string $ref, $id ): void {
		$this->run->set_ref( $type, $ref, $id );
	}

	/**
	 * Looks a ref up.
	 *
	 * @param string $type The ref namespace.
	 * @param string $ref  The ref from the blueprint.
	 *
	 * @return int|string|null Null when it resolved to nothing.
	 */
	public function get_ref( string $type, string $ref ) {
		return $this->run->get_ref( $type, $ref );
	}

	/**
	 * Records something this run created so undo can remove it.
	 *
	 * The generic types are undone by the runner: 'post', 'term' (extra: taxonomy),
	 * 'user', 'nav_menu' and 'option' (extra: name, previous, existed). Posts, terms,
	 * users and menus are also stamped with the run id, and undo leaves alone
	 * anything that no longer carries it. Any other type goes back to the section's
	 * own undo().
	 *
	 * @param string     $type  The record type.
	 * @param int|string $id    The object id.
	 * @param array      $extra Anything undo needs beyond the id.
	 *
	 * @return void
	 */
	public function record( string $type, $id, array $extra = [] ): void {
		$run_id = $this->run->get_id();

		switch ( $type ) {
			case 'post':
				update_post_meta( (int) $id, Blueprint_Run::META_KEY, $run_id );
				break;
			case 'user':
				update_user_meta( (int) $id, Blueprint_Run::META_KEY, $run_id );
				break;
			case 'term':
			case 'nav_menu':
				update_term_meta( (int) $id, Blueprint_Run::META_KEY, $run_id );
				break;
		}

		$this->run->add_record( $this->section, $type, $id, $extra );
	}

	/**
	 * Notes a part of the blueprint that was left out.
	 *
	 * @param string $what   What was skipped, in words a person can read.
	 * @param string $reason Why.
	 *
	 * @return void
	 */
	public function skip( string $what, string $reason ): void {
		$this->run->add_skipped( $what, $reason );
	}

	/**
	 * Whether a part that names a product in `requires` may be applied.
	 *
	 * The framework knows nothing about licensing, so the answer is no until the
	 * product says otherwise through the filter. A part with no requirement is
	 * always usable.
	 *
	 * @param string $product_slug The slug from the part's `requires`.
	 *
	 * @return bool
	 */
	public function can_use( string $product_slug ): bool {
		if ( '' === $product_slug ) {
			return true;
		}

		if ( ! isset( $this->usable[ $product_slug ] ) ) {
			/**
			 * Filters whether a blueprint part needing a product may be applied here.
			 *
			 * @param bool              $usable       False by default.
			 * @param string            $product_slug The required product slug.
			 * @param Blueprint_Context $context      The run context.
			 */
			$this->usable[ $product_slug ] = (bool) apply_filters( 'ayecode_blueprint_can_use', false, $product_slug, $this );
		}

		return $this->usable[ $product_slug ];
	}

	/**
	 * Convenience for the common guard at the top of apply_item(): returns false,
	 * and notes the skip, when the part needs a product that cannot be used.
	 *
	 * @param array  $item The blueprint part.
	 * @param string $what What it is, for the skipped list.
	 *
	 * @return bool
	 */
	public function allows( array $item, string $what ): bool {
		$requires = isset( $item['requires'] ) ? (string) $item['requires'] : '';

		if ( $this->can_use( $requires ) ) {
			return true;
		}

		/* translators: %s: product slug. */
		$this->skip( $what, sprintf( __( 'Needs %s.', 'ayecode-connect' ), $requires ) );

		return false;
	}
}

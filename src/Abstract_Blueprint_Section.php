<?php
/**
 * Abstract Blueprint Section
 *
 * Base class for sections whose data is a list. A subclass names its key and path
 * and writes apply_item(); batching, counting and the empty defaults come from here.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class Abstract_Blueprint_Section implements Blueprint_Section_Interface {

	/**
	 * The section id. Also its path unless $path is set.
	 *
	 * @var string
	 */
	protected $key = '';

	/**
	 * The dot path of the section's data. Defaults to the key.
	 *
	 * @var string
	 */
	protected $path = '';

	/**
	 * Run order. Lower runs first.
	 *
	 * @var int
	 */
	protected $priority = 50;

	/**
	 * Units per apply() call.
	 *
	 * @var int
	 */
	protected $batch_size = 20;

	/**
	 * How long one unit takes next to a unit of a quick section, roughly. Progress
	 * is counted in these, so a section that downloads images moves the bar as far
	 * per second as one that writes an option.
	 *
	 * @var int
	 */
	protected $weight = 1;

	/**
	 * @inheritdoc
	 */
	public function get_key(): string {
		return $this->key;
	}

	/**
	 * @inheritdoc
	 */
	public function get_path(): string {
		return '' !== $this->path ? $this->path : $this->key;
	}

	/**
	 * @inheritdoc
	 */
	public function get_priority(): int {
		return (int) $this->priority;
	}

	/**
	 * @inheritdoc
	 */
	public function get_batch_size(): int {
		return max( 1, (int) $this->batch_size );
	}

	/**
	 * The section's weight per unit. See $weight.
	 *
	 * @return int
	 */
	public function get_weight(): int {
		return max( 1, (int) $this->weight );
	}

	/**
	 * What to call the unit at a position while it is being worked on, such as a
	 * listing's title. Empty when the section's label says enough.
	 *
	 * @param Blueprint_Context $context The run context.
	 * @param int               $index   The unit's position.
	 *
	 * @return string
	 */
	public function get_item_label( Blueprint_Context $context, int $index ): string {
		$items = $this->get_items( $context );

		return isset( $items[ $index ] ) && is_array( $items[ $index ] ) ? $this->item_label( $items[ $index ] ) : '';
	}

	/**
	 * The name of one unit. Override in a section whose units have names.
	 *
	 * @param array $item The unit, as get_items() returned it.
	 *
	 * @return string
	 */
	protected function item_label( array $item ): string {
		return '';
	}

	/**
	 * @inheritdoc
	 */
	public function check( Blueprint_Context $context ): array {
		return [];
	}

	/**
	 * Says the whole section will be left out of this run, when that is known
	 * before anything is applied. The runner then keeps it out of the plan and
	 * adds the answer to the skipped list, which validate reports too. Must change
	 * nothing: it also runs for a validate.
	 *
	 * @param Blueprint_Context $context The run context.
	 *
	 * @return array Empty to run as usual, or [ 'what' => string, 'reason' => string ].
	 */
	public function left_out( Blueprint_Context $context ): array {
		return [];
	}

	/**
	 * The section's units of work. A list by default; override to flatten a nested
	 * structure (listings inside post types) into one list.
	 *
	 * @param Blueprint_Context $context The run context.
	 *
	 * @return array
	 */
	protected function get_items( Blueprint_Context $context ): array {
		$data = $context->get( $this->get_path(), [] );

		return is_array( $data ) ? array_values( $data ) : [];
	}

	/**
	 * @inheritdoc
	 */
	public function count( Blueprint_Context $context ): int {
		return count( $this->get_items( $context ) );
	}

	/**
	 * @inheritdoc
	 */
	public function apply( Blueprint_Context $context, int $offset, int $limit ): void {
		$items = array_slice( $this->get_items( $context ), $offset, $limit, true );

		foreach ( $items as $index => $item ) {
			if ( is_array( $item ) ) {
				$this->apply_item( $context, $item, (int) $index );
			}
		}
	}

	/**
	 * Applies one unit of work.
	 *
	 * @param Blueprint_Context $context The run context.
	 * @param array             $item    The unit, as get_items() returned it.
	 * @param int               $index   Its position.
	 *
	 * @return void
	 */
	abstract protected function apply_item( Blueprint_Context $context, array $item, int $index ): void;

	/**
	 * @inheritdoc
	 */
	public function undo( Blueprint_Context $context, array $record ): void {
		// Sections that record only generic types have nothing to do here.
	}
}

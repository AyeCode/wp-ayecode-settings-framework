<?php
/**
 * Blueprint Section Interface
 *
 * A section owns one part of a blueprint (users, pages, a product's listings) and
 * knows how to apply it in batches and take it back out again.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Blueprint_Section_Interface {

	/**
	 * A unique id for the section, for example 'users' or 'geodirectory.listings'.
	 *
	 * @return string
	 */
	public function get_key(): string;

	/**
	 * The dot path of the section's data inside the blueprint, for example 'users'
	 * or 'geodirectory.post_types'.
	 *
	 * @return string
	 */
	public function get_path(): string;

	/**
	 * What the section is doing, shown as progress.
	 *
	 * @return string
	 */
	public function get_label(): string;

	/**
	 * Where the section runs. Lower runs first. The generic sections use 20 to 40
	 * before product sections and 90 after, so a product should stay within 50 to 80.
	 *
	 * @return int
	 */
	public function get_priority(): int;

	/**
	 * How many units apply() is asked to handle in one call.
	 *
	 * @return int
	 */
	public function get_batch_size(): int;

	/**
	 * Problems the schema cannot see, such as a ref that points at nothing.
	 *
	 * @param Blueprint_Context $context The run context.
	 *
	 * @return string[] One message per problem, empty when there are none.
	 */
	public function check( Blueprint_Context $context ): array;

	/**
	 * The number of units of work in this blueprint for the section.
	 *
	 * @param Blueprint_Context $context The run context.
	 *
	 * @return int
	 */
	public function count( Blueprint_Context $context ): int;

	/**
	 * Applies units $offset to $offset + $limit - 1.
	 *
	 * Must be safe to repeat: find an existing item before creating one, and record
	 * only what this run created through $context->record().
	 *
	 * @param Blueprint_Context $context The run context.
	 * @param int               $offset  The first unit.
	 * @param int               $limit   How many units.
	 *
	 * @return void
	 */
	public function apply( Blueprint_Context $context, int $offset, int $limit ): void;

	/**
	 * Removes what the section recorded under its own record types. Posts, terms,
	 * users, options and menus are removed by the runner and never reach here.
	 *
	 * @param Blueprint_Context $context The run context.
	 * @param array             $record  One record: type, id and extra.
	 *
	 * @return void
	 */
	public function undo( Blueprint_Context $context, array $record ): void;
}

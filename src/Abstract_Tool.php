<?php
/**
 * Abstract Tool
 *
 * Base class for tools. Gives sensible describe() defaults derived from the class
 * name and the three result shapes as short helpers, so a simple tool is one method.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class Abstract_Tool implements Tool_Interface {

	/**
	 * The tool action id. Defaults to the snake_case class short name.
	 *
	 * @var string
	 */
	protected $action = '';

	/**
	 * Human readable title.
	 *
	 * @var string
	 */
	protected $name = '';

	/**
	 * One line summary.
	 *
	 * @var string
	 */
	protected $description = '';

	/**
	 * Grouping key used to filter listings.
	 *
	 * @var string
	 */
	protected $group = 'general';

	/**
	 * True when the tool runs over multiple steps.
	 *
	 * @var bool
	 */
	protected $batched = false;

	/**
	 * True when a run can return a downloadable file.
	 *
	 * @var bool
	 */
	protected $produces_file = false;

	/**
	 * True when the tool needs a file uploaded before it can run.
	 *
	 * @var bool
	 */
	protected $requires_file = false;

	/**
	 * False to hide the tool from WP-CLI.
	 *
	 * @var bool
	 */
	protected $cli = true;

	/**
	 * Describes the tool. Override to compute any of it at runtime.
	 *
	 * @return array
	 */
	public function describe(): array {
		return [
			'name'          => $this->name ? $this->name : $this->get_default_action(),
			'action'        => $this->action ? $this->action : $this->get_default_action(),
			'description'   => $this->description,
			'group'         => $this->group,
			'batched'       => (bool) $this->batched,
			'produces_file' => (bool) $this->produces_file,
			'requires_file' => (bool) $this->requires_file,
			'cli'           => (bool) $this->cli,
		];
	}

	/**
	 * No arguments by default.
	 *
	 * @return array
	 */
	public function args_schema(): array {
		return [];
	}

	/**
	 * Derives an action id from the class short name.
	 *
	 * @return string
	 */
	protected function get_default_action(): string {
		$short = substr( strrchr( '\\' . get_class( $this ), '\\' ), 1 );

		// CamelCase and Snake_Case both land on snake_case, without doubling up.
		$short = preg_replace( '/(?<!^)(?<![A-Z_])[A-Z]/', '_$0', $short );

		return strtolower( trim( preg_replace( '/_+/', '_', $short ), '_' ) );
	}

	/**
	 * Shorthand for a finished run.
	 *
	 * @param string $message Status message.
	 * @param array  $data    Extras to return.
	 *
	 * @return Tool_Result
	 */
	protected function done( string $message = '', array $data = [] ): Tool_Result {
		return Tool_Result::done( $message, $data );
	}

	/**
	 * Shorthand for an intermediate step.
	 *
	 * @param string $message   Status message.
	 * @param int    $next_step The step to request next.
	 * @param int    $processed Items processed so far.
	 * @param int    $total     Total items in the run.
	 * @param array  $data      Extras to round-trip.
	 *
	 * @return Tool_Result
	 */
	protected function step( string $message, int $next_step, int $processed = 0, int $total = 0, array $data = [] ): Tool_Result {
		return Tool_Result::step( $message, $next_step, $processed, $total, $data );
	}

	/**
	 * Shorthand for a failure.
	 *
	 * @param string $message Error message.
	 * @param string $code    Machine readable error code.
	 *
	 * @return Tool_Result
	 */
	protected function failed( string $message, string $code = 'tool_failed' ): Tool_Result {
		return Tool_Result::failed( $message, $code );
	}
}

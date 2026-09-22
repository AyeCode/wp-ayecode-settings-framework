<?php
/**
 * Tool Interface
 *
 * The contract every registered tool implements. A tool is a single unit of work
 * that can be executed from the admin UI, the REST API or WP-CLI without change.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Tool_Interface {

	/**
	 * Describes the tool for listings, help output and the REST index.
	 *
	 * Expected keys:
	 *  - name          (string) Human readable title.
	 *  - action        (string) The tool action id, matching the registry key.
	 *  - description   (string) One line summary.
	 *  - group         (string) Grouping key used to filter listings.
	 *  - batched       (bool)   True when the tool runs over multiple steps.
	 *  - produces_file (bool)   True when a run can return a downloadable file.
	 *  - requires_file (bool)   True when the tool needs an uploaded file first.
	 *  - cli           (bool)   False to hide the tool from WP-CLI.
	 *
	 * @return array
	 */
	public function describe(): array;

	/**
	 * The argument schema in WordPress REST args format, keyed by argument name.
	 *
	 * @return array
	 */
	public function args_schema(): array;

	/**
	 * Runs one step of the tool.
	 *
	 * @param Tool_Request $request The validated request.
	 *
	 * @return Tool_Result
	 */
	public function run( Tool_Request $request ): Tool_Result;
}

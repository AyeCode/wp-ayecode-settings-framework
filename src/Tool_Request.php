<?php
/**
 * Tool Request
 *
 * An immutable value object describing a single tool invocation. The runner builds
 * it once the arguments have been validated, so a tool never touches superglobals.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Tool_Request {

	/**
	 * The tool id.
	 *
	 * @var string
	 */
	private $id;

	/**
	 * Validated and sanitized arguments.
	 *
	 * @var array
	 */
	private $args;

	/**
	 * The step being run, starting at zero.
	 *
	 * @var int
	 */
	private $step;

	/**
	 * Total number of items the run covers, when the tool has reported it.
	 *
	 * @var int
	 */
	private $total;

	/**
	 * The id tying every step of one run together.
	 *
	 * @var string
	 */
	private $run_id;

	/**
	 * Where the request came from: ui, rest or cli.
	 *
	 * @var string
	 */
	private $context;

	/**
	 * The product the tool belongs to.
	 *
	 * @var string
	 */
	private $product;

	/**
	 * The settings page the run was started from, when there is one.
	 *
	 * @var string
	 */
	private $page_slug;

	/**
	 * Constructor.
	 *
	 * @param string $id        The tool id.
	 * @param array  $args      Validated arguments.
	 * @param int    $step      The step index.
	 * @param int    $total     Total items, zero when unknown.
	 * @param string $run_id    The run id.
	 * @param string $context   ui|rest|cli.
	 * @param string $product   The product key.
	 * @param string $page_slug The originating page slug.
	 */
	public function __construct( string $id, array $args = [], int $step = 0, int $total = 0, string $run_id = '', string $context = 'rest', string $product = '', string $page_slug = '' ) {
		$this->id        = $id;
		$this->args      = $args;
		$this->step      = $step;
		$this->total     = $total;
		$this->run_id    = $run_id;
		$this->context   = $context;
		$this->product   = $product;
		$this->page_slug = $page_slug;
	}

	/**
	 * The tool id.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return $this->id;
	}

	/**
	 * All validated arguments.
	 *
	 * @return array
	 */
	public function get_args(): array {
		return $this->args;
	}

	/**
	 * A single argument, with a fallback when it was not supplied.
	 *
	 * @param string $key     The argument name.
	 * @param mixed  $default Returned when the argument is absent.
	 *
	 * @return mixed
	 */
	public function get_arg( string $key, $default = null ) {
		return array_key_exists( $key, $this->args ) ? $this->args[ $key ] : $default;
	}

	/**
	 * Whether an argument was supplied.
	 *
	 * @param string $key The argument name.
	 *
	 * @return bool
	 */
	public function has_arg( string $key ): bool {
		return array_key_exists( $key, $this->args );
	}

	/**
	 * The step index, starting at zero.
	 *
	 * @return int
	 */
	public function get_step(): int {
		return $this->step;
	}

	/**
	 * Total items for the run, zero until the tool reports it.
	 *
	 * @return int
	 */
	public function get_total(): int {
		return $this->total;
	}

	/**
	 * The run id shared by every step of this run.
	 *
	 * @return string
	 */
	public function get_run_id(): string {
		return $this->run_id;
	}

	/**
	 * Where the request came from: ui, rest or cli.
	 *
	 * @return string
	 */
	public function get_context(): string {
		return $this->context;
	}

	/**
	 * The product key the tool is registered under.
	 *
	 * @return string
	 */
	public function get_product(): string {
		return $this->product;
	}

	/**
	 * The settings page slug the run started from, empty for REST and CLI.
	 *
	 * @return string
	 */
	public function get_page_slug(): string {
		return $this->page_slug;
	}

	/**
	 * True when the run was started from the admin UI.
	 *
	 * @return bool
	 */
	public function is_ui(): bool {
		return 'ui' === $this->context;
	}

	/**
	 * Resolves a temp import filename to a path on disk.
	 *
	 * Uploads land in a per page directory, and a UI run, a REST upload and the CLI
	 * --file flag all write to the same place, so a tool never has to know which one
	 * it was started from. Returns an empty string when the file is missing or when
	 * the name tries to climb out of the directory.
	 *
	 * @param string|null $filename Defaults to the import_filename argument.
	 *
	 * @return string
	 */
	public function get_file_path( ?string $filename = null ): string {
		if ( null === $filename ) {
			$filename = (string) $this->get_arg( 'import_filename', '' );
		}

		$filename = sanitize_file_name( (string) $filename );

		if ( '' === $filename ) {
			return '';
		}

		Settings_Framework::define_path_constants();

		$page_slug = '' !== $this->page_slug ? $this->page_slug : Tool_Registry::default_page_slug( $this->product );
		$base      = AYECODE_SF_IMPORT_TEMP_DIR . $page_slug . '/';
		$path      = $base . $filename;

		if ( ! file_exists( $path ) ) {
			return '';
		}

		$real      = realpath( $path );
		$real_base = realpath( $base );

		if ( ! $real || ! $real_base || strpos( $real, $real_base ) !== 0 ) {
			return '';
		}

		return $real;
	}

	/**
	 * Returns a copy of the request with a different step and total.
	 *
	 * @param int $step  The new step index.
	 * @param int $total The new total.
	 *
	 * @return Tool_Request
	 */
	public function with_step( int $step, int $total = 0 ): Tool_Request {
		return new self( $this->id, $this->args, $step, $total ? $total : $this->total, $this->run_id, $this->context, $this->product, $this->page_slug );
	}
}

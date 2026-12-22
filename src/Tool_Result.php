<?php
/**
 * Tool Result
 *
 * The single response shape a tool returns, whatever it was called from. The array
 * form is what the admin UI has always consumed, so extras round-trip at the top
 * level alongside message, progress and next_step.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Tool_Result {

	/**
	 * Whether the step succeeded.
	 *
	 * @var bool
	 */
	private $success;

	/**
	 * Human readable status message.
	 *
	 * @var string
	 */
	private $message;

	/**
	 * Completion percentage, 0-100.
	 *
	 * @var int
	 */
	private $progress;

	/**
	 * The step to request next, null when the run is over.
	 *
	 * @var int|null
	 */
	private $next_step;

	/**
	 * Total items the run covers, zero when unknown.
	 *
	 * @var int
	 */
	private $total;

	/**
	 * Extra values that must round-trip to the next step, e.g. import_filename.
	 *
	 * @var array
	 */
	private $data;

	/**
	 * A produced file as array{url:string,name:string,size:string}, or null.
	 *
	 * @var array|null
	 */
	private $file;

	/**
	 * Error code, only meaningful on failure.
	 *
	 * @var string
	 */
	private $code;

	/**
	 * The run id, stamped by the runner once the run has one.
	 *
	 * @var string
	 */
	private $run_id = '';

	/**
	 * Whether the next step must run in a new PHP request.
	 *
	 * @var bool
	 */
	private $fresh_request = false;

	/**
	 * Constructor.
	 *
	 * @param bool       $success   Whether the step succeeded.
	 * @param string     $message   Status message.
	 * @param int        $progress  Completion percentage.
	 * @param int|null   $next_step Next step index, null to stop.
	 * @param int        $total     Total items.
	 * @param array      $data      Extras to round-trip.
	 * @param array|null $file      Produced file.
	 * @param string     $code      Error code on failure.
	 */
	public function __construct( bool $success = true, string $message = '', int $progress = 0, ?int $next_step = null, int $total = 0, array $data = [], ?array $file = null, string $code = '' ) {
		$this->success   = $success;
		$this->message   = $message;
		$this->progress  = max( 0, min( 100, $progress ) );
		$this->next_step = $next_step;
		$this->total     = $total;
		$this->data      = $data;
		$this->file      = $file;
		$this->code      = $code;
	}

	/**
	 * A finished run. Always reports 100% so the client loop stops.
	 *
	 * @param string $message Status message.
	 * @param array  $data    Extras to return.
	 *
	 * @return Tool_Result
	 */
	public static function done( string $message = '', array $data = [] ): Tool_Result {
		$file = isset( $data['file'] ) && is_array( $data['file'] ) ? $data['file'] : null;
		unset( $data['file'] );

		return new self( true, $message, 100, null, 0, $data, $file );
	}

	/**
	 * An intermediate step. The client comes straight back asking for $next_step.
	 *
	 * @param string $message   Status message.
	 * @param int    $next_step The step to request next.
	 * @param int    $processed Items processed so far.
	 * @param int    $total     Total items in the run.
	 * @param array  $data      Extras to round-trip.
	 *
	 * @return Tool_Result
	 */
	public static function step( string $message, int $next_step, int $processed = 0, int $total = 0, array $data = [] ): Tool_Result {
		$progress = $total > 0 ? (int) floor( ( $processed / $total ) * 100 ) : 0;

		// A mid-run step must never claim 100, or the client stops polling.
		if ( $progress >= 100 ) {
			$progress = 99;
		}

		$file = isset( $data['file'] ) && is_array( $data['file'] ) ? $data['file'] : null;
		unset( $data['file'] );

		return new self( true, $message, $progress, $next_step, $total, $data, $file );
	}

	/**
	 * A failed run.
	 *
	 * @param string $message Error message.
	 * @param string $code    Machine readable error code.
	 *
	 * @return Tool_Result
	 */
	public static function failed( string $message, string $code = 'tool_failed' ): Tool_Result {
		return new self( false, $message, 0, null, 0, [], null, $code );
	}

	/**
	 * Whether the step succeeded.
	 *
	 * @return bool
	 */
	public function is_success(): bool {
		return $this->success;
	}

	/**
	 * The status message.
	 *
	 * @return string
	 */
	public function get_message(): string {
		return $this->message;
	}

	/**
	 * Completion percentage.
	 *
	 * @return int
	 */
	public function get_progress(): int {
		return $this->progress;
	}

	/**
	 * The next step to request, null when the run is over.
	 *
	 * @return int|null
	 */
	public function get_next_step(): ?int {
		return $this->next_step;
	}

	/**
	 * Total items the run covers.
	 *
	 * @return int
	 */
	public function get_total(): int {
		return $this->total;
	}

	/**
	 * Extras returned by the tool.
	 *
	 * @return array
	 */
	public function get_data(): array {
		return $this->data;
	}

	/**
	 * The produced file, or null.
	 *
	 * @return array|null
	 */
	public function get_file(): ?array {
		return $this->file;
	}

	/**
	 * The error code, empty on success.
	 *
	 * @return string
	 */
	public function get_code(): string {
		return $this->code;
	}

	/**
	 * The run id.
	 *
	 * @return string
	 */
	public function get_run_id(): string {
		return $this->run_id;
	}

	/**
	 * Stamps the run id onto the result. Called by the runner, which owns run ids.
	 *
	 * @param string $run_id The run id.
	 *
	 * @return Tool_Result
	 */
	public function set_run_id( string $run_id ): Tool_Result {
		$this->run_id = $run_id;

		return $this;
	}

	/**
	 * Says the next step must start in a new PHP request, for example because this
	 * step activated a plugin or switched theme whose code this request never loaded.
	 *
	 * A client that sends each step as its own request already does this. The
	 * runner reads it to stop a loop that would otherwise carry on in this request.
	 *
	 * @return Tool_Result
	 */
	public function require_fresh_request(): Tool_Result {
		$this->fresh_request = true;

		return $this;
	}

	/**
	 * Whether the next step must start in a new PHP request.
	 *
	 * @return bool
	 */
	public function needs_fresh_request(): bool {
		return $this->fresh_request && ! $this->is_complete();
	}

	/**
	 * Whether the run has finished, either by stopping or reaching 100%.
	 *
	 * @return bool
	 */
	public function is_complete(): bool {
		return ! $this->success || null === $this->next_step || $this->progress >= 100;
	}

	/**
	 * The wire format. Extras sit at the top level so existing JS keeps working.
	 *
	 * @return array
	 */
	public function to_array(): array {
		$out = $this->data;

		$out['success']   = $this->success;
		$out['message']   = $this->message;
		$out['progress']  = $this->progress;
		$out['next_step'] = $this->next_step;
		$out['total']     = $this->total;
		$out['file']      = $this->file;

		if ( '' !== $this->run_id ) {
			$out['run_id'] = $this->run_id;
		}

		if ( ! $this->success && '' !== $this->code ) {
			$out['code'] = $this->code;
		}

		return $out;
	}
}

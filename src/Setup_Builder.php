<?php
/**
 * Setup Builder Abstract Class
 *
 * A one-screen setup: a question, one input, a few ideas that fill it in, and one
 * button. Pressing it asks a product tool for a blueprint, applies it straight away
 * and leaves for the result. Where Setup_Wizard walks through steps of settings, this
 * screen has no settings and no steps.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class Setup_Builder extends Setup_Wizard {

	/**
	 * What the screen shows and which tools it calls.
	 *
	 * Keys:
	 *  - heading      (string)   The question.
	 *  - placeholder  (string)   An example answer, without a place: "Dog-friendly cafes".
	 *  - hint         (string)   A few words under the input.
	 *  - button       (string)   The button label.
	 *  - max_length   (int)      Longest description accepted. Default 500.
	 *  - ideas        (string[]) Things to build. Each is shown as "x in y" once a place
	 *                            is known, and fills the input when picked.
	 *  - place        (string)   The place to use when the browser's timezone names none.
	 *  - locate_note  (string)   Tooltip for "Near me", saying where the lookup goes.
	 *  - privacy_note (string)   Shown under the input. May contain links.
	 *  - design       (array)    An optional design choice: show, checked, label, text,
	 *                            off_text and paths (the blueprint paths left out when
	 *                            the box is not ticked).
	 *  - tools        (array)    generate (required), locate (optional), apply and undo
	 *                            (default to the blueprint tools).
	 *  - done_url     (string)   Where to go once built, unless the apply tool's last
	 *                            answer carries its own done_url.
	 *  - exit_url     (string)   Where "Skip setup" goes.
	 *  - can_undo     (bool)     Whether there is an earlier run to start over from.
	 *
	 * See docs/dev/setup-builder.md.
	 *
	 * @return array
	 */
	abstract protected function get_builder_config();

	/**
	 * The builder has no steps; its whole configuration rides in wizard_config.
	 *
	 * @return array
	 */
	protected function get_config() {
		$builder = wp_parse_args(
			(array) $this->get_builder_config(),
			[
				'heading'      => '',
				'placeholder'  => '',
				'hint'         => '',
				'button'       => '',
				'max_length'   => 500,
				'ideas'        => [],
				'place'        => '',
				'locate_note'  => '',
				'privacy_note' => '',
				'design'       => [],
				'tools'        => [],
				'done_url'     => '',
				'exit_url'     => admin_url(),
				'can_undo'     => false,
			]
		);

		$builder['tools'] = wp_parse_args(
			(array) $builder['tools'],
			[
				'generate' => '',
				'locate'   => '',
				'apply'    => 'blueprint_apply',
				'undo'     => 'blueprint_undo',
			]
		);

		$builder['privacy_note'] = wp_kses_post( (string) $builder['privacy_note'] );

		return [
			'steps'         => [],
			'wizard_config' => [
				'builder'       => $builder,
				'dashboard_url' => (string) $builder['exit_url'],
			],
		];
	}

	/**
	 * Renders the builder layout in place of the wizard's.
	 */
	public function render_wizard_page() {
		if ( ! current_user_can( $this->get_capability() ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'ayecode-connect' ) );
		}

		include __DIR__ . '/templates/builder/layout.php';
	}

	/**
	 * The builder's strings, on top of the wizard's.
	 *
	 * @return array
	 */
	protected function get_wizard_strings() {
		return array_merge(
			parent::get_wizard_strings(),
			[
				'skip_setup'     => __( 'Skip setup', 'ayecode-connect' ),
				'build'          => __( 'Build it', 'ayecode-connect' ),
				'describe_first' => __( 'Say what you want to build first.', 'ayecode-connect' ),
				'building'       => __( 'Building', 'ayecode-connect' ),
				'planning'       => __( 'Working out the plan', 'ayecode-connect' ),
				/* translators: %s: a place name. */
				'in_place'       => __( 'in %s', 'ayecode-connect' ),
				'near_me'        => __( 'Near me', 'ayecode-connect' ),
				'locating'       => __( 'Finding you...', 'ayecode-connect' ),
				'undo_setup'     => __( 'Start over. This removes everything setup created last time and nothing else.', 'ayecode-connect' ),
				'undoing'        => __( 'Removing what setup created...', 'ayecode-connect' ),
				'request_failed' => __( 'That did not work. Please try again.', 'ayecode-connect' ),
			]
		);
	}
}

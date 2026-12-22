<?php
/**
 * Setup Builder Abstract Class
 *
 * A one-screen setup: a question, one input, a few ideas that fill it in, and one
 * button, with optional ready made designs below. Pressing the button, or building
 * a design, asks a product tool for a blueprint, applies it straight away and
 * leaves for the result. Where Setup_Wizard walks through steps of settings, this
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
	 *  - designs      (array)    Ready made designs to pick from instead of describing:
	 *                            items (each with id, title, description, image,
	 *                            preview_url, meta, includes and keywords), arg (the
	 *                            generate tool argument the id is sent as, default
	 *                            "design"), heading, text, place_label (shown over a
	 *                            place field when set) and note. Typing re-ranks them
	 *                            by their keywords, which are given most important
	 *                            first: an earlier word weighs more.
	 *  - tools        (array)    generate (required), locate (optional), apply and undo
	 *                            (default to the blueprint tools).
	 *  - done_url     (string)   Where to go once built, unless the apply tool's last
	 *                            answer carries its own done_url.
	 *  - exit_url     (string)   Where "Skip setup" goes.
	 *  - can_undo     (bool)     Whether there is an earlier run to start over from.
	 *  - planning     (array)    How the wait for the plan is shown: seconds (how long a
	 *                            plan usually takes), lines (what is being worked out,
	 *                            in order, shown one at a time over that time) and
	 *                            share (percent of the bar the planning stage takes,
	 *                            default 65).
	 *  - connect      (array)    Offer AyeCode Connect: show, text (the line beside the
	 *                            link), label (the link's own words, "Connect site" when
	 *                            empty), plans_url (where "See plans" goes when the
	 *                            generate tool offers an add-on) and codes (generate tool error codes that a
	 *                            connected site would not get; the error then carries
	 *                            the connect button).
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
				'designs'      => [],
				'tools'        => [],
				'done_url'     => '',
				'exit_url'     => admin_url(),
				'can_undo'     => false,
				'connect'      => [],
				'planning'     => [],
			]
		);

		$builder['planning'] = wp_parse_args(
			(array) $builder['planning'],
			[
				'seconds' => 30,
				'lines'   => [],
				'share'   => 65,
			]
		);

		$builder['connect'] = wp_parse_args(
			(array) $builder['connect'],
			[
				'show'      => false,
				'text'      => '',
				'label'     => '',
				'plans_url' => '',
				'codes'     => [],
			]
		);

		$builder['connect']['connected'] = $this->is_site_connected();
		$builder['connect']['plans_url'] = esc_url_raw( (string) $builder['connect']['plans_url'] );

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
		$builder['designs']      = $this->clean_designs( (array) $builder['designs'] );

		return [
			'steps'         => [],
			'wizard_config' => [
				'builder'       => $builder,
				'dashboard_url' => (string) $builder['exit_url'],
			],
		];
	}

	/**
	 * The designs config with its defaults, every value cleaned. A design with no
	 * id, title or image is left out.
	 *
	 * @param array $designs The product's designs config.
	 * @return array
	 */
	private function clean_designs( array $designs ) {
		$designs = wp_parse_args(
			$designs,
			[
				'items'       => [],
				'arg'         => 'design',
				'heading'     => '',
				'text'        => '',
				'place_label' => '',
				'note'        => '',
			]
		);

		$items = [];

		foreach ( (array) $designs['items'] as $item ) {
			$item = (array) $item;
			$id   = sanitize_key( (string) ( $item['id'] ?? '' ) );

			if ( '' === $id || empty( $item['title'] ) || empty( $item['image'] ) ) {
				continue;
			}

			$items[] = [
				'id'          => $id,
				'title'       => sanitize_text_field( (string) $item['title'] ),
				'description' => sanitize_text_field( (string) ( $item['description'] ?? '' ) ),
				'image'       => esc_url_raw( (string) $item['image'] ),
				'preview_url' => esc_url_raw( (string) ( $item['preview_url'] ?? '' ) ),
				'meta'        => sanitize_text_field( (string) ( $item['meta'] ?? '' ) ),
				'includes'    => array_values( array_filter( array_map( 'sanitize_text_field', array_map( 'strval', (array) ( $item['includes'] ?? [] ) ) ) ) ),
				'keywords'    => strtolower( sanitize_text_field( (string) ( $item['keywords'] ?? '' ) ) ),
			];
		}

		$arg = sanitize_key( (string) $designs['arg'] );

		return [
			'items'       => $items,
			'arg'         => '' !== $arg ? $arg : 'design',
			'heading'     => sanitize_text_field( (string) $designs['heading'] ),
			'text'        => sanitize_text_field( (string) $designs['text'] ),
			'place_label' => sanitize_text_field( (string) $designs['place_label'] ),
			'note'        => sanitize_text_field( (string) $designs['note'] ),
		];
	}

	/**
	 * Renders the builder layout in place of the wizard's.
	 */
	public function render_wizard_page() {
		if ( ! current_user_can( $this->get_capability() ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'ayecode-connect' ) );
		}

		$this->print_cloak_style();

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
				'skip_setup'      => __( 'Skip setup', 'ayecode-connect' ),
				'build'           => __( 'Build it', 'ayecode-connect' ),
				'describe_first'  => __( 'Say what you want to build first.', 'ayecode-connect' ),
				'building'        => __( 'Building', 'ayecode-connect' ),
				'planning'        => __( 'Working out the plan', 'ayecode-connect' ),
				/* translators: %s: what the plan holds, such as "8 listings and 6 categories in Dublin". */
				'planned'         => __( 'Plan ready: %s', 'ayecode-connect' ),
				'stage_planning'  => __( 'Planning', 'ayecode-connect' ),
				'stage_building'  => __( 'Building', 'ayecode-connect' ),
				'time_hint'       => __( 'This usually takes under a minute.', 'ayecode-connect' ),
				/* translators: %s: a place name. */
				'in_place'        => __( 'in %s', 'ayecode-connect' ),
				'near_me'         => __( 'Near me', 'ayecode-connect' ),
				'locating'        => __( 'Finding you...', 'ayecode-connect' ),
				'undo_setup'      => __( 'Start over. This removes everything setup created and nothing else.', 'ayecode-connect' ),
				'replaces_setup'  => __( 'Building again first removes everything setup created before.', 'ayecode-connect' ),
				'replacing'       => __( 'Removing the earlier setup', 'ayecode-connect' ),
				'connect_site'    => __( 'Connect site', 'ayecode-connect' ),
				'offer_heading'   => __( 'This needs premium add-ons', 'ayecode-connect' ),
				'offer_connect'   => __( 'Connect and include it', 'ayecode-connect' ),
				'offer_without'   => __( 'Build without it', 'ayecode-connect' ),
				'no_membership'   => __( 'No membership yet?', 'ayecode-connect' ),
				'see_plans'       => __( 'See plans', 'ayecode-connect' ),
				'undoing'         => __( 'Removing what setup created...', 'ayecode-connect' ),
				'request_failed'  => __( 'That did not work. Please try again.', 'ayecode-connect' ),
				/* translators: %d: how many designs there are. */
				'see_all_designs' => __( 'See all %d designs', 'ayecode-connect' ),
				'show_fewer'      => __( 'Show fewer', 'ayecode-connect' ),
				'design_matches'  => __( 'Matches', 'ayecode-connect' ),
				'no_design_match' => __( 'None of these match your description yet. Build it plans one from your words instead.', 'ayecode-connect' ),
				'live_preview'    => __( 'Open the live preview', 'ayecode-connect' ),
				'what_it_sets_up' => __( 'What it sets up', 'ayecode-connect' ),
				'build_design'    => __( 'Build this site', 'ayecode-connect' ),
				'design_cancel'   => __( 'Cancel', 'ayecode-connect' ),
				'getting_design'  => __( 'Getting the design', 'ayecode-connect' ),
			]
		);
	}
}

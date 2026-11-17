<?php
/**
 * Blueprint Users Section
 *
 * Creates the blueprint's users, normally the authors of sample content. A login
 * that already exists is reused and left exactly as it is.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Blueprint_Users_Section extends Abstract_Blueprint_Section {

	protected $key      = 'users';
	protected $priority = 20;

	/**
	 * The only role a blueprint creates. A blueprint can come from another system,
	 * so it must never be a way to create an account that can do more than this.
	 */
	const ROLE = 'subscriber';

	/**
	 * @inheritdoc
	 */
	public function get_label(): string {
		return __( 'Creating users', 'ayecode-connect' );
	}

	/**
	 * @inheritdoc
	 */
	protected function apply_item( Blueprint_Context $context, array $item, int $index ): void {
		$login    = sanitize_user( (string) $item['login'], true );
		$existing = get_user_by( 'login', $login );

		if ( $existing ) {
			$context->set_ref( 'user', (string) $item['ref'], (int) $existing->ID );
			return;
		}

		$email = isset( $item['email'] ) ? sanitize_email( (string) $item['email'] ) : '';

		// The reserved .invalid domain never resolves, so a sample user can never
		// be sent mail.
		if ( '' === $email || email_exists( $email ) ) {
			$email = $login . '@example.invalid';
		}

		$user_id = wp_insert_user(
			[
				'user_login'   => $login,
				'user_pass'    => wp_generate_password( 32, true, true ),
				'user_email'   => $email,
				'display_name' => sanitize_text_field( (string) ( $item['display_name'] ?? $login ) ),
				'first_name'   => sanitize_text_field( (string) ( $item['first_name'] ?? '' ) ),
				'last_name'    => sanitize_text_field( (string) ( $item['last_name'] ?? '' ) ),
				'description'  => sanitize_textarea_field( (string) ( $item['description'] ?? '' ) ),
				'role'         => self::ROLE,
			]
		);

		if ( is_wp_error( $user_id ) ) {
			/* translators: %s: user login. */
			$context->skip( sprintf( __( 'User %s', 'ayecode-connect' ), $login ), $user_id->get_error_message() );
			return;
		}

		$context->record( 'user', (int) $user_id );
		$context->set_ref( 'user', (string) $item['ref'], (int) $user_id );
	}
}

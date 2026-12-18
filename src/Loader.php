<?php

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Package entry point. Instantiated by the Package Loader once the winning
 * version has been determined and its autoloader registered.
 *
 * The constructor is the only place where package-level hooks are registered.
 * All other functionality lives in dedicated classes within src/.
 */
class Loader {

	public function __construct() {
		// Package-level hooks go here.
		// Consumer plugins bootstrap themselves by instantiating Settings_Framework subclasses.

		// A dashboard's dismiss buttons post here. Registered by the package, not by a
		// page: the pages themselves are only built in the admin.
		add_action( 'rest_api_init', [ Dashboard::class, 'register_routes' ] );

		// A site with a version 3 product is on the version 3 update channel, whatever WP Easy Updates has on record.
		Update_Channel::register();
	}
}

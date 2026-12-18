<?php
/**
 * Update Channel
 *
 * This package only ships in version 3 products, so a site that loads it is a
 * version 3 site. WP Easy Updates decides where an AyeCode plugin or theme is
 * installed from by the channel it has on record, and that record starts as
 * "stable" and is only corrected by an answer from the API. On a fresh install
 * nothing asks the API in time, so the first installs (a setup wizard's
 * BlockStrap, for one) came from WordPress.org, whose copies are version 2 and
 * cannot run beside a version 3 product.
 *
 * So the record is read as "v3" for as long as this package is loaded. Nothing
 * is written: when the last version 3 product is gone, the filter is gone too
 * and WP Easy Updates reads what the API last told it.
 *
 * WP Easy Updates still needs the site's token to act on it, so this changes
 * nothing on a site that is not connected.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Update_Channel {

	/**
	 * The option WP Easy Updates keeps the channel in (External_Updates_V3::OPTION_STATE).
	 */
	const STATE_OPTION = 'exup_v3_state';

	/**
	 * Hook the record. `site_option_{$option}` runs on single sites and networks alike.
	 *
	 * On a network WordPress answers a record that does not exist yet from its
	 * "not options" cache after the first read, and that answer only passes
	 * through `default_site_option_{$option}`. A fresh install is exactly the
	 * site with no record, so both are hooked.
	 */
	public static function register() {
		add_filter( 'site_option_' . self::STATE_OPTION, [ self::class, 'force_v3' ] );
		add_filter( 'default_site_option_' . self::STATE_OPTION, [ self::class, 'force_v3' ] );
	}

	/**
	 * Read the channel as v3, keeping everything else WP Easy Updates stored.
	 *
	 * @param mixed $state The stored state: eligible, channel, channel_at, time.
	 * @return array
	 */
	public static function force_v3( $state ) {
		$state = is_array( $state ) ? $state : [];

		/**
		 * Filters whether this site is read as being on the version 3 update channel.
		 *
		 * @param bool $force Whether to read the channel as v3. Default true.
		 */
		if ( ! apply_filters( 'ayecode_force_v3_update_channel', true ) ) {
			return $state;
		}

		$state['channel']  = 'v3';
		$state['eligible'] = true;

		return $state;
	}
}

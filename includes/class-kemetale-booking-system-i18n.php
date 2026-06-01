<?php
/**
 * Internationalization logic.
 *
 * @package Kemetale_Booking_System
 */

if (! defined('WPINC')) {
	exit;
}

/**
 * Loads translation files.
 */
class Kemetale_Booking_System_i18n {

	/**
	 * Loads the plugin text domain.
	 *
	 * @return void
	 */
	public function load_plugin_textdomain() {
		load_plugin_textdomain(
			'kemetale-booking-system',
			false,
			dirname(KBS_PLUGIN_BASENAME) . '/languages/'
		);
	}
}

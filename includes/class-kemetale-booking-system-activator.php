<?php
/**
 * Fired during plugin activation.
 *
 * @package Kemetale_Booking_System
 */

if (! defined('WPINC')) {
	exit;
}

require_once KBS_PLUGIN_DIR . 'includes/class-kemetale-booking-system-database.php';

/**
 * Handles activation routines.
 */
class Kemetale_Booking_System_Activator {

	/**
	 * Plugin activation callback.
	 *
	 * @return void
	 */
	public static function activate() {
		if (false === get_option(Kemetale_Booking_System_Database::OPTION_SETTINGS, false)) {
			add_option(Kemetale_Booking_System_Database::OPTION_SETTINGS, kbs_get_default_settings());
		}

		$database = new Kemetale_Booking_System_Database();
		$database->install();

		flush_rewrite_rules();
	}
}

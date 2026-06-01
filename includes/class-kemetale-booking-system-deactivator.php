<?php
/**
 * Fired during plugin deactivation.
 *
 * @package Kemetale_Booking_System
 */

if (! defined('WPINC')) {
	exit;
}

/**
 * Handles deactivation routines.
 */
class Kemetale_Booking_System_Deactivator {

	/**
	 * Plugin deactivation callback.
	 *
	 * @return void
	 */
	public static function deactivate() {
		flush_rewrite_rules();
	}
}

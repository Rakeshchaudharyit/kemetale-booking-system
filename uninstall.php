<?php
/**
 * Uninstall handler for Kemetale Booking System.
 *
 * @package Kemetale_Booking_System
 */

if (! defined('WP_UNINSTALL_PLUGIN')) {
	exit;
}

if (! defined('KBS_REMOVE_DATA') || true !== KBS_REMOVE_DATA) {
	return;
}

require_once __DIR__ . '/includes/class-kemetale-booking-system-database.php';

$database = new Kemetale_Booking_System_Database();
$database->drop_tables();
$database->delete_options();

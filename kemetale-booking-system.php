<?php
/**
 * Plugin Name:       Kemetale Booking System
 * Plugin URI:        https://example.com/kemetale-booking-system
 * Description:       Portable SaaS-style booking system scaffold with admin and shortcode placeholders.
 * Version: 0.3.8
 * Author:            Rakesh N Chaudhary
 * Author URI:        https://fametechit.com
 * Text Domain:       kemetale-booking-system
 * Domain Path:       /languages
 *
 * @package Kemetale_Booking_System
 */

if (! defined('WPINC')) {
	exit;
}

define( 'KBS_VERSION', '0.3.8' );
define('KBS_PLUGIN_NAME', 'kemetale-booking-system');
define('KBS_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('KBS_PLUGIN_URL', plugin_dir_url(__FILE__));
define('KBS_PLUGIN_BASENAME', plugin_basename(__FILE__));

require_once KBS_PLUGIN_DIR . 'includes/functions-kemetale-booking-system.php';
require_once KBS_PLUGIN_DIR . 'includes/class-kemetale-booking-system-activator.php';
require_once KBS_PLUGIN_DIR . 'includes/class-kemetale-booking-system-deactivator.php';

/**
 * Fires during plugin activation.
 *
 * @return void
 */
function activate_kemetale_booking_system() {
	Kemetale_Booking_System_Activator::activate();
}

/**
 * Fires during plugin deactivation.
 *
 * @return void
 */
function deactivate_kemetale_booking_system() {
	Kemetale_Booking_System_Deactivator::deactivate();
}

register_activation_hook(__FILE__, 'activate_kemetale_booking_system');
register_deactivation_hook(__FILE__, 'deactivate_kemetale_booking_system');

require_once KBS_PLUGIN_DIR . 'includes/class-kemetale-booking-system.php';

/**
 * Bootstraps the plugin.
 *
 * @return void
 */
function run_kemetale_booking_system() {
	$plugin = new Kemetale_Booking_System();
	$plugin->run();
}

run_kemetale_booking_system();
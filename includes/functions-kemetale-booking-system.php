<?php
/**
 * Shared helper functions.
 *
 * @package Kemetale_Booking_System
 */

if (! defined('WPINC')) {
	exit;
}

if (! function_exists('kbs_get_default_settings')) {
	/**
	 * Returns the plugin default settings.
	 *
	 * @return array<string, string>
	 */
	function kbs_get_default_settings() {
		return array(
			'brand_headline'             => 'Launch a calendar-driven Nile booking demo with polished SaaS UX.',
			'support_email'              => 'ops@example.com',
			'primary_cta'                => 'Launch booking flow',
			'booking_link_expiry_hours'  => 72,
			'minimum_nights'             => 4,
			'default_deposit_percentage' => 25,
			'final_payment_percentage'   => 75,
		);
	}
}

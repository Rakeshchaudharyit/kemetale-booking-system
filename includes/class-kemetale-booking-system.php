<?php
/**
 * Core plugin class.
 *
 * @package Kemetale_Booking_System
 */

if ( ! defined( 'WPINC' ) ) {
	exit;
}

/**
 * Defines the plugin's core behavior.
 */
class Kemetale_Booking_System {

	/**
	 * Loader responsible for maintaining hooks.
	 *
	 * @var Kemetale_Booking_System_Loader
	 */
	protected $loader;

	/**
	 * Unique plugin slug.
	 *
	 * @var string
	 */
	protected $plugin_name;

	/**
	 * Plugin version.
	 *
	 * @var string
	 */
	protected $version;

	/**
	 * Sets plugin properties and hooks.
	 */
	public function __construct() {
		$this->plugin_name = KBS_PLUGIN_NAME;
		$this->version     = KBS_VERSION;

		$this->load_dependencies();
		$this->set_locale();
		$this->define_admin_hooks();
		$this->define_public_hooks();
	}

	/**
	 * Loads required dependencies.
	 *
	 * @return void
	 */
	private function load_dependencies() {
		require_once KBS_PLUGIN_DIR . 'includes/class-kemetale-booking-system-loader.php';
		require_once KBS_PLUGIN_DIR . 'includes/class-kemetale-booking-system-database.php';
		require_once KBS_PLUGIN_DIR . 'includes/class-kemetale-booking-system-i18n.php';
		require_once KBS_PLUGIN_DIR . 'admin/class-kemetale-booking-system-admin-repository.php';
		require_once KBS_PLUGIN_DIR . 'admin/class-kemetale-booking-system-admin.php';
		require_once KBS_PLUGIN_DIR . 'public/class-kemetale-booking-system-public.php';

		$this->loader = new Kemetale_Booking_System_Loader();
	}

	/**
	 * Registers i18n hooks.
	 *
	 * @return void
	 */
	private function set_locale() {
		$plugin_i18n = new Kemetale_Booking_System_i18n();

		$this->loader->add_action( 'plugins_loaded', $plugin_i18n, 'load_plugin_textdomain' );
		$this->loader->add_action( 'plugins_loaded', $this, 'maybe_upgrade_database' );
	}

	/**
	 * Registers admin hooks.
	 *
	 * @return void
	 */
	private function define_admin_hooks() {
		$plugin_admin = new Kemetale_Booking_System_Admin( $this->plugin_name, $this->version );

		$this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_styles', 10, 1 );
		$this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_scripts', 10, 1 );
		$this->loader->add_action( 'admin_menu', $plugin_admin, 'register_admin_menu' );
		$this->loader->add_action( 'admin_init', $plugin_admin, 'handle_admin_requests' );
		$this->loader->add_action( 'wp_ajax_kbs_get_admin_record', $plugin_admin, 'ajax_get_admin_record' );
		$this->loader->add_action( 'wp_ajax_kbs_generate_booking_link', $plugin_admin, 'ajax_generate_booking_link' );
		$this->loader->add_action( 'wp_ajax_kbs_process_gap_request', $plugin_admin, 'ajax_process_gap_request' );
		$this->loader->add_action( 'wp_ajax_kbs_delete_gap_request', $plugin_admin, 'ajax_delete_gap_request' );
	}

	/**
	 * Ensures schema upgrades can run without manual reactivation.
	 *
	 * @return void
	 */
	public function maybe_upgrade_database() {
		$database = new Kemetale_Booking_System_Database();
		$database->maybe_upgrade();
	}

	/**
	 * Registers public hooks.
	 *
	 * @return void
	 */
	private function define_public_hooks() {
		$plugin_public = new Kemetale_Booking_System_Public( $this->plugin_name, $this->version );

		$this->loader->add_action( 'wp_enqueue_scripts', $plugin_public, 'register_assets' );
		$this->loader->add_action( 'init', $plugin_public, 'register_shortcodes' );
		$this->loader->add_action( 'wp_ajax_kbs_submit_gap_request', $plugin_public, 'ajax_submit_gap_request' );
		$this->loader->add_action( 'wp_ajax_nopriv_kbs_submit_gap_request', $plugin_public, 'ajax_submit_gap_request' );
		$this->loader->add_filter( 'query_vars', $plugin_public, 'register_query_vars' );
		$this->loader->add_action( 'template_redirect', $plugin_public, 'maybe_render_booking_summary' );
	}

	/**
	 * Executes all hooks with WordPress.
	 *
	 * @return void
	 */
	public function run() {
		$this->loader->run();
	}
}

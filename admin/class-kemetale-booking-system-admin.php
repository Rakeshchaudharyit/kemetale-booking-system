<?php
/**
 * Admin-specific functionality.
 *
 * @package Kemetale_Booking_System
 */

if ( ! defined( 'WPINC' ) ) {
	exit;
}

/**
 * Admin controller for menus, forms, and views.
 */
class Kemetale_Booking_System_Admin {

	/**
	 * Unique plugin slug.
	 *
	 * @var string
	 */
	private $plugin_name;

	/**
	 * Plugin version.
	 *
	 * @var string
	 */
	private $version;

	/**
	 * Admin repository.
	 *
	 * @var Kemetale_Booking_System_Admin_Repository
	 */
	private $repository;

	/**
	 * In-request notices.
	 *
	 * @var array<int, array<string, string>>
	 */
	private $request_notices;

	/**
	 * Sticky module after validation failure.
	 *
	 * @var string
	 */
	private $sticky_module;

	/**
	 * Sticky form values after validation failure.
	 *
	 * @var array<string, mixed>
	 */
	private $sticky_values;

	/**
	 * Sticky record ID after validation failure.
	 *
	 * @var int
	 */
	private $sticky_record_id;

	/**
	 * Creates the admin controller.
	 *
	 * @param string $plugin_name Plugin slug.
	 * @param string $version     Plugin version.
	 */
	public function __construct( $plugin_name, $version ) {
		$this->plugin_name      = $plugin_name;
		$this->version          = $version;
		$this->repository       = new Kemetale_Booking_System_Admin_Repository();
		$this->request_notices  = array();
		$this->sticky_module    = '';
		$this->sticky_values    = array();
		$this->sticky_record_id = 0;
	}

	/**
	 * Enqueues admin styles for the plugin screen.
	 *
	 * @param string $hook_suffix Current admin hook.
	 *
	 * @return void
	 */
	public function enqueue_styles( $hook_suffix ) {
		if ( ! $this->is_plugin_admin_screen( $hook_suffix ) ) {
			return;
		}

		wp_enqueue_style(
			$this->plugin_name . '-admin',
			KBS_PLUGIN_URL . 'admin/css/kemetale-booking-system-admin.css',
			array(),
			time(),
			'all'
		);
	}

	/**
	 * Enqueues admin scripts for the plugin screen.
	 *
	 * @param string $hook_suffix Current admin hook.
	 *
	 * @return void
	 */
	public function enqueue_scripts( $hook_suffix ) {
		if ( ! $this->is_plugin_admin_screen( $hook_suffix ) ) {
			return;
		}

		wp_enqueue_script(
			$this->plugin_name . '-admin',
			KBS_PLUGIN_URL . 'admin/js/kemetale-booking-system-admin.js',
			array(),
			time(),
			true
		);

		wp_localize_script(
			$this->plugin_name . '-admin',
			'kbsAdmin',
			array(
				'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
				'recordNonce'   => wp_create_nonce( 'kbs_admin_record' ),
				'bookingNonce'  => wp_create_nonce( 'kbs_generate_booking_link' ),
				'workflowNonce' => wp_create_nonce( 'kbs_process_gap_request' ),
				'deleteGapNonce' => wp_create_nonce( 'kbs_delete_gap_request' ),
				'copied'        => __( 'Shortcode copied.', 'kemetale-booking-system' ),
				'failed'        => __( 'Copy manually if your browser blocks clipboard access.', 'kemetale-booking-system' ),
				'confirmDelete' => __( 'Delete this record? This action cannot be undone.', 'kemetale-booking-system' ),
				'deleteTitle'   => __( 'Delete record?', 'kemetale-booking-system' ),
				'deleteBody'    => __( 'This action will permanently remove the selected record.', 'kemetale-booking-system' ),
				'cancel'        => __( 'Cancel', 'kemetale-booking-system' ),
				'close'         => __( 'Close panel', 'kemetale-booking-system' ),
				'loading'       => __( 'Loading record…', 'kemetale-booking-system' ),
				'loadError'     => __( 'The record could not be loaded. Please refresh and try again.', 'kemetale-booking-system' ),
				'opening' => __('Opening...', 'kemetale-booking-system'),
				'saving' => __('Saving...', 'kemetale-booking-system'),
				'deleting' => __('Deleting...', 'kemetale-booking-system'),
				'processing' => __( 'Processing...', 'kemetale-booking-system' ),
				'approveText' => __( 'Approve Request', 'kemetale-booking-system' ),
				'rejectText' => __( 'Reject Request', 'kemetale-booking-system' ),
				'deleteGapConfirm' => __( 'Delete this gap request? This action cannot be undone.', 'kemetale-booking-system' ),
			)
		);
	}

	/**
	 * Registers the top-level and submenu admin pages.
	 *
	 * @return void
	 */
	public function register_admin_menu() {
		$modules = $this->get_modules();

		add_menu_page(
			__( 'Kemetale Booking', 'kemetale-booking-system' ),
			__( 'Kemetale Booking', 'kemetale-booking-system' ),
			'manage_options',
			$this->plugin_name,
			array( $this, 'render_admin_page' ),
			'dashicons-calendar-alt',
			56
		);

		foreach ( $modules as $module_key => $module ) {
			if ( 'dashboard' === $module_key ) {
				add_submenu_page(
					$this->plugin_name,
					$module['label'],
					$module['label'],
					'manage_options',
					$this->plugin_name,
					array( $this, 'render_admin_page' )
				);

				continue;
			}

			add_submenu_page(
				$this->plugin_name,
				$module['label'],
				$module['label'],
				'manage_options',
				$module['page_slug'],
				array( $this, 'render_admin_page' )
			);
		}
	}

	/**
	 * Handles create, update, and delete requests.
	 *
	 * @return void
	 */
	public function handle_admin_requests() {
		if ( ! is_admin() || ! $this->is_plugin_admin_request() ) {
			return;
		}

		if ( isset( $_POST['kbs_form_action'] ) ) {
			$this->handle_save_request();
		}

		if ( isset( $_GET['kbs_action'] ) && 'delete' === sanitize_key( wp_unslash( $_GET['kbs_action'] ) ) ) {
			$this->handle_delete_request();
		}

		if ( isset( $_GET['kbs_gap_action'] ) && 'convert_cabin_trip' === sanitize_key( wp_unslash( $_GET['kbs_gap_action'] ) ) ) {
			$this->handle_convert_cabin_waitlist_request();
		}
	}

	/**
	 * Renders the current admin screen.
	 *
	 * @return void
	 */
	public function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$current_module = $this->get_current_module_key();
		$modules        = $this->get_modules();
		$page_data      = array(
			'current_module'  => $current_module,
			'current_page'    => $this->get_current_page_slug(),
			'modules'         => $modules,
			'tabs'            => $this->get_tab_links(),
			'notices'         => $this->get_notices(),
			'counts'          => $this->repository->get_dashboard_counts(),
			'trip_inventory'  => $this->get_trip_inventory_summary(),
			'settings'        => $this->get_settings(),
			'shortcode'       => '[kemetale_booking_system title="Reserve your experience"]',
			'hero_points'     => array(
				__( 'Manage inventory, routes, trips, pricing, and partner logic without touching code.', 'kemetale-booking-system' ),
				__( 'The backend is built around the client workflow: Cabin Trip, Confirmed Charter, and Open Gap.', 'kemetale-booking-system' ),
				__( 'Seed data remains editable, so the demo can evolve into a realistic client-owned backend.', 'kemetale-booking-system' ),
			),
		);

		if ( 'dashboard' === $current_module ) {
			$page_data['trips'] = $this->repository->get_trips();
		} elseif ( 'calendar' === $current_module ) {
			$page_data['trips']           = $this->repository->get_trips();
			$page_data['calendar_months'] = $this->build_calendar_months( $page_data['trips'] );
		} elseif ( 'gap-requests' === $current_module ) {
			$page_data['rows'] = $this->repository->get_gap_requests();
		} elseif ( 'settings' === $current_module ) {
			$page_data['record'] = $this->get_settings_record();
		} else {
			$page_data['rows']   = $this->get_module_rows( $current_module );
			$page_data['record'] = $this->get_form_record( $current_module );
		}

		require KBS_PLUGIN_DIR . 'admin/partials/kemetale-booking-system-admin-display.php';
	}

	/**
	 * Returns a module record over AJAX for slide-over editing.
	 *
	 * @return void
	 */
	public function ajax_get_admin_record() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You are not allowed to manage Kemetale Booking System.', 'kemetale-booking-system' ),
				),
				403
			);
		}

		check_ajax_referer( 'kbs_admin_record', 'nonce' );

		$module_key = isset( $_GET['module'] ) ? sanitize_key( wp_unslash( $_GET['module'] ) ) : '';
		$record_id  = isset( $_GET['record_id'] ) ? absint( wp_unslash( $_GET['record_id'] ) ) : 0;
		$modules    = $this->get_modules();

		if ( empty( $module_key ) || ! isset( $modules[ $module_key ] ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'The requested module is not available.', 'kemetale-booking-system' ),
				),
				400
			);
		}

		if ( 'settings' !== $module_key && empty( $modules[ $module_key ]['can_manage'] ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'This module does not provide a manageable record form.', 'kemetale-booking-system' ),
				),
				400
			);
		}

		$record = 'settings' === $module_key ? $this->get_settings() : $this->get_record_by_id( $module_key, $record_id );

		if ( ! empty( $record_id ) && empty( $record ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'The requested record could not be found.', 'kemetale-booking-system' ),
				),
				404
			);
		}

		if ( empty( $record ) ) {
			$record = 'settings' === $module_key ? $this->get_settings() : $this->get_default_record( $module_key );
		}

		wp_send_json_success(
			array(
				'record'       => $record,
				'module'       => $module_key,
				'mode'         => ! empty( $record_id ) || 'settings' === $module_key ? 'edit' : 'add',
				'title'        => $this->get_panel_title( $modules[ $module_key ], ! empty( $record['id'] ) || 'settings' === $module_key ),
				'submit_label' => $this->get_panel_submit_label( $modules[ $module_key ], ! empty( $record['id'] ) || 'settings' === $module_key ),
			)
		);
	}


	/**
	 * Generates a private booking link for an approved request over AJAX.
	 *
	 * @return void
	 */
	public function ajax_generate_booking_link() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You are not allowed to generate booking links.', 'kemetale-booking-system' ),
				),
				403
			);
		}

		check_ajax_referer( 'kbs_generate_booking_link', 'nonce' );

		$request_id = isset( $_POST['request_id'] ) ? absint( wp_unslash( $_POST['request_id'] ) ) : 0;

		if ( empty( $request_id ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid request selected.', 'kemetale-booking-system' ),
				),
				400
			);
		}

		$result = $this->repository->create_private_booking_link_for_request( $request_id, home_url( '/' ) );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
				),
				400
			);
		}

		wp_send_json_success(
			array(
				'message'    => __( 'Private booking link generated successfully.', 'kemetale-booking-system' ),
				'bookingUrl' => ! empty( $result['booking_url'] ) ? esc_url_raw( $result['booking_url'] ) : '',
				'expiresAt'  => ! empty( $result['expires_at'] ) ? $result['expires_at'] : '',
			)
		);
	}


	/**
	 * Processes gap request approval/rejection over AJAX.
	 *
	 * @return void
	 */
	public function ajax_process_gap_request() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You are not allowed to process gap requests.', 'kemetale-booking-system' ),
				),
				403
			);
		}

		check_ajax_referer( 'kbs_process_gap_request', 'nonce' );

		$request_id  = isset( $_POST['request_id'] ) ? absint( wp_unslash( $_POST['request_id'] ) ) : 0;
		$decision    = isset( $_POST['decision'] ) ? sanitize_key( wp_unslash( $_POST['decision'] ) ) : '';
		$final_price = isset( $_POST['final_price'] ) ? (float) wp_unslash( $_POST['final_price'] ) : 0;
		$admin_note  = isset( $_POST['admin_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['admin_note'] ) ) : '';

		if ( empty( $request_id ) || ! in_array( $decision, array( 'approve', 'reject' ), true ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid workflow action selected.', 'kemetale-booking-system' ),
				),
				400
			);
		}

		$result = $this->repository->process_gap_request_workflow( $request_id, $decision, $final_price, $admin_note );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
				),
				400
			);
		}

		wp_send_json_success(
			array(
				'message'  => 'approve' === $decision ? __( 'Request approved successfully.', 'kemetale-booking-system' ) : __( 'Request rejected successfully.', 'kemetale-booking-system' ),
				'status'   => isset( $result['status'] ) ? $result['status'] : '',
				'tripId'   => isset( $result['trip_id'] ) ? (int) $result['trip_id'] : 0,
				'reload'   => true,
			)
		);
	}


	/**
	 * Deletes a gap request over AJAX.
	 *
	 * @return void
	 */
	public function ajax_delete_gap_request() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You are not allowed to delete gap requests.', 'kemetale-booking-system' ),
				),
				403
			);
		}

		check_ajax_referer( 'kbs_delete_gap_request', 'nonce' );

		$request_id = isset( $_POST['request_id'] ) ? absint( wp_unslash( $_POST['request_id'] ) ) : 0;

		if ( empty( $request_id ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid request selected.', 'kemetale-booking-system' ),
				),
				400
			);
		}

		$result = $this->repository->delete_gap_request( $request_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
				),
				400
			);
		}

		wp_send_json_success(
			array(
				'message' => __( 'Gap request deleted successfully.', 'kemetale-booking-system' ),
				'reload'  => true,
			)
		);
	}

	/**
	 * Renders the main admin shell.
	 *
	 * @param array<string, mixed> $page_data View data.
	 *
	 * @return void
	 */
	public function render_admin_screen( $page_data ) {
		$current_module = $page_data['current_module'];
		$module         = $page_data['modules'][ $current_module ];
		?>
<div class="kbs-admin-shell">
    <?php $this->render_hero( $page_data ); ?>
    <?php $this->render_tabs( $page_data['tabs'], $current_module ); ?>
    <?php $this->render_notices( $page_data['notices'] ); ?>
    <?php $this->render_stat_cards( $page_data['counts'] ); ?>
    <section class="kbs-card kbs-tab-panel">
        <div class="kbs-card-heading">
            <h2><?php echo esc_html( $module['title'] ); ?></h2>
            <p><?php echo esc_html( $module['description'] ); ?></p>
        </div>
        <?php
				switch ( $module['mode'] ) {
					case 'dashboard':
						$this->render_dashboard_module( $page_data );
						break;
					case 'calendar':
						$this->render_calendar_module( $page_data );
						break;
					case 'read_only':
						$this->render_read_only_module( $module, isset( $page_data['rows'] ) ? $page_data['rows'] : array() );
						break;
					case 'settings':
						$this->render_settings_module( $module, $page_data );
						break;
					default:
						$this->render_crud_module( $module, $page_data );
						break;
				}
				?>
    </section>
    <?php $this->render_delete_modal(); ?>
    <?php $this->render_gap_review_modal(); ?>
</div>
<?php
	}

	/**
	 * Renders the header hero.
	 *
	 * @param array<string, mixed> $page_data View data.
	 *
	 * @return void
	 */
	private function render_hero( $page_data ) {
		$settings = $page_data['settings'];
		?>
<section class="kbs-admin-hero">
    <div class="kbs-hero-copy">
        <span class="kbs-badge"><?php esc_html_e( 'Client-Manageable Backend', 'kemetale-booking-system' ); ?></span>
        <h1><?php echo esc_html( $settings['brand_headline'] ); ?></h1>
        <p><?php esc_html_e( 'This backend is designed for a non-technical client: clear modules, guided forms, contextual notes, and reusable SaaS-style patterns throughout the admin experience.', 'kemetale-booking-system' ); ?>
        </p>
        <div class="kbs-hero-points">
            <?php foreach ( $page_data['hero_points'] as $point ) : ?>
            <div class="kbs-hero-point"><?php echo esc_html( $point ); ?></div>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="kbs-shortcode-card">
        <p class="kbs-shortcode-label"><?php esc_html_e( 'Public shortcode', 'kemetale-booking-system' ); ?></p>
        <code id="kbs-shortcode-value"><?php echo esc_html( $page_data['shortcode'] ); ?></code>
        <button class="button button-primary" type="button"
            data-kbs-copy="<?php echo esc_attr( $page_data['shortcode'] ); ?>">
            <?php esc_html_e( 'Copy shortcode', 'kemetale-booking-system' ); ?>
        </button>
        <span class="kbs-inline-status" aria-live="polite"></span>
        <div class="kbs-legend">
            <span class="kbs-pill-badge is-cabin"><?php esc_html_e( 'Cabin Trip', 'kemetale-booking-system' ); ?></span>
            <span
                class="kbs-pill-badge is-charter"><?php esc_html_e( 'Confirmed Charter', 'kemetale-booking-system' ); ?></span>
            <span class="kbs-pill-badge is-gap"><?php esc_html_e( 'Open Gap', 'kemetale-booking-system' ); ?></span>
        </div>
    </div>
</section>
<?php
	}

	/**
	 * Renders the tab navigation.
	 *
	 * @param array<string, array<string, string>> $tabs Tab links.
	 * @param string                               $current_module Current module key.
	 *
	 * @return void
	 */
	private function render_tabs( $tabs, $current_module ) {
		?>
<nav class="kbs-tabs" aria-label="<?php esc_attr_e( 'Kemetale Booking navigation', 'kemetale-booking-system' ); ?>">
    <?php foreach ( $tabs as $module_key => $tab ) : ?>
    <a class="kbs-tab-link<?php echo $current_module === $module_key ? ' is-active' : ''; ?>"
        href="<?php echo esc_url( $tab['url'] ); ?>">
        <?php echo esc_html( $tab['label'] ); ?>
    </a>
    <?php endforeach; ?>
</nav>
<?php
	}

	/**
	 * Renders notice messages.
	 *
	 * @param array<int, array<string, string>> $notices Notices.
	 *
	 * @return void
	 */
	private function render_notices( $notices ) {
		?>
<div class="kbs-notices" data-kbs-notices>
    <?php foreach ( $notices as $notice ) : ?>
    <div class="kbs-notice <?php echo esc_attr( 'error' === $notice['type'] ? 'is-error' : 'is-success' ); ?>">
        <span><?php echo esc_html( $notice['message'] ); ?></span>
        <button type="button" class="kbs-notice-dismiss" data-kbs-dismiss-notice>
            <span class="screen-reader-text"><?php esc_html_e( 'Dismiss notice', 'kemetale-booking-system' ); ?></span>
            <span aria-hidden="true">&times;</span>
        </button>
    </div>
    <?php endforeach; ?>
</div>
<?php
	}

	/**
	 * Renders summary stat cards.
	 *
	 * @param array<string, int> $counts Dashboard counts.
	 *
	 * @return void
	 */
	private function render_stat_cards( $counts ) {
		$cards = array(
			array(
				'label' => __( 'Boats', 'kemetale-booking-system' ),
				'value' => $counts['boats'],
			),
			array(
				'label' => __( 'Rooms', 'kemetale-booking-system' ),
				'value' => $counts['rooms'],
			),
			array(
				'label' => __( 'Trips', 'kemetale-booking-system' ),
				'value' => $counts['trips'],
			),
			array(
				'label' => __( 'Open Gaps', 'kemetale-booking-system' ),
				'value' => $counts['open_gaps'],
			),
			array(
				'label' => __( 'Pending Requests', 'kemetale-booking-system' ),
				'value' => $counts['pending_requests'],
			),
		);
		?>
<section class="kbs-stat-grid">
    <?php foreach ( $cards as $card ) : ?>
    <article class="kbs-stat-card">
        <span><?php echo esc_html( $card['label'] ); ?></span>
        <strong><?php echo esc_html( number_format_i18n( (int) $card['value'] ) ); ?></strong>
    </article>
    <?php endforeach; ?>
</section>
<?php
	}

	/**
	 * Renders the dashboard module.
	 *
	 * @param array<string, mixed> $page_data View data.
	 *
	 * @return void
	 */
	private function render_dashboard_module( $page_data ) {
		?>
<div class="kbs-admin-grid">
    <div class="kbs-card kbs-card-inset">
        <div class="kbs-card-heading">
            <h3><?php esc_html_e( 'Trip States', 'kemetale-booking-system' ); ?></h3>
            <p><?php esc_html_e( 'These three states drive the calendar behavior and mirror the client-facing booking workflow.', 'kemetale-booking-system' ); ?>
            </p>
        </div>
        <div class="kbs-metric-grid kbs-metric-grid-compact">
            <?php foreach ( $page_data['trip_inventory'] as $metric ) : ?>
            <div class="kbs-metric">
                <span
                    class="kbs-pill-badge <?php echo esc_attr( $metric['class'] ); ?>"><?php echo esc_html( $metric['label'] ); ?></span>
                <strong><?php echo esc_html( number_format_i18n( (int) $metric['value'] ) ); ?></strong>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="kbs-card kbs-card-inset">
        <div class="kbs-card-heading">
            <h3><?php esc_html_e( 'How To Read The Demo', 'kemetale-booking-system' ); ?></h3>
            <p><?php esc_html_e( 'The goal is to let the client manage inventory from WordPress admin, while keeping the architecture ready for future booking forms and payment flows.', 'kemetale-booking-system' ); ?>
            </p>
        </div>
        <ul class="kbs-list">
            <li><?php esc_html_e( 'Cabin Trip: a shared inventory block open to individual cabin sales.', 'kemetale-booking-system' ); ?>
            </li>
            <li><?php esc_html_e( 'Confirmed Charter: a full private booking that blocks dates from new demand.', 'kemetale-booking-system' ); ?>
            </li>
            <li><?php esc_html_e( 'Open Gap: an available window that can become a charter or a future cabin trip.', 'kemetale-booking-system' ); ?>
            </li>
        </ul>
    </div>
</div>
<div class="kbs-card kbs-card-inset">
    <div class="kbs-card-heading">
        <h3><?php esc_html_e( 'Upcoming Trips', 'kemetale-booking-system' ); ?></h3>
        <p><?php esc_html_e( 'A quick summary of the trip inventory that also feeds the calendar tab.', 'kemetale-booking-system' ); ?>
        </p>
    </div>
    <?php $this->render_generic_table( 'trips', $page_data['trips'] ); ?>
</div>
<?php
	}

	/**
	 * Renders a CRUD module with form and list.
	 *
	 * @param array<string, mixed> $module Module configuration.
	 * @param array<string, mixed> $page_data View data.
	 *
	 * @return void
	 */
	private function render_crud_module( $module, $page_data ) {
		$module_key   = $module['key'];
		$record       = isset( $page_data['record'] ) ? $page_data['record'] : $this->get_default_record( $module_key );
		$rows         = isset( $page_data['rows'] ) ? $page_data['rows'] : array();
		$panel_state  = $this->get_panel_state( $module_key, $record );
		$record_count = count( $rows );
		?>
<div class="kbs-module-shell">
    <div class="kbs-section-head">
        <div>
            <h3><?php echo esc_html( $module['list_title'] ); ?></h3>
            <p><?php echo esc_html( $module['list_description'] ); ?></p>
        </div>
        <div class="kbs-section-head-actions">
            <span class="kbs-record-count">
                <?php
						echo esc_html(
							sprintf(
								/* translators: %d: number of records. */
								_n( '%d record', '%d records', $record_count, 'kemetale-booking-system' ),
								number_format_i18n( $record_count )
							)
						);
						?>
            </span>
            <button type="button" class="button button-primary kbs-cta-button kbs-open-drawer-button"
                data-kbs-open-panel="1" data-kbs-module="<?php echo esc_attr($module_key); ?>" data-kbs-mode="add"
                data-kbs-url="<?php echo esc_url($this->get_add_url($module_key)); ?>"
                data-kbs-loading-text="<?php esc_attr_e('Opening...', 'kemetale-booking-system'); ?>">
                <span class="kbs-button-text">
                    <?php
					echo esc_html(
						sprintf(
							__('Add New %s', 'kemetale-booking-system'),
							$module['singular_label']
						)
					);
					?>
                </span>
            </button>
        </div>
    </div>
    <?php $this->render_info_box( $module ); ?>
    <div class="kbs-card kbs-card-inset">
        <?php $this->render_table_tools( $module ); ?>
        <?php $this->render_generic_table( $module_key, $rows ); ?>
    </div>
    <?php $this->render_slide_over_panel( $module, $record, $panel_state ); ?>
</div>
<?php
	}

	/**
	 * Renders the settings module.
	 *
	 * @param array<string, mixed> $module Module configuration.
	 * @param array<string, mixed> $page_data View data.
	 *
	 * @return void
	 */
	private function render_settings_module( $module, $page_data ) {
		$record = isset( $page_data['record'] ) ? $page_data['record'] : $this->get_settings_record();
		$panel_state = $this->get_panel_state( 'settings', $record );
		?>
<div class="kbs-module-shell">
    <div class="kbs-section-head">
        <div>
            <h3><?php esc_html_e( 'Current Operational Defaults', 'kemetale-booking-system' ); ?></h3>
            <p><?php esc_html_e( 'Review the settings the client team is working with, then open the drawer to adjust them without leaving the page.', 'kemetale-booking-system' ); ?>
            </p>
        </div>
        <div class="kbs-section-head-actions">
            <button type="button" class="button button-primary kbs-cta-button kbs-open-drawer-button"
                data-kbs-open-panel="1" data-kbs-module="settings" data-kbs-mode="edit"
                data-kbs-url="<?php echo esc_url($this->get_module_url('settings', array('panel' => 'edit'))); ?>"
                data-kbs-loading-text="<?php esc_attr_e('Opening...', 'kemetale-booking-system'); ?>">
                <span class="kbs-button-text"><?php esc_html_e('Edit Settings', 'kemetale-booking-system'); ?></span>
            </button>
        </div>
    </div>
    <?php $this->render_info_box( $module ); ?>
    <div class="kbs-stat-grid kbs-stat-grid-settings">
        <?php $this->render_snapshot_card( __( 'Booking Link Expiry', 'kemetale-booking-system' ), sprintf( __( '%s hours', 'kemetale-booking-system' ), number_format_i18n( (int) $record['booking_link_expiry_hours'] ) ), __( 'How long a private link remains usable after approval.', 'kemetale-booking-system' ) ); ?>
        <?php $this->render_snapshot_card( __( 'Minimum Nights', 'kemetale-booking-system' ), number_format_i18n( (int) $record['minimum_nights'] ), __( 'Baseline floor for future request logic.', 'kemetale-booking-system' ) ); ?>
        <?php $this->render_snapshot_card( __( 'Deposit', 'kemetale-booking-system' ), esc_html( rtrim( rtrim( number_format( (float) $record['default_deposit_percentage'], 2, '.', '' ), '0' ), '.' ) . '%' ), __( 'Stage-one payment percentage.', 'kemetale-booking-system' ) ); ?>
        <?php $this->render_snapshot_card( __( 'Final Payment', 'kemetale-booking-system' ), esc_html( rtrim( rtrim( number_format( (float) $record['final_payment_percentage'], 2, '.', '' ), '0' ), '.' ) . '%' ), __( 'Closing payment percentage.', 'kemetale-booking-system' ) ); ?>
    </div>
    <div class="kbs-card kbs-card-inset">
        <div class="kbs-card-heading">
            <h3><?php esc_html_e( 'Branding And Operations', 'kemetale-booking-system' ); ?></h3>
            <p><?php esc_html_e( 'These values shape the admin presentation today and will support future booking-link and payment steps later.', 'kemetale-booking-system' ); ?>
            </p>
        </div>
        <div class="kbs-settings-grid">
            <div class="kbs-settings-item">
                <span><?php esc_html_e( 'Admin Headline', 'kemetale-booking-system' ); ?></span>
                <strong><?php echo esc_html( $record['brand_headline'] ); ?></strong>
            </div>
            <div class="kbs-settings-item">
                <span><?php esc_html_e( 'Support Email', 'kemetale-booking-system' ); ?></span>
                <strong><?php echo esc_html( $record['support_email'] ); ?></strong>
            </div>
            <div class="kbs-settings-item">
                <span><?php esc_html_e( 'Primary CTA', 'kemetale-booking-system' ); ?></span>
                <strong><?php echo esc_html( $record['primary_cta'] ); ?></strong>
            </div>
        </div>
    </div>
    <?php $this->render_slide_over_panel( $module, $record, $panel_state ); ?>
</div>
<?php
	}

	/**
	 * Renders the read-only gap requests module.
	 *
	 * @param array<string, mixed>              $module Module configuration.
	 * @param array<int, array<string, mixed>>  $rows Row data.
	 *
	 * @return void
	 */
	private function render_read_only_module( $module, $rows ) {
		?>
<div class="kbs-module-shell">
    <div class="kbs-section-head">
        <div>
            <h3><?php echo esc_html( $module['list_title'] ); ?></h3>
            <p><?php echo esc_html( $module['list_description'] ); ?></p>
        </div>
    </div>
    <?php $this->render_info_box( $module ); ?>
    <div class="kbs-card kbs-card-inset">
        <?php $this->render_table_tools( $module ); ?>
        <?php $this->render_generic_table( $module['key'], $rows ); ?>
    </div>
</div>
<?php
	}

	/**
	 * Renders the module help box.
	 *
	 * @param array<string, mixed> $module Module configuration.
	 *
	 * @return void
	 */
	private function render_info_box( $module ) {
		if ( empty( $module['notes'] ) ) {
			return;
		}
		?>
<div class="kbs-info-box">
    <div class="kbs-info-box-copy">
        <h4><?php echo esc_html( $module['notes_title'] ); ?></h4>
        <p><?php echo esc_html( $module['notes_description'] ); ?></p>
    </div>
    <ul class="kbs-info-list">
        <?php foreach ( $module['notes'] as $note ) : ?>
        <li><?php echo esc_html( $note ); ?></li>
        <?php endforeach; ?>
    </ul>
</div>
<?php
	}

	/**
	 * Renders table tools for search and filtering.
	 *
	 * @param array<string, mixed> $module Module configuration.
	 *
	 * @return void
	 */
	private function render_table_tools( $module ) {
		$status_options = $this->get_module_status_filter_options( $module );
		?>
<div class="kbs-table-tools" data-kbs-table-tools>
    <div class="kbs-search-field">
        <span class="dashicons dashicons-search" aria-hidden="true"></span>
        <input type="search"
            placeholder="<?php echo esc_attr( sprintf( __( 'Search %s', 'kemetale-booking-system' ), strtolower( $module['label'] ) ) ); ?>"
            data-kbs-search-input />
    </div>
    <?php if ( ! empty( $status_options ) ) : ?>
    <label class="screen-reader-text"
        for="<?php echo esc_attr( 'kbs-status-filter-' . $module['key'] ); ?>"><?php esc_html_e( 'Filter by status', 'kemetale-booking-system' ); ?></label>
    <select id="<?php echo esc_attr( 'kbs-status-filter-' . $module['key'] ); ?>" data-kbs-status-filter>
        <option value="all"><?php esc_html_e( 'All statuses', 'kemetale-booking-system' ); ?></option>
        <?php foreach ( $status_options as $status_key => $status_label ) : ?>
        <option value="<?php echo esc_attr( (string) $status_key ); ?>"><?php echo esc_html( $status_label ); ?>
        </option>
        <?php endforeach; ?>
    </select>
    <?php endif; ?>
</div>
<?php
	}

	/**
	 * Renders the calendar module.
	 *
	 * @param array<string, mixed> $page_data View data.
	 *
	 * @return void
	 */
	private function render_calendar_module( $page_data ) {
		$calendar_months = isset( $page_data['calendar_months'] ) ? $page_data['calendar_months'] : array();
		$weekdays        = array(
			__( 'Mon', 'kemetale-booking-system' ),
			__( 'Tue', 'kemetale-booking-system' ),
			__( 'Wed', 'kemetale-booking-system' ),
			__( 'Thu', 'kemetale-booking-system' ),
			__( 'Fri', 'kemetale-booking-system' ),
			__( 'Sat', 'kemetale-booking-system' ),
			__( 'Sun', 'kemetale-booking-system' ),
		);

		if ( empty( $calendar_months ) ) {
			$this->render_empty_state(
				__( 'Calendar data is empty', 'kemetale-booking-system' ),
				__( 'Add trips from the Trips module and the calendar view will immediately reflect those windows.', 'kemetale-booking-system' )
			);

			return;
		}
		?>
<div class="kbs-card kbs-card-inset">
    <div class="kbs-card-heading">
        <h3><?php esc_html_e( 'Calendar Notes', 'kemetale-booking-system' ); ?></h3>
        <p><?php esc_html_e( 'This is a placeholder management calendar. It helps the client visualize how trip inventory moves across months before the public booking flow is added.', 'kemetale-booking-system' ); ?>
        </p>
    </div>
    <ul class="kbs-list">
        <li><?php esc_html_e( 'Cabin Trip dates are intended for shared inventory and individual cabin sales.', 'kemetale-booking-system' ); ?>
        </li>
        <li><?php esc_html_e( 'Confirmed Charter dates should block new demand until the booking is released or changed.', 'kemetale-booking-system' ); ?>
        </li>
        <li><?php esc_html_e( 'Open Gap dates help the client identify monetizable gaps between confirmed trips.', 'kemetale-booking-system' ); ?>
        </li>
    </ul>
</div>
<div class="kbs-calendar-stack">
    <?php foreach ( $calendar_months as $month ) : ?>
    <div class="kbs-calendar-card">
        <div class="kbs-calendar-head">
            <h3><?php echo esc_html( $month['label'] ); ?></h3>
            <p><?php esc_html_e( 'Trip data is rendered from the editable Trips module.', 'kemetale-booking-system' ); ?>
            </p>
        </div>
        <div class="kbs-calendar-grid kbs-calendar-grid-header">
            <?php foreach ( $weekdays as $weekday ) : ?>
            <div class="kbs-calendar-weekday"><?php echo esc_html( $weekday ); ?></div>
            <?php endforeach; ?>
        </div>
        <div class="kbs-calendar-grid">
            <?php foreach ( $month['days'] as $day ) : ?>
            <div
                class="kbs-calendar-day<?php echo ! empty( $day['is_current_month'] ) ? '' : ' is-outside'; ?><?php echo ! empty( $day['is_today'] ) ? ' is-today' : ''; ?>">
                <span class="kbs-calendar-date"><?php echo esc_html( $day['day_number'] ); ?></span>
                <?php foreach ( $day['badges'] as $badge ) : ?>
                <span class="kbs-mini-badge <?php echo esc_attr( $badge['class'] ); ?>"
                    title="<?php echo esc_attr( $badge['title'] ); ?>">
                    <?php echo esc_html( $badge['label'] ); ?>
                </span>
                <?php endforeach; ?>
                <?php if ( ! empty( $day['more_count'] ) ) : ?>
                <span
                    class="kbs-mini-badge is-muted"><?php echo esc_html( '+' . (string) $day['more_count'] ); ?></span>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php
	}

	/**
	 * Renders a generic data table.
	 *
	 * @param string                            $module_key Module key.
	 * @param array<int, array<string, mixed>>  $rows Row data.
	 *
	 * @return void
	 */
	private function render_generic_table( $module_key, $rows ) {
		$module = $this->get_modules()[ $module_key ];

		if ( empty( $rows ) ) {
			$this->render_empty_state(
				$module['empty_title'],
				$module['empty_description'],
				! empty( $module['can_manage'] ) ? $this->get_add_url( $module_key ) : '',
				! empty( $module['can_manage'] ) ? sprintf( __( 'Add New %s', 'kemetale-booking-system' ), $module['singular_label'] ) : '',
				$module_key
			);

			return;
		}
		?>
<div class="kbs-table-wrap kbs-table-wrap-<?php echo esc_attr( $module_key ); ?>" data-kbs-table-wrap data-kbs-module-table="<?php echo esc_attr( $module_key ); ?>">
    <table class="kbs-table kbs-table-<?php echo esc_attr( $module_key ); ?>" data-kbs-table>
        <thead>
            <tr>
                <?php foreach ( $module['columns'] as $column ) : ?>
                <th><?php echo esc_html( $column['label'] ); ?></th>
                <?php endforeach; ?>
                <?php if ( ! empty( $module['can_manage'] ) || 'gap-requests' === $module_key ) : ?>
                <th><?php esc_html_e( 'Actions', 'kemetale-booking-system' ); ?></th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody data-kbs-table-body>
            <?php foreach ( $rows as $row ) : ?>
            <tr data-kbs-row
                data-kbs-status="<?php echo isset( $row['status'] ) ? esc_attr( (string) $row['status'] ) : ''; ?>"
                data-kbs-search="<?php echo esc_attr( $this->get_row_search_value( $row ) ); ?>">
                <?php foreach ( $module['columns'] as $column ) : ?>
                <td>
                    <?php
									if ( 'badge' === $column['type'] ) {
										printf(
											'<span class="kbs-pill-badge %1$s">%2$s</span>',
											esc_attr( $row[ $column['class_key'] ] ),
											esc_html( $row[ $column['key'] ] )
										);
									} elseif ( 'primary' === $column['type'] ) {
										echo '<strong>' . esc_html( (string) $row[ $column['key'] ] ) . '</strong>';
										if ( ! empty( $column['sub_key'] ) && ! empty( $row[ $column['sub_key'] ] ) ) {
											echo '<span class="kbs-subtle">' . esc_html( (string) $row[ $column['sub_key'] ] ) . '</span>';
										}
									} elseif ( 'price' === $column['type'] ) {
										echo esc_html( '$' . number_format_i18n( (float) $row[ $column['key'] ], 2 ) );
									} else {
										echo esc_html( (string) $row[ $column['key'] ] );
									}
									?>
                </td>
                <?php endforeach; ?>
                <?php if ( ! empty( $module['can_manage'] ) || 'gap-requests' === $module_key ) : ?>
                <td class="kbs-actions">
                    <?php
                    if ( 'gap-requests' === $module_key ) {
                        $this->render_gap_request_actions( $row );
                    } else {
                        $this->render_row_actions( $module_key, $module, $row );
                    }
                    ?>
                </td>
                <?php endif; ?>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<div class="kbs-empty-state is-compact is-hidden" data-kbs-no-results hidden>
    <h3><?php esc_html_e( 'No matching records', 'kemetale-booking-system' ); ?></h3>
    <p><?php esc_html_e( 'Try a different keyword or adjust the status filter to see more results.', 'kemetale-booking-system' ); ?>
    </p>
</div>
<?php
	}

	/**
	 * Renders an empty state block.
	 *
	 * @param string $title Empty state title.
	 * @param string $description Empty state description.
	 * @param string $action_url Optional action URL.
	 * @param string $action_label Optional action label.
	 * @param string $module_key Optional module key.
	 *
	 * @return void
	 */
	private function render_empty_state( $title, $description, $action_url = '', $action_label = '', $module_key = '' ) {
		?>
<div class="kbs-empty-state">
    <h3><?php echo esc_html( $title ); ?></h3>
    <p><?php echo esc_html( $description ); ?></p>
    <?php if ( ! empty( $action_url ) && ! empty( $action_label ) ) : ?>
    <?php if (!empty($module_key)): ?>
    <button type="button" class="button button-primary kbs-cta-button kbs-open-drawer-button" data-kbs-open-panel="1"
        data-kbs-module="<?php echo esc_attr($module_key); ?>" data-kbs-mode="add"
        data-kbs-url="<?php echo esc_url($action_url); ?>"
        data-kbs-loading-text="<?php esc_attr_e('Opening...', 'kemetale-booking-system'); ?>">
        <span class="kbs-button-text"><?php echo esc_html($action_label); ?></span>
    </button>
    <?php else: ?>
    <?php if (!empty($module_key)): ?>
    <button type="button" class="button button-primary kbs-cta-button kbs-open-drawer-button" data-kbs-open-panel="1"
        data-kbs-module="<?php echo esc_attr($module_key); ?>" data-kbs-mode="add"
        data-kbs-url="<?php echo esc_url($action_url); ?>"
        data-kbs-loading-text="<?php esc_attr_e('Opening...', 'kemetale-booking-system'); ?>">
        <span class="kbs-button-text"><?php echo esc_html($action_label); ?></span>
    </button>
    <?php else: ?>
    <a class="button button-primary kbs-cta-button" href="<?php echo esc_url($action_url); ?>">
        <span class="kbs-button-text"><?php echo esc_html($action_label); ?></span>
    </a>
    <?php endif; ?>
    <?php endif; ?>
    <?php endif; ?>
</div>
<?php
	}

	/**
	 * Renders one form field.
	 *
	 * @param string              $module_key Module key.
	 * @param string              $field_key Field key.
	 * @param array<string,mixed> $field Field configuration.
	 * @param array<string,mixed> $record Current record values.
	 *
	 * @return void
	 */
	private function render_field( $module_key, $field_key, $field, $record ) {
		$field_id    = 'kbs-' . $module_key . '-' . $field_key;
		$value       = isset( $record[ $field_key ] ) ? $record[ $field_key ] : '';
		$options     = 'select' === $field['type'] ? $this->get_field_options( $field ) : array();
		$wrapper     = ! empty( $field['full_width'] ) ? 'kbs-field is-full' : 'kbs-field';
		$placeholder = isset( $field['placeholder'] ) ? $field['placeholder'] : '';
		?>
<div class="<?php echo esc_attr( $wrapper ); ?>">
    <label for="<?php echo esc_attr( $field_id ); ?>">
        <?php echo esc_html( $field['label'] ); ?>
        <?php if ( ! empty( $field['required'] ) ) : ?>
        <span class="kbs-required" aria-hidden="true">*</span>
        <?php endif; ?>
    </label>
    <?php if ( 'select' === $field['type'] ) : ?>
    <select id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( $field_key ); ?>"
        data-kbs-field="<?php echo esc_attr( $field_key ); ?>">
        <?php if ( ! empty( $field['allow_empty'] ) ) : ?>
        <option value="">
            <?php echo esc_html( isset( $field['empty_label'] ) ? $field['empty_label'] : __( 'Select an option', 'kemetale-booking-system' ) ); ?>
        </option>
        <?php endif; ?>
        <?php foreach ( $options as $option_value => $option_label ) : ?>
        <option value="<?php echo esc_attr( (string) $option_value ); ?>"
            <?php selected( (string) $value, (string) $option_value ); ?>>
            <?php echo esc_html( $option_label ); ?>
        </option>
        <?php endforeach; ?>
    </select>
    <?php elseif ( 'textarea' === $field['type'] ) : ?>
    <textarea id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( $field_key ); ?>"
        rows="<?php echo esc_attr( isset( $field['rows'] ) ? (string) $field['rows'] : '4' ); ?>"
        placeholder="<?php echo esc_attr( $placeholder ); ?>"
        data-kbs-field="<?php echo esc_attr( $field_key ); ?>"><?php echo esc_textarea( (string) $value ); ?></textarea>
    <?php else : ?>
    <input id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( $field_key ); ?>"
        type="<?php echo esc_attr( $field['type'] ); ?>" value="<?php echo esc_attr( (string) $value ); ?>"
        placeholder="<?php echo esc_attr( $placeholder ); ?>" data-kbs-field="<?php echo esc_attr( $field_key ); ?>"
        <?php echo isset( $field['step'] ) ? 'step="' . esc_attr( (string) $field['step'] ) . '"' : ''; ?>
        <?php echo isset( $field['min'] ) ? 'min="' . esc_attr( (string) $field['min'] ) . '"' : ''; ?>
        <?php echo isset( $field['max'] ) ? 'max="' . esc_attr( (string) $field['max'] ) . '"' : ''; ?> />
    <?php endif; ?>
    <?php if ( ! empty( $field['description'] ) ) : ?>
    <p class="kbs-field-help"><?php echo esc_html( $field['description'] ); ?></p>
    <?php endif; ?>
</div>
<?php
	}

	/**
	 * Renders a slide-over panel for forms.
	 *
	 * @param array<string, mixed> $module Module configuration.
	 * @param array<string, mixed> $record Current record.
	 * @param array<string, mixed> $panel_state Panel state.
	 *
	 * @return void
	 */
	private function render_slide_over_panel( $module, $record, $panel_state ) {
		$module_key      = $module['key'];
		$default_record  = 'settings' === $module_key ? $this->get_settings() : $this->get_default_record( $module_key );
		$is_settings     = 'settings' === $module_key;
		$is_edit_mode    = ! empty( $panel_state['is_edit_mode'] );
		$close_url       = $this->get_module_url( $module_key );
		$submit_label    = $panel_state['submit_label'];
		$form_title      = $panel_state['title'];
		$form_action     = $this->get_module_url( $module_key );
		$record_id       = ! empty( $record['id'] ) ? (int) $record['id'] : 0;
		?>
<div class="kbs-drawer<?php echo ! empty( $panel_state['is_open'] ) ? ' is-open' : ''; ?>" data-kbs-drawer
    data-kbs-module="<?php echo esc_attr( $module_key ); ?>"
    data-kbs-default-record="<?php echo esc_attr( wp_json_encode( $default_record ) ); ?>"
    data-kbs-add-title="<?php echo esc_attr( $this->get_panel_title( $module, false ) ); ?>"
    data-kbs-edit-title="<?php echo esc_attr( $this->get_panel_title( $module, true ) ); ?>"
    data-kbs-add-submit="<?php echo esc_attr( $this->get_panel_submit_label( $module, false ) ); ?>"
    data-kbs-edit-submit="<?php echo esc_attr( $this->get_panel_submit_label( $module, true ) ); ?>"
    <?php echo empty( $panel_state['is_open'] ) ? ' hidden' : ''; ?>>
    <a class="kbs-drawer-backdrop" href="<?php echo esc_url( $close_url ); ?>" data-kbs-close-panel></a>
    <div class="kbs-drawer-panel" role="dialog" aria-modal="true"
        aria-labelledby="<?php echo esc_attr( 'kbs-panel-title-' . $module_key ); ?>">
        <div class="kbs-drawer-header">
            <div>
                <p class="kbs-overline"><?php echo esc_html( $module['label'] ); ?></p>
                <h3 id="<?php echo esc_attr( 'kbs-panel-title-' . $module_key ); ?>" data-kbs-panel-title>
                    <?php echo esc_html( $form_title ); ?></h3>
                <p data-kbs-panel-description><?php echo esc_html( $module['form_description'] ); ?></p>
            </div>
            <a class="kbs-drawer-close" href="<?php echo esc_url( $close_url ); ?>" data-kbs-close-panel>
                <span class="screen-reader-text"><?php esc_html_e( 'Close panel', 'kemetale-booking-system' ); ?></span>
                <span aria-hidden="true">&times;</span>
            </a>
        </div>
        <div class="kbs-drawer-body">
            <div class="kbs-info-box is-inline">
                <div class="kbs-info-box-copy">
                    <h4><?php echo esc_html( $module['notes_title'] ); ?></h4>
                    <p><?php echo esc_html( $module['notes_description'] ); ?></p>
                </div>
            </div>
            <form method="post" action="<?php echo esc_url( $form_action ); ?>" class="kbs-module-form"
                data-kbs-record-form>
                <?php wp_nonce_field( 'kbs_save_' . $module_key ); ?>
                <input type="hidden" name="kbs_form_action" value="save" />
                <input type="hidden" name="kbs_module" value="<?php echo esc_attr( $module_key ); ?>" />
                <?php if ( ! $is_settings ) : ?>
                <input type="hidden" name="kbs_record_id" value="<?php echo esc_attr( (string) $record_id ); ?>"
                    data-kbs-record-id />
                <?php endif; ?>
                <?php foreach ( $this->get_form_sections( $module_key, $module ) as $section ) : ?>
                <div class="kbs-form-section">
                    <div class="kbs-form-section-head">
                        <h4><?php echo esc_html( $section['title'] ); ?></h4>
                        <?php if ( ! empty( $section['description'] ) ) : ?>
                        <p><?php echo esc_html( $section['description'] ); ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="kbs-form-grid">
                        <?php foreach ( $section['fields'] as $field_key ) : ?>
                        <?php if ( isset( $module['fields'][ $field_key ] ) ) : ?>
                        <?php $this->render_field( $module_key, $field_key, $module['fields'][ $field_key ], $record ); ?>
                        <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>
                <div class="kbs-form-actions kbs-form-actions-sticky">
                    <button
                        type="submit"
                        class="button button-primary kbs-cta-button"
                        data-kbs-submit-label="<?php echo esc_attr( $submit_label ); ?>"
                        data-kbs-loading-text="<?php esc_attr_e( 'Saving...', 'kemetale-booking-system' ); ?>"
                        data-kbs-form-submit="1"
                    >
                        <span class="kbs-button-text"><?php echo esc_html( $submit_label ); ?></span>
                    </button>

                    <a class="button kbs-button-secondary" href="<?php echo esc_url($close_url); ?>"
                        data-kbs-close-panel>
                        <?php esc_html_e('Cancel', 'kemetale-booking-system'); ?>
                    </a>
                </div>
            </form>
        </div>
    </div>
</div>
<?php
	}

	/**
	 * Renders one settings snapshot card.
	 *
	 * @param string $label Card label.
	 * @param string $value Card value.
	 * @param string $description Card helper copy.
	 *
	 * @return void
	 */
	private function render_snapshot_card( $label, $value, $description ) {
		?>
<article class="kbs-stat-card kbs-stat-card-detail">
    <span><?php echo esc_html( $label ); ?></span>
    <strong><?php echo esc_html( $value ); ?></strong>
    <p><?php echo esc_html( $description ); ?></p>
</article>
<?php
	}

	/**
	 * Renders row action buttons.
	 *
	 * @param string               $module_key Module key.
	 * @param array<string, mixed> $module Module configuration.
	 * @param array<string, mixed> $row Row data.
	 *
	 * @return void
	 */
	/**
	 * Renders row action buttons.
	 *
	 * @param string               $module_key Module key.
	 * @param array<string, mixed> $module Module configuration.
	 * @param array<string, mixed> $row Row data.
	 *
	 * @return void
	 */
	private function render_row_actions($module_key, $module, $row)
	{
		$record_id = (int) $row['id'];
		$record_label = isset($row[$module['columns'][0]['key']]) ? (string) $row[$module['columns'][0]['key']] : $module['singular_label'];
		?>
<button type="button" class="kbs-action-button is-secondary" data-kbs-open-panel="1"
    data-kbs-module="<?php echo esc_attr($module_key); ?>" data-kbs-mode="edit"
    data-kbs-record-id="<?php echo esc_attr((string) $record_id); ?>"
    data-kbs-url="<?php echo esc_url($this->get_edit_url($module_key, $record_id)); ?>"
    data-kbs-loading-text="<?php esc_attr_e('Loading...', 'kemetale-booking-system'); ?>">
    <span class="kbs-button-text"><?php esc_html_e('Edit', 'kemetale-booking-system'); ?></span>
</button>

<a class="kbs-action-button is-danger" href="<?php echo esc_url($this->get_delete_url($module_key, $record_id)); ?>"
    data-kbs-confirm-delete="1" data-kbs-record-label="<?php echo esc_attr($record_label); ?>"
    data-kbs-loading-text="<?php esc_attr_e('Deleting...', 'kemetale-booking-system'); ?>">
    <span class="kbs-button-text"><?php esc_html_e('Delete', 'kemetale-booking-system'); ?></span>
</a>
<?php
	}

	/**
	 * Renders admin actions for gap request rows.
	 *
	 * @param array<string, mixed> $row Gap request row.
	 *
	 * @return void
	 */
	private function render_gap_request_actions( $row ) {
		$request_id   = isset( $row['id'] ) ? (int) $row['id'] : 0;
		$request_type = isset( $row['request_type'] ) ? (string) $row['request_type'] : '';
		$status       = isset( $row['status'] ) ? (string) $row['status'] : '';
		$trip_id      = isset( $row['trip_id'] ) ? (int) $row['trip_id'] : 0;
		$booking_url  = isset( $row['booking_url'] ) ? (string) $row['booking_url'] : '';
		$estimate     = isset( $row['estimated_total'] ) && (float) $row['estimated_total'] > 0 ? (float) $row['estimated_total'] : ( isset( $row['estimated_price'] ) ? (float) $row['estimated_price'] : 0 );
		$trip_label   = in_array( $status, array( 'approved', 'confirmed' ), true ) ? __( 'View Booking', 'kemetale-booking-system' ) : __( 'View Gap', 'kemetale-booking-system' );

		echo '<div class="kbs-gap-actions">';

		if ( $trip_id > 0 ) {
			?>
			<a class="kbs-action-button is-secondary" href="<?php echo esc_url( $this->get_edit_url( 'trips', $trip_id ) ); ?>">
				<span class="kbs-button-text"><?php echo esc_html( $trip_label ); ?></span>
			</a>
			<?php
		}

		if ( ! empty( $booking_url ) ) {
			?>
			<a class="kbs-action-button is-secondary" href="<?php echo esc_url( $booking_url ); ?>" target="_blank" rel="noopener">
				<span class="kbs-button-text"><?php esc_html_e( 'Open Link', 'kemetale-booking-system' ); ?></span>
			</a>
			<button type="button" class="kbs-action-button is-secondary" data-kbs-copy-booking-link="<?php echo esc_url( $booking_url ); ?>">
				<span class="kbs-button-text"><?php esc_html_e( 'Copy Link', 'kemetale-booking-system' ); ?></span>
			</button>
			<?php if ( ! empty( $row['booking_expires'] ) ) : ?>
				<span class="kbs-subtle"><?php echo esc_html( sprintf( __( 'Expires: %s', 'kemetale-booking-system' ), $row['booking_expires'] ) ); ?></span>
			<?php endif; ?>
			<?php
		} elseif ( in_array( $status, array( 'approved', 'confirmed' ), true ) ) {
			?>
			<button type="button" class="kbs-action-button is-secondary" data-kbs-generate-booking-link="1" data-kbs-request-id="<?php echo esc_attr( (string) $request_id ); ?>" data-kbs-loading-text="<?php esc_attr_e( 'Generating...', 'kemetale-booking-system' ); ?>">
				<span class="kbs-button-text"><?php esc_html_e( 'Generate Link', 'kemetale-booking-system' ); ?></span>
			</button>
			<?php
		} elseif ( in_array( $status, array( 'new', 'pending' ), true ) ) {
			?>
			<button
				type="button"
				class="kbs-action-button is-primary-soft"
				data-kbs-review-request="1"
				data-kbs-request-id="<?php echo esc_attr( (string) $request_id ); ?>"
				data-kbs-customer="<?php echo esc_attr( isset( $row['customer_name'] ) ? $row['customer_name'] : '' ); ?>"
				data-kbs-type="<?php echo esc_attr( isset( $row['request_type_label'] ) ? $row['request_type_label'] : $request_type ); ?>"
				data-kbs-dates="<?php echo esc_attr( isset( $row['date_range'] ) ? $row['date_range'] : '' ); ?>"
				data-kbs-route="<?php echo esc_attr( isset( $row['route_name'] ) ? $row['route_name'] : '' ); ?>"
				data-kbs-estimate="<?php echo esc_attr( number_format( $estimate, 2, '.', '' ) ); ?>"
				data-kbs-loading-text="<?php esc_attr_e( 'Opening...', 'kemetale-booking-system' ); ?>"
			>
				<span class="kbs-button-text"><?php esc_html_e( 'Approve / Reject', 'kemetale-booking-system' ); ?></span>
			</button>
			<?php
		} else {
			echo '<span class="kbs-subtle">' . esc_html__( 'Workflow complete.', 'kemetale-booking-system' ) . '</span>';
		}

		?>
		<button
			type="button"
			class="kbs-action-button is-danger"
			data-kbs-delete-gap-request="1"
			data-kbs-request-id="<?php echo esc_attr( (string) $request_id ); ?>"
			data-kbs-loading-text="<?php esc_attr_e( 'Deleting...', 'kemetale-booking-system' ); ?>"
		>
			<span class="kbs-button-text"><?php esc_html_e( 'Delete', 'kemetale-booking-system' ); ?></span>
		</button>
		<?php

		echo '</div>';
	}

	/**
	 * Returns a secure URL for gap request actions.
	 *
	 * @param int    $request_id Gap request ID.
	 * @param string $action Gap action.
	 *
	 * @return string
	 */
	private function get_gap_request_action_url( $request_id, $action ) {
		$url = $this->get_module_url(
			'gap-requests',
			array(
				'kbs_gap_action' => $action,
				'request_id'      => $request_id,
			)
		);

		return wp_nonce_url( $url, 'kbs_gap_request_' . $action . '_' . $request_id );
	}


	/**
	 * Renders the gap request review modal.
	 *
	 * @return void
	 */
	private function render_gap_review_modal() {
		?>
		<div class="kbs-modal kbs-review-modal" data-kbs-review-modal hidden>
			<div class="kbs-modal-backdrop" data-kbs-close-review></div>
			<div class="kbs-modal-card kbs-review-card" role="dialog" aria-modal="true" aria-labelledby="kbs-review-modal-title">
				<p class="kbs-overline"><?php esc_html_e( 'Gap Request Workflow', 'kemetale-booking-system' ); ?></p>
				<h3 id="kbs-review-modal-title"><?php esc_html_e( 'Review Request', 'kemetale-booking-system' ); ?></h3>
				<p class="kbs-review-intro" data-kbs-review-summary><?php esc_html_e( 'Review this request, set the final demo price, and approve or reject it.', 'kemetale-booking-system' ); ?></p>

				<div class="kbs-review-details" data-kbs-review-details></div>

				<div class="kbs-form-section">
					<div class="kbs-form-grid">
						<div class="kbs-field">
							<label for="kbs-review-final-price"><?php esc_html_e( 'Final Approved Price', 'kemetale-booking-system' ); ?></label>
							<input id="kbs-review-final-price" type="number" min="0" step="0.01" data-kbs-review-final-price />
							<p class="kbs-field-help"><?php esc_html_e( 'This can override the estimated price for the demo approval.', 'kemetale-booking-system' ); ?></p>
						</div>
						<div class="kbs-field is-full">
							<label for="kbs-review-admin-note"><?php esc_html_e( 'Admin Notes', 'kemetale-booking-system' ); ?></label>
							<textarea id="kbs-review-admin-note" rows="4" data-kbs-review-admin-note placeholder="<?php esc_attr_e( 'Add approval/rejection notes for the client team.', 'kemetale-booking-system' ); ?>"></textarea>
						</div>
					</div>
				</div>

				<div class="kbs-workflow-message" data-kbs-review-message></div>

				<div class="kbs-modal-actions">
					<button type="button" class="button kbs-button-secondary" data-kbs-close-review><?php esc_html_e( 'Cancel', 'kemetale-booking-system' ); ?></button>
					<button type="button" class="button kbs-button-secondary is-danger" data-kbs-workflow-decision="reject" data-kbs-loading-text="<?php esc_attr_e( 'Rejecting...', 'kemetale-booking-system' ); ?>"><span class="kbs-button-text"><?php esc_html_e( 'Reject Request', 'kemetale-booking-system' ); ?></span></button>
					<button type="button" class="button button-primary kbs-cta-button" data-kbs-workflow-decision="approve" data-kbs-loading-text="<?php esc_attr_e( 'Approving...', 'kemetale-booking-system' ); ?>"><span class="kbs-button-text"><?php esc_html_e( 'Approve Request', 'kemetale-booking-system' ); ?></span></button>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the delete confirmation modal.
	 *
	 * @return void
	 */

	/**
	 * Renders the delete confirmation modal.
	 *
	 * @return void
	 */
	private function render_delete_modal()
	{
		?>
<div class="kbs-modal" data-kbs-delete-modal hidden>
    <div class="kbs-modal-backdrop" data-kbs-close-delete></div>

    <div class="kbs-modal-card" role="dialog" aria-modal="true" aria-labelledby="kbs-delete-modal-title">
        <h3 id="kbs-delete-modal-title"><?php esc_html_e('Delete record?', 'kemetale-booking-system'); ?></h3>

        <p data-kbs-delete-message>
            <?php esc_html_e('This action will permanently remove the selected record.', 'kemetale-booking-system'); ?>
        </p>

        <div class="kbs-modal-actions">
            <button type="button" class="button kbs-button-secondary" data-kbs-close-delete>
                <?php esc_html_e('Cancel', 'kemetale-booking-system'); ?>
            </button>

            <a class="button button-primary kbs-cta-button is-danger" href="#" data-kbs-delete-confirm
                data-kbs-loading-text="<?php esc_attr_e('Deleting...', 'kemetale-booking-system'); ?>">
                <span class="kbs-button-text"><?php esc_html_e('Delete Record', 'kemetale-booking-system'); ?></span>
            </a>
        </div>
    </div>
</div>
<?php
	}


	/**
	 * Converts a cabin/waitlist gap request into a scheduled cabin trip for demo purposes.
	 *
	 * @return void
	 */
	private function handle_convert_cabin_waitlist_request() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage Kemetale Booking System.', 'kemetale-booking-system' ) );
		}

		$request_id = isset( $_GET['request_id'] ) ? absint( wp_unslash( $_GET['request_id'] ) ) : 0;

		if ( empty( $request_id ) ) {
			$this->persist_notice( 'error', __( 'Invalid gap request selected.', 'kemetale-booking-system' ) );
			$this->redirect_to_module( 'gap-requests' );
		}

		check_admin_referer( 'kbs_gap_request_convert_cabin_trip_' . $request_id );

		$result = $this->repository->convert_gap_request_to_cabin_trip( $request_id );

		if ( is_wp_error( $result ) ) {
			$this->persist_notice( 'error', $result->get_error_message() );
			$this->redirect_to_module( 'gap-requests' );
		}

		$this->persist_notice( 'success', __( 'Cabin/waitlist request converted into a scheduled cabin trip for the demo.', 'kemetale-booking-system' ) );
		$this->redirect_to_module( 'gap-requests' );
	}

	/**
	 * Handles a save request.
	 *
	 * @return void
	 */
	private function handle_save_request() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage Kemetale Booking System.', 'kemetale-booking-system' ) );
		}

		$module_key = isset( $_POST['kbs_module'] ) ? sanitize_key( wp_unslash( $_POST['kbs_module'] ) ) : '';
		$modules    = $this->get_modules();

		if ( ! isset( $modules[ $module_key ] ) ) {
			return;
		}

		check_admin_referer( 'kbs_save_' . $module_key );

		$record_id = isset( $_POST['kbs_record_id'] ) ? absint( wp_unslash( $_POST['kbs_record_id'] ) ) : 0;
		$data      = $this->sanitize_module_input( $module_key, $_POST );
		$validation = $this->validate_module_input( $module_key, $data );

		if ( is_wp_error( $validation ) ) {
			$this->add_request_notice( 'error', $validation->get_error_message() );
			$this->sticky_module    = $module_key;
			$this->sticky_values    = $data;
			$this->sticky_record_id = $record_id;

			return;
		}

		if ( 'settings' === $module_key ) {
			update_option( Kemetale_Booking_System_Database::OPTION_SETTINGS, $data );
			$this->persist_notice( 'success', __( 'Settings saved successfully.', 'kemetale-booking-system' ) );
			$this->redirect_to_module( $module_key );
		}

		$module       = $modules[ $module_key ];
		$save_callback = $module['save_callback'];
		$result       = $this->repository->$save_callback( $data, $record_id );

		if ( is_wp_error( $result ) ) {
			$this->add_request_notice( 'error', $result->get_error_message() );
			$this->sticky_module    = $module_key;
			$this->sticky_values    = $data;
			$this->sticky_record_id = $record_id;

			return;
		}

		$message = $record_id ? sprintf( __( '%s updated successfully.', 'kemetale-booking-system' ), $module['singular_label'] ) : sprintf( __( '%s added successfully.', 'kemetale-booking-system' ), $module['singular_label'] );

		$this->persist_notice( 'success', $message );
		$this->redirect_to_module( $module_key );
	}

	/**
	 * Handles a delete request.
	 *
	 * @return void
	 */
	private function handle_delete_request() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage Kemetale Booking System.', 'kemetale-booking-system' ) );
		}

		$module_key = isset( $_GET['kbs_module'] ) ? sanitize_key( wp_unslash( $_GET['kbs_module'] ) ) : '';
		$record_id  = isset( $_GET['record_id'] ) ? absint( wp_unslash( $_GET['record_id'] ) ) : 0;
		$modules    = $this->get_modules();

		if ( empty( $record_id ) || ! isset( $modules[ $module_key ] ) || empty( $modules[ $module_key ]['can_manage'] ) ) {
			return;
		}

		check_admin_referer( 'kbs_delete_' . $module_key . '_' . $record_id );

		$delete_callback = $modules[ $module_key ]['delete_callback'];
		$result          = $this->repository->$delete_callback( $record_id );

		if ( is_wp_error( $result ) ) {
			$this->persist_notice( 'error', $result->get_error_message() );
			$this->redirect_to_module( $module_key );
		}

		$this->persist_notice( 'success', sprintf( __( '%s deleted successfully.', 'kemetale-booking-system' ), $modules[ $module_key ]['singular_label'] ) );
		$this->redirect_to_module( $module_key );
	}

	/**
	 * Returns the configured modules.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function get_modules() {
		$status_options = $this->get_status_options();

		return array(
			'dashboard' => array(
				'key'         => 'dashboard',
				'label'       => __( 'Dashboard', 'kemetale-booking-system' ),
				'page_slug'   => $this->plugin_name,
				'mode'        => 'dashboard',
				'title'       => __( 'Operations Dashboard', 'kemetale-booking-system' ),
				'description' => __( 'A client-friendly overview of inventory, trip states, and operational readiness.', 'kemetale-booking-system' ),
			),
			'boats' => array(
				'key'              => 'boats',
				'label'            => __( 'Boats', 'kemetale-booking-system' ),
				'page_slug'        => $this->plugin_name . '-boats',
				'mode'             => 'crud',
				'can_manage'       => true,
				'singular_label'   => __( 'Boat', 'kemetale-booking-system' ),
				'title'            => __( 'Boats', 'kemetale-booking-system' ),
				'description'      => __( 'Manage the core vessel records that drive capacity, room assignments, and trips.', 'kemetale-booking-system' ),
				'form_description' => __( 'Create or update a boat record. The slug should be unique and is useful for future integrations.', 'kemetale-booking-system' ),
				'notes_title'      => __( 'Module Notes', 'kemetale-booking-system' ),
				'notes_description'=> __( 'Boat records sit at the top of the inventory hierarchy.', 'kemetale-booking-system' ),
				'notes'            => array(
					__( 'Each boat owns room inventory, trip capacity, and higher-level availability logic.', 'kemetale-booking-system' ),
					__( 'Max charter capacity represents the total guest count for a full private charter.', 'kemetale-booking-system' ),
					__( 'Keep status set to Active when the boat should be available for planning and pricing.', 'kemetale-booking-system' ),
				),
				'list_title'       => __( 'Current Boats', 'kemetale-booking-system' ),
				'list_description' => __( 'These boats are available for room assignments, trips, and pricing rules.', 'kemetale-booking-system' ),
				'empty_title'      => __( 'No boats found', 'kemetale-booking-system' ),
				'empty_description'=> __( 'Add a boat to begin building room inventory and trips.', 'kemetale-booking-system' ),
				'save_callback'    => 'save_boat',
				'delete_callback'  => 'delete_boat',
				'single_callback'  => 'get_boat',
				'list_callback'    => 'get_boats',
				'fields'           => array(
					'boat_name' => array(
						'label'       => __( 'Boat Name', 'kemetale-booking-system' ),
						'type'        => 'text',
						'placeholder' => __( 'Kemet', 'kemetale-booking-system' ),
						'description' => __( 'Use the client-facing boat name.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'text',
					),
					'boat_slug' => array(
						'label'       => __( 'Boat Slug', 'kemetale-booking-system' ),
						'type'        => 'text',
						'placeholder' => __( 'kemet', 'kemetale-booking-system' ),
						'description' => __( 'A short unique identifier for future URLs and integrations.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'slug',
					),
					'max_charter_capacity' => array(
						'label'       => __( 'Max Charter Capacity', 'kemetale-booking-system' ),
						'type'        => 'number',
						'description' => __( 'Total guests allowed when the boat is fully chartered.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'absint',
						'min'         => 1,
					),
					'status' => array(
						'label'       => __( 'Status', 'kemetale-booking-system' ),
						'type'        => 'select',
						'description' => __( 'Inactive boats remain in the system but should not be used for new planning.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'select',
						'options'     => $status_options,
					),
				),
				'columns'          => array(
					array(
						'key'   => 'boat_name',
						'label' => __( 'Boat', 'kemetale-booking-system' ),
						'type'  => 'primary',
						'sub_key' => 'boat_slug',
					),
					array(
						'key'   => 'max_charter_capacity',
						'label' => __( 'Capacity', 'kemetale-booking-system' ),
						'type'  => 'text',
					),
					array(
						'key'   => 'status_label',
						'label' => __( 'Status', 'kemetale-booking-system' ),
						'type'  => 'badge',
						'class_key' => 'status_class',
					),
				),
			),
			'rooms' => array(
				'key'              => 'rooms',
				'label'            => __( 'Rooms', 'kemetale-booking-system' ),
				'page_slug'        => $this->plugin_name . '-rooms',
				'mode'             => 'crud',
				'can_manage'       => true,
				'singular_label'   => __( 'Room', 'kemetale-booking-system' ),
				'title'            => __( 'Rooms', 'kemetale-booking-system' ),
				'description'      => __( 'Manage room inventory for each boat, including type, code, occupancy, and display order.', 'kemetale-booking-system' ),
				'form_description' => __( 'Rooms are grouped by boat and room type. Codes like L1 or D2 are especially useful for the client workbook mapping.', 'kemetale-booking-system' ),
				'notes_title'      => __( 'Room Inventory Logic', 'kemetale-booking-system' ),
				'notes_description'=> __( 'Room data helps the client track cabin families and future sellable inventory.', 'kemetale-booking-system' ),
				'notes'            => array(
					__( 'Room Type is the cabin family such as Lazuli, Doum, or Aur.', 'kemetale-booking-system' ),
					__( 'Room Code is the short code shown in calendar or sales references, such as L1 or A2.', 'kemetale-booking-system' ),
					__( 'Display Order controls how cabins appear in future room grids and frontend selectors.', 'kemetale-booking-system' ),
				),
				'list_title'       => __( 'Current Rooms', 'kemetale-booking-system' ),
				'list_description' => __( 'These rooms are available for future cabin inventory and pricing flows.', 'kemetale-booking-system' ),
				'empty_title'      => __( 'No rooms found', 'kemetale-booking-system' ),
				'empty_description'=> __( 'Add rooms after creating at least one boat.', 'kemetale-booking-system' ),
				'save_callback'    => 'save_room',
				'delete_callback'  => 'delete_room',
				'single_callback'  => 'get_room',
				'list_callback'    => 'get_rooms',
				'fields'           => array(
					'boat_id' => array(
						'label'       => __( 'Boat', 'kemetale-booking-system' ),
						'type'        => 'select',
						'description' => __( 'Choose the boat that owns this room inventory.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'select',
						'options_callback' => 'get_boat_options',
					),
					'room_group' => array(
						'label'       => __( 'Room Type', 'kemetale-booking-system' ),
						'type'        => 'text',
						'placeholder' => __( 'Lazuli', 'kemetale-booking-system' ),
						'description' => __( 'Use a cabin family or room category label.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'text',
					),
					'room_name' => array(
						'label'       => __( 'Room Name', 'kemetale-booking-system' ),
						'type'        => 'text',
						'placeholder' => __( 'Lazuli 1', 'kemetale-booking-system' ),
						'description' => __( 'A readable internal or client-facing room label.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'text',
					),
					'room_code' => array(
						'label'       => __( 'Room Code', 'kemetale-booking-system' ),
						'type'        => 'text',
						'placeholder' => __( 'L1', 'kemetale-booking-system' ),
						'description' => __( 'Short code used in schedules and availability sheets.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'text',
					),
					'max_occupancy' => array(
						'label'       => __( 'Capacity', 'kemetale-booking-system' ),
						'type'        => 'number',
						'description' => __( 'Number of guests the room can hold. Client default: Lazuli/Aur = 2 guests, Doum = 3 guests.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'absint',
						'min'         => 1,
					),
					'sort_order' => array(
						'label'       => __( 'Display Order', 'kemetale-booking-system' ),
						'type'        => 'number',
						'description' => __( 'Lower numbers appear earlier in the room list.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'absint',
						'min'         => 0,
					),
					'status' => array(
						'label'       => __( 'Status', 'kemetale-booking-system' ),
						'type'        => 'select',
						'description' => __( 'Inactive rooms stay in the system but should not be sold or priced.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'select',
						'options'     => $status_options,
					),
				),
				'columns'          => array(
					array(
						'key'   => 'boat_name',
						'label' => __( 'Boat', 'kemetale-booking-system' ),
						'type'  => 'text',
					),
					array(
						'key'   => 'room_group',
						'label' => __( 'Room Type', 'kemetale-booking-system' ),
						'type'  => 'text',
					),
					array(
						'key'   => 'room_name',
						'label' => __( 'Room', 'kemetale-booking-system' ),
						'type'  => 'primary',
						'sub_key' => 'room_code',
					),
					array(
						'key'   => 'max_occupancy',
						'label' => __( 'Guests', 'kemetale-booking-system' ),
						'type'  => 'text',
					),
					array(
						'key'   => 'status_label',
						'label' => __( 'Status', 'kemetale-booking-system' ),
						'type'  => 'badge',
						'class_key' => 'status_class',
					),
				),
			),
			'routes' => array(
				'key'              => 'routes',
				'label'            => __( 'Routes', 'kemetale-booking-system' ),
				'page_slug'        => $this->plugin_name . '-routes',
				'mode'             => 'crud',
				'can_manage'       => true,
				'singular_label'   => __( 'Route', 'kemetale-booking-system' ),
				'title'            => __( 'Routes', 'kemetale-booking-system' ),
				'description'      => __( 'Manage departure and arrival route pairs, including transit time and operational status.', 'kemetale-booking-system' ),
				'form_description' => __( 'Route records help the client build consistent trip templates and future automatic pricing rules.', 'kemetale-booking-system' ),
				'notes_title'      => __( 'Route Notes', 'kemetale-booking-system' ),
				'notes_description'=> __( 'Routes represent reusable movement templates, not one-off bookings.', 'kemetale-booking-system' ),
				'notes'            => array(
					__( 'Route Pair is a friendly label like Aswan to Luxor or Luxor to Aswan.', 'kemetale-booking-system' ),
					__( 'Transit Time can be numeric or descriptive, for example 2 days or Next day.', 'kemetale-booking-system' ),
					__( 'Use Active status when the route should appear in trip planning and pricing logic.', 'kemetale-booking-system' ),
				),
				'list_title'       => __( 'Current Routes', 'kemetale-booking-system' ),
				'list_description' => __( 'These routes can be attached to trips and future pricing rules.', 'kemetale-booking-system' ),
				'empty_title'      => __( 'No routes found', 'kemetale-booking-system' ),
				'empty_description'=> __( 'Add fixed route pairs to support trip planning.', 'kemetale-booking-system' ),
				'save_callback'    => 'save_route',
				'delete_callback'  => 'delete_route',
				'single_callback'  => 'get_route',
				'list_callback'    => 'get_routes',
				'fields'           => array(
					'route_name' => array(
						'label'       => __( 'Route Pair', 'kemetale-booking-system' ),
						'type'        => 'text',
						'placeholder' => __( 'Aswan to Luxor', 'kemetale-booking-system' ),
						'description' => __( 'A human-readable route label.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'text',
					),
					'route_code' => array(
						'label'       => __( 'Route Code', 'kemetale-booking-system' ),
						'type'        => 'text',
						'placeholder' => __( 'KBS-R4', 'kemetale-booking-system' ),
						'description' => __( 'Short internal identifier for the route.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'text',
					),
					'origin' => array(
						'label'       => __( 'Departure City', 'kemetale-booking-system' ),
						'type'        => 'text',
						'placeholder' => __( 'Aswan', 'kemetale-booking-system' ),
						'description' => __( 'Where the route starts.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'text',
					),
					'destination' => array(
						'label'       => __( 'Arrival City', 'kemetale-booking-system' ),
						'type'        => 'text',
						'placeholder' => __( 'Luxor', 'kemetale-booking-system' ),
						'description' => __( 'Where the route ends.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'text',
					),
					'transit_time' => array(
						'label'       => __( 'Transit Time', 'kemetale-booking-system' ),
						'type'        => 'text',
						'placeholder' => __( '2 days', 'kemetale-booking-system' ),
						'description' => __( 'Use the client-facing travel duration or transit note.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'text',
					),
					'status' => array(
						'label'       => __( 'Status', 'kemetale-booking-system' ),
						'type'        => 'select',
						'description' => __( 'Inactive routes stay saved but are not intended for active planning.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'select',
						'options'     => $status_options,
					),
				),
				'columns'          => array(
					array(
						'key'   => 'route_name',
						'label' => __( 'Route', 'kemetale-booking-system' ),
						'type'  => 'primary',
						'sub_key' => 'route_code',
					),
					array(
						'key'   => 'origin',
						'label' => __( 'Departure', 'kemetale-booking-system' ),
						'type'  => 'text',
					),
					array(
						'key'   => 'destination',
						'label' => __( 'Arrival', 'kemetale-booking-system' ),
						'type'  => 'text',
					),
					array(
						'key'   => 'transit_time',
						'label' => __( 'Transit', 'kemetale-booking-system' ),
						'type'  => 'text',
					),
					array(
						'key'   => 'status_label',
						'label' => __( 'Status', 'kemetale-booking-system' ),
						'type'  => 'badge',
						'class_key' => 'status_class',
					),
				),
			),
			'trips' => array(
				'key'              => 'trips',
				'label'            => __( 'Trips', 'kemetale-booking-system' ),
				'page_slug'        => $this->plugin_name . '-trips',
				'mode'             => 'crud',
				'can_manage'       => true,
				'singular_label'   => __( 'Trip', 'kemetale-booking-system' ),
				'title'            => __( 'Trips', 'kemetale-booking-system' ),
				'description'      => __( 'Manage individual trip windows and assign each one to a boat, route, trip type, and status.', 'kemetale-booking-system' ),
				'form_description' => __( 'Trips are the editable calendar blocks used to represent cabin inventory, confirmed charters, and open gaps.', 'kemetale-booking-system' ),
				'notes_title'      => __( 'Trip State Logic', 'kemetale-booking-system' ),
				'notes_description'=> __( 'The trip type controls how the client interprets the date block.', 'kemetale-booking-system' ),
				'notes'            => array(
					__( 'Cabin Trip: shared inventory intended for cabin-by-cabin demand.', 'kemetale-booking-system' ),
					__( 'Confirmed Charter: a committed private booking that should block conflicting demand.', 'kemetale-booking-system' ),
					__( 'Open Gap: an available window between trips that can later become a charter or cabin trip.', 'kemetale-booking-system' ),
				),
				'list_title'       => __( 'Current Trips', 'kemetale-booking-system' ),
				'list_description' => __( 'Every trip record also feeds the Calendar module.', 'kemetale-booking-system' ),
				'empty_title'      => __( 'No trips found', 'kemetale-booking-system' ),
				'empty_description'=> __( 'Add a trip to create visible availability on the calendar.', 'kemetale-booking-system' ),
				'save_callback'    => 'save_trip',
				'delete_callback'  => 'delete_trip',
				'single_callback'  => 'get_trip',
				'list_callback'    => 'get_trips',
				'fields'           => array(
					'trip_name' => array(
						'label'       => __( 'Trip Title', 'kemetale-booking-system' ),
						'type'        => 'text',
						'placeholder' => __( 'Open Gap', 'kemetale-booking-system' ),
						'description' => __( 'A clear title the client will recognize in the calendar and tables.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'text',
					),
					'boat_id' => array(
						'label'       => __( 'Boat', 'kemetale-booking-system' ),
						'type'        => 'select',
						'description' => __( 'Every trip belongs to one boat.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'select',
						'options_callback' => 'get_boat_options',
					),
					'route_id' => array(
						'label'       => __( 'Route', 'kemetale-booking-system' ),
						'type'        => 'select',
						'description' => __( 'Attach the planned movement route for this trip.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'select',
						'options_callback' => 'get_route_options',
					),
					'trip_type' => array(
						'label'       => __( 'Trip Type', 'kemetale-booking-system' ),
						'type'        => 'select',
						'description' => __( 'Choose the inventory state that best describes this date block.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'select',
						'options'     => array(
							'cabin_trip'        => __( 'Cabin Trip', 'kemetale-booking-system' ),
							'confirmed_charter' => __( 'Confirmed Charter', 'kemetale-booking-system' ),
							'open_gap'          => __( 'Open Gap', 'kemetale-booking-system' ),
						),
					),
					'start_date' => array(
						'label'       => __( 'Start Date', 'kemetale-booking-system' ),
						'type'        => 'date',
						'description' => __( 'The first active date of the trip block.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'date',
					),
					'end_date' => array(
						'label'       => __( 'End Date', 'kemetale-booking-system' ),
						'type'        => 'date',
						'description' => __( 'The final active date of the trip block.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'date',
					),
					'status' => array(
						'label'       => __( 'Status', 'kemetale-booking-system' ),
						'type'        => 'select',
						'description' => __( 'Use scheduled, confirmed, open, or cancelled to clarify the trip lifecycle.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'select',
						'options'     => array(
							'scheduled' => __( 'Scheduled', 'kemetale-booking-system' ),
							'confirmed' => __( 'Confirmed', 'kemetale-booking-system' ),
							'open'      => __( 'Open', 'kemetale-booking-system' ),
							'pending'   => __( 'Pending', 'kemetale-booking-system' ),
							'converted' => __( 'Converted / Closed', 'kemetale-booking-system' ),
							'closed'    => __( 'Closed', 'kemetale-booking-system' ),
							'cancelled' => __( 'Cancelled', 'kemetale-booking-system' ),
						),
					),
					'max_capacity' => array(
						'label'       => __( 'Max Capacity', 'kemetale-booking-system' ),
						'type'        => 'number',
						'description' => __( 'Optional but helpful for planning cabin or charter sell-through.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'absint',
						'min'         => 0,
					),
					'available_capacity' => array(
						'label'       => __( 'Available Capacity', 'kemetale-booking-system' ),
						'type'        => 'number',
						'description' => __( 'For confirmed charters this is often 0. For open gaps it may equal max capacity.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'absint',
						'min'         => 0,
					),
					'notes' => array(
						'label'       => __( 'Internal Notes', 'kemetale-booking-system' ),
						'type'        => 'textarea',
						'description' => __( 'Optional internal context for the client team.', 'kemetale-booking-system' ),
						'required'    => false,
						'sanitize'    => 'textarea',
						'rows'        => 4,
						'full_width'  => true,
					),
				),
				'columns'          => array(
					array(
						'key'   => 'trip_name',
						'label' => __( 'Trip', 'kemetale-booking-system' ),
						'type'  => 'primary',
						'sub_key' => 'route_summary',
					),
					array(
						'key'   => 'boat_name',
						'label' => __( 'Boat', 'kemetale-booking-system' ),
						'type'  => 'text',
					),
					array(
						'key'   => 'trip_type_label',
						'label' => __( 'Type', 'kemetale-booking-system' ),
						'type'  => 'badge',
						'class_key' => 'trip_type_class',
					),
					array(
						'key'   => 'status_label',
						'label' => __( 'Status', 'kemetale-booking-system' ),
						'type'  => 'badge',
						'class_key' => 'status_class',
					),
					array(
						'key'   => 'start_date_label',
						'label' => __( 'Start', 'kemetale-booking-system' ),
						'type'  => 'text',
					),
					array(
						'key'   => 'end_date_label',
						'label' => __( 'End', 'kemetale-booking-system' ),
						'type'  => 'text',
					),
				),
			),
			'calendar' => array(
				'key'         => 'calendar',
				'label'       => __( 'Calendar', 'kemetale-booking-system' ),
				'page_slug'   => $this->plugin_name . '-calendar',
				'mode'        => 'calendar',
				'title'       => __( 'Calendar', 'kemetale-booking-system' ),
				'description' => __( 'A visual management view of editable trip data across months.', 'kemetale-booking-system' ),
			),
			'gap-requests' => array(
				'key'              => 'gap-requests',
				'label'            => __( 'Gap Requests', 'kemetale-booking-system' ),
				'page_slug'        => $this->plugin_name . '-gap-requests',
				'mode'             => 'read_only',
				'title'            => __( 'Gap Requests', 'kemetale-booking-system' ),
				'description'      => __( 'Review submitted inquiries and convert cabin/waitlist requests into demo cabin trips.', 'kemetale-booking-system' ),
				'notes_title'      => __( 'Gap Request Workflow', 'kemetale-booking-system' ),
				'notes_description'=> __( 'For the demo, cabin/waitlist requests can be converted into scheduled cabin trips from this screen.', 'kemetale-booking-system' ),
				'notes'            => array(
					__( 'A gap request begins when a guest or partner wants to use an available date gap.', 'kemetale-booking-system' ),
					__( 'Cabin/waitlist requests can be converted into a scheduled cabin trip to show the approval concept.', 'kemetale-booking-system' ),
					__( 'Pending cabin/waitlist requests can be converted into a scheduled Cabin Trip for the demo.', 'kemetale-booking-system' ),
				),
				'list_title'       => __( 'Incoming Requests', 'kemetale-booking-system' ),
				'list_description' => __( 'Submitted inquiries are listed here. Cabin/waitlist requests can be converted into demo cabin trips.', 'kemetale-booking-system' ),
				'empty_title'      => __( 'No gap requests yet', 'kemetale-booking-system' ),
				'empty_description'=> __( 'Future inquiry submissions will appear here once the request workflow is built.', 'kemetale-booking-system' ),
				'columns'          => array(
					array(
						'key'   => 'customer_name',
						'label' => __( 'Guest', 'kemetale-booking-system' ),
						'type'  => 'primary',
						'sub_key' => 'customer_email',
					),
					array(
						'key'   => 'request_type_label',
						'label' => __( 'Request Type', 'kemetale-booking-system' ),
						'type'  => 'text',
					),
					array(
						'key'   => 'date_range',
						'label' => __( 'Dates', 'kemetale-booking-system' ),
						'type'  => 'text',
					),
					array(
						'key'   => 'route_name',
						'label' => __( 'Route', 'kemetale-booking-system' ),
						'type'  => 'text',
					),
					array(
						'key'   => 'guest_count',
						'label' => __( 'Guests', 'kemetale-booking-system' ),
						'type'  => 'text',
					),
					array(
						'key'   => 'request_source_label',
						'label' => __( 'Source', 'kemetale-booking-system' ),
						'type'  => 'badge',
						'class_key' => 'request_source_class',
					),
					array(
						'key'   => 'partner_name',
						'label' => __( 'Partner', 'kemetale-booking-system' ),
						'type'  => 'primary',
						'sub_key' => 'partner_code',
					),
					array(
						'key'   => 'partner_discount',
						'label' => __( 'Discount', 'kemetale-booking-system' ),
						'type'  => 'text',
					),

					array(
						'key'   => 'estimated_price_label',
						'label' => __( 'Estimate', 'kemetale-booking-system' ),
						'type'  => 'text',
					),
					array(
						'key'   => 'request_summary',
						'label' => __( 'Rooms / Notes', 'kemetale-booking-system' ),
						'type'  => 'text',
					),
					array(
						'key'   => 'booking_link_label',
						'label' => __( 'Booking Link', 'kemetale-booking-system' ),
						'type'  => 'text',
					),
					array(
						'key'   => 'status_label',
						'label' => __( 'Status', 'kemetale-booking-system' ),
						'type'  => 'badge',
						'class_key' => 'status_class',
					),
				),
			),
			'partners' => array(
				'key'              => 'partners',
				'label'            => __( 'Partners', 'kemetale-booking-system' ),
				'page_slug'        => $this->plugin_name . '-partners',
				'mode'             => 'crud',
				'can_manage'       => true,
				'singular_label'   => __( 'Partner', 'kemetale-booking-system' ),
				'title'            => __( 'Partners', 'kemetale-booking-system' ),
				'description'      => __( 'Manage B2B partner records, codes, and discount behavior.', 'kemetale-booking-system' ),
				'form_description' => __( 'Partners can later be tied to requests, discounts, and private booking links.', 'kemetale-booking-system' ),
				'notes_title'      => __( 'Partner Discount Logic', 'kemetale-booking-system' ),
				'notes_description'=> __( 'Partners represent external sellers, agencies, or B2B channels.', 'kemetale-booking-system' ),
				'notes'            => array(
					__( 'Partner Code is the future-friendly identifier used to tag B2B demand.', 'kemetale-booking-system' ),
					__( 'Discount Type can be percentage, fixed amount, or none depending on the agreement.', 'kemetale-booking-system' ),
					__( 'Status can be used to archive or pause partner relationships without deleting history.', 'kemetale-booking-system' ),
				),
				'list_title'       => __( 'Current Partners', 'kemetale-booking-system' ),
				'list_description' => __( 'These partner records are ready for future request attribution and pricing adjustments.', 'kemetale-booking-system' ),
				'empty_title'      => __( 'No partners found', 'kemetale-booking-system' ),
				'empty_description'=> __( 'Add partner records when the client wants B2B discount and code support.', 'kemetale-booking-system' ),
				'save_callback'    => 'save_partner',
				'delete_callback'  => 'delete_partner',
				'single_callback'  => 'get_partner',
				'list_callback'    => 'get_partners',
				'fields'           => array(
					'partner_name' => array(
						'label'       => __( 'Partner Name', 'kemetale-booking-system' ),
						'type'        => 'text',
						'placeholder' => __( 'Nile Travel Co.', 'kemetale-booking-system' ),
						'description' => __( 'The business or partner name the client recognizes.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'text',
					),
					'partner_code' => array(
						'label'       => __( 'Partner Code', 'kemetale-booking-system' ),
						'type'        => 'text',
						'placeholder' => __( 'NILE10', 'kemetale-booking-system' ),
						'description' => __( 'A future booking or referral code for this partner.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'text',
					),
					'partner_type' => array(
						'label'       => __( 'Partner Type', 'kemetale-booking-system' ),
						'type'        => 'select',
						'description' => __( 'Choose the relationship type for reporting and future filtering.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'select',
						'options'     => array(
							'agency'    => __( 'Agency', 'kemetale-booking-system' ),
							'affiliate' => __( 'Affiliate', 'kemetale-booking-system' ),
							'operator'  => __( 'Operator', 'kemetale-booking-system' ),
							'guide'     => __( 'Guide', 'kemetale-booking-system' ),
						),
					),
					'contact_email' => array(
						'label'       => __( 'Contact Email', 'kemetale-booking-system' ),
						'type'        => 'email',
						'placeholder' => __( 'partner@example.com', 'kemetale-booking-system' ),
						'description' => __( 'Primary admin contact for the partner record.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'email',
					),
					'discount_type' => array(
						'label'       => __( 'Discount Type', 'kemetale-booking-system' ),
						'type'        => 'select',
						'description' => __( 'Choose how the partner discount should be interpreted.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'select',
						'options'     => array(
							'none'       => __( 'None', 'kemetale-booking-system' ),
							'percentage' => __( 'Percentage', 'kemetale-booking-system' ),
							'fixed'      => __( 'Fixed Amount', 'kemetale-booking-system' ),
						),
					),
					'discount_value' => array(
						'label'       => __( 'Discount Value', 'kemetale-booking-system' ),
						'type'        => 'number',
						'description' => __( 'Percentage or fixed amount depending on the selected discount type.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'float',
						'step'        => '0.01',
						'min'         => 0,
					),
					'status' => array(
						'label'       => __( 'Status', 'kemetale-booking-system' ),
						'type'        => 'select',
						'description' => __( 'Inactive partners stay stored but should not be used for new requests.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'select',
						'options'     => $status_options,
					),
				),
				'columns'          => array(
					array(
						'key'   => 'partner_name',
						'label' => __( 'Partner', 'kemetale-booking-system' ),
						'type'  => 'primary',
						'sub_key' => 'partner_code',
					),
					array(
						'key'   => 'partner_type',
						'label' => __( 'Type', 'kemetale-booking-system' ),
						'type'  => 'text',
					),
					array(
						'key'   => 'contact_email',
						'label' => __( 'Email', 'kemetale-booking-system' ),
						'type'  => 'text',
					),
					array(
						'key'   => 'discount_type',
						'label' => __( 'Discount', 'kemetale-booking-system' ),
						'type'  => 'text',
					),
					array(
						'key'   => 'status_label',
						'label' => __( 'Status', 'kemetale-booking-system' ),
						'type'  => 'badge',
						'class_key' => 'status_class',
					),
				),
			),
			'pricing-rules' => array(
				'key'              => 'pricing-rules',
				'label'            => __( 'Pricing Rules', 'kemetale-booking-system' ),
				'page_slug'        => $this->plugin_name . '-pricing-rules',
				'mode'             => 'crud',
				'can_manage'       => true,
				'singular_label'   => __( 'Pricing Rule', 'kemetale-booking-system' ),
				'title'            => __( 'Pricing Rules', 'kemetale-booking-system' ),
				'description'      => __( 'Manage reusable pricing rules that can be attached to boats, rooms, and routes.', 'kemetale-booking-system' ),
				'form_description' => __( 'Pricing rules prepare the backend for auto pricing, manual overrides, and per-night logic.', 'kemetale-booking-system' ),
				'notes_title'      => __( 'Pricing Logic Notes', 'kemetale-booking-system' ),
				'notes_description'=> __( 'This module is the bridge between manual client pricing and future automated calculations.', 'kemetale-booking-system' ),
				'notes'            => array(
					__( 'Use a Base Price when the trip or scope has a flat anchor price.', 'kemetale-booking-system' ),
					__( 'Use Per-Night Price when the final amount should scale with trip duration.', 'kemetale-booking-system' ),
					__( 'Status can help the client preserve historical rules while deactivating current ones.', 'kemetale-booking-system' ),
				),
				'list_title'       => __( 'Current Pricing Rules', 'kemetale-booking-system' ),
				'list_description' => __( 'Rules can be targeted to a boat, room, route, or a combination of those scopes.', 'kemetale-booking-system' ),
				'empty_title'      => __( 'No pricing rules found', 'kemetale-booking-system' ),
				'empty_description'=> __( 'Add pricing rules to prepare for future automatic and manual pricing flows.', 'kemetale-booking-system' ),
				'save_callback'    => 'save_pricing_rule',
				'delete_callback'  => 'delete_pricing_rule',
				'single_callback'  => 'get_pricing_rule',
				'list_callback'    => 'get_pricing_rules',
				'fields'           => array(
					'rule_name' => array(
						'label'       => __( 'Rule Name', 'kemetale-booking-system' ),
						'type'        => 'text',
						'placeholder' => __( 'Spring Luxor Charter', 'kemetale-booking-system' ),
						'description' => __( 'Use a clear internal pricing rule label.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'text',
					),
					'boat_id' => array(
						'label'          => __( 'Boat Scope', 'kemetale-booking-system' ),
						'type'           => 'select',
						'description'    => __( 'Optional boat-specific scope.', 'kemetale-booking-system' ),
						'required'       => false,
						'sanitize'       => 'select',
						'options_callback' => 'get_boat_options',
						'allow_empty'    => true,
						'empty_label'    => __( 'Any boat', 'kemetale-booking-system' ),
					),
					'room_id' => array(
						'label'          => __( 'Room Scope', 'kemetale-booking-system' ),
						'type'           => 'select',
						'description'    => __( 'Optional room-specific override.', 'kemetale-booking-system' ),
						'required'       => false,
						'sanitize'       => 'select',
						'options_callback' => 'get_room_options',
						'allow_empty'    => true,
						'empty_label'    => __( 'Any room', 'kemetale-booking-system' ),
					),
					'route_id' => array(
						'label'          => __( 'Route Scope', 'kemetale-booking-system' ),
						'type'           => 'select',
						'description'    => __( 'Optional route-specific rule scope.', 'kemetale-booking-system' ),
						'required'       => false,
						'sanitize'       => 'select',
						'options_callback' => 'get_route_options',
						'allow_empty'    => true,
						'empty_label'    => __( 'Any route', 'kemetale-booking-system' ),
					),
					'price_type' => array(
						'label'       => __( 'Price Type', 'kemetale-booking-system' ),
						'type'        => 'select',
						'description' => __( 'Choose how this pricing rule should be interpreted.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'select',
						'options'     => array(
							'base'            => __( 'Base Price', 'kemetale-booking-system' ),
							'per_night'       => __( 'Per Night', 'kemetale-booking-system' ),
							'manual_override' => __( 'Manual Override', 'kemetale-booking-system' ),
						),
					),
					'base_price' => array(
						'label'       => __( 'Base Price', 'kemetale-booking-system' ),
						'type'        => 'number',
						'description' => __( 'Flat anchor price in USD for the selected scope.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'float',
						'step'        => '0.01',
						'min'         => 0,
					),
					'per_night_price' => array(
						'label'       => __( 'Per-Night Price', 'kemetale-booking-system' ),
						'type'        => 'number',
						'description' => __( 'Optional nightly amount for duration-based pricing.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'float',
						'step'        => '0.01',
						'min'         => 0,
					),
					'status' => array(
						'label'       => __( 'Status', 'kemetale-booking-system' ),
						'type'        => 'select',
						'description' => __( 'Inactive pricing rules remain in history but do not apply operationally.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'select',
						'options'     => $status_options,
					),
				),
				'columns'          => array(
					array(
						'key'   => 'rule_name',
						'label' => __( 'Rule', 'kemetale-booking-system' ),
						'type'  => 'primary',
						'sub_key' => 'route_name',
					),
					array(
						'key'   => 'boat_name',
						'label' => __( 'Boat', 'kemetale-booking-system' ),
						'type'  => 'text',
					),
					array(
						'key'   => 'room_label',
						'label' => __( 'Room', 'kemetale-booking-system' ),
						'type'  => 'text',
					),
					array(
						'key'   => 'price_type_label',
						'label' => __( 'Type', 'kemetale-booking-system' ),
						'type'  => 'text',
					),
					array(
						'key'   => 'base_price',
						'label' => __( 'Base Price', 'kemetale-booking-system' ),
						'type'  => 'price',
					),
					array(
						'key'   => 'status_label',
						'label' => __( 'Status', 'kemetale-booking-system' ),
						'type'  => 'badge',
						'class_key' => 'status_class',
					),
				),
			),
			'settings' => array(
				'key'              => 'settings',
				'label'            => __( 'Settings', 'kemetale-booking-system' ),
				'page_slug'        => $this->plugin_name . '-settings',
				'mode'             => 'settings',
				'title'            => __( 'Settings', 'kemetale-booking-system' ),
				'description'      => __( 'Control operational defaults for link expiry, trip minimums, deposits, and staged payments.', 'kemetale-booking-system' ),
				'notes_title'      => __( 'Settings Notes', 'kemetale-booking-system' ),
				'notes_description'=> __( 'These values shape future request approval and payment workflows.', 'kemetale-booking-system' ),
				'notes'            => array(
					__( 'Booking Link Expiry Hours defaults to 72 hours and can be changed anytime from this Settings screen.', 'kemetale-booking-system' ),
					__( 'Minimum Nights establishes the shortest allowed trip length for future request creation.', 'kemetale-booking-system' ),
					__( 'Future payment options can support Pay in Full, 25% deposit, 50% reminder, balance due 90 days before the trip, and Pay Cash.', 'kemetale-booking-system' ),
				),
				'fields'           => array(
					'brand_headline' => array(
						'label'       => __( 'Admin Headline', 'kemetale-booking-system' ),
						'type'        => 'text',
						'description' => __( 'Shown in the admin hero and useful for client-specific branding.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'text',
						'full_width'  => true,
					),
					'support_email' => array(
						'label'       => __( 'Support Email', 'kemetale-booking-system' ),
						'type'        => 'email',
						'description' => __( 'Operational support contact for the client team.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'email',
					),
					'primary_cta' => array(
						'label'       => __( 'Primary CTA Label', 'kemetale-booking-system' ),
						'type'        => 'text',
						'description' => __( 'Future-friendly label for the public booking action.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'text',
					),
					'booking_link_expiry_hours' => array(
						'label'       => __( 'Booking Link Expiry (Hours)', 'kemetale-booking-system' ),
						'type'        => 'number',
						'description' => __( 'How long private approval links should stay valid.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'absint',
						'min'         => 1,
					),
					'minimum_nights' => array(
						'label'       => __( 'Minimum Nights', 'kemetale-booking-system' ),
						'type'        => 'number',
						'description' => __( 'Shortest trip duration allowed in future request flows.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'absint',
						'min'         => 1,
					),
					'default_deposit_percentage' => array(
						'label'       => __( 'Default Deposit %', 'kemetale-booking-system' ),
						'type'        => 'number',
						'description' => __( 'Deposit percentage requested at the first payment stage.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'float',
						'step'        => '0.01',
						'min'         => 0,
						'max'         => 100,
					),
					'final_payment_percentage' => array(
						'label'       => __( 'Final Payment %', 'kemetale-booking-system' ),
						'type'        => 'number',
						'description' => __( 'Final payment percentage requested before completion.', 'kemetale-booking-system' ),
						'required'    => true,
						'sanitize'    => 'float',
						'step'        => '0.01',
						'min'         => 0,
						'max'         => 100,
					),
				),
			),
		);
	}

	/**
	 * Returns status select options.
	 *
	 * @return array<string, string>
	 */
	private function get_status_options() {
		return array(
			'active'   => __( 'Active', 'kemetale-booking-system' ),
			'inactive' => __( 'Inactive', 'kemetale-booking-system' ),
		);
	}

	/**
	 * Returns tab link data.
	 *
	 * @return array<string, array<string, string>>
	 */
	private function get_tab_links() {
		$tabs = array();

		foreach ( $this->get_modules() as $module_key => $module ) {
			$tabs[ $module_key ] = array(
				'label' => $module['label'],
				'url'   => $this->get_module_url( $module_key ),
			);
		}

		return $tabs;
	}

	/**
	 * Returns the current module key.
	 *
	 * @return string
	 */
	private function get_current_module_key() {
		$modules = $this->get_modules();
		$page    = $this->get_current_page_slug();

		if ( isset( $_GET['tab'] ) ) {
			$tab = sanitize_key( wp_unslash( $_GET['tab'] ) );

			if ( isset( $modules[ $tab ] ) ) {
				return $tab;
			}
		}

		foreach ( $modules as $module_key => $module ) {
			if ( $module['page_slug'] === $page ) {
				return $module_key;
			}
		}

		return 'dashboard';
	}

	/**
	 * Returns the current page slug.
	 *
	 * @return string
	 */
	private function get_current_page_slug() {
		return isset( $_REQUEST['page'] ) ? sanitize_key( wp_unslash( $_REQUEST['page'] ) ) : $this->plugin_name;
	}

	/**
	 * Returns a module URL.
	 *
	 * @param string $module_key Module key.
	 * @param array<string, mixed> $args Optional extra arguments.
	 *
	 * @return string
	 */
	private function get_module_url( $module_key, $args = array() ) {
		$modules = $this->get_modules();
		$module  = isset( $modules[ $module_key ] ) ? $modules[ $module_key ] : $modules['dashboard'];
		$base    = array(
			'page' => $module['page_slug'],
		);

		return add_query_arg( array_merge( $base, $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Returns an add URL for a module panel.
	 *
	 * @param string $module_key Module key.
	 *
	 * @return string
	 */
	private function get_add_url( $module_key ) {
		return $this->get_module_url(
			$module_key,
			array(
				'panel' => 'add',
			)
		);
	}

	/**
	 * Returns an edit URL for a module record.
	 *
	 * @param string $module_key Module key.
	 * @param int    $record_id Record ID.
	 *
	 * @return string
	 */
	private function get_edit_url( $module_key, $record_id ) {
		return $this->get_module_url(
			$module_key,
			array(
				'edit'  => $record_id,
				'panel' => 'edit',
			)
		);
	}

	/**
	 * Returns a delete URL for a module record.
	 *
	 * @param string $module_key Module key.
	 * @param int    $record_id Record ID.
	 *
	 * @return string
	 */
	private function get_delete_url( $module_key, $record_id ) {
		$url = $this->get_module_url(
			$module_key,
			array(
				'kbs_action' => 'delete',
				'kbs_module' => $module_key,
				'record_id'  => $record_id,
			)
		);

		return wp_nonce_url( $url, 'kbs_delete_' . $module_key . '_' . $record_id );
	}

	/**
	 * Returns list rows for a module.
	 *
	 * @param string $module_key Module key.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function get_module_rows( $module_key ) {
		$modules = $this->get_modules();

		if ( empty( $modules[ $module_key ]['list_callback'] ) ) {
			return array();
		}

		$callback = $modules[ $module_key ]['list_callback'];

		return $this->repository->$callback();
	}

	/**
	 * Returns the current form record for a module.
	 *
	 * @param string $module_key Module key.
	 *
	 * @return array<string, mixed>
	 */
	private function get_form_record( $module_key ) {
		if ( $this->sticky_module === $module_key && ! empty( $this->sticky_values ) ) {
			return array_merge(
				$this->get_default_record( $module_key ),
				$this->sticky_values,
				array(
					'id' => $this->sticky_record_id,
				)
			);
		}

		$record_id = isset( $_GET['edit'] ) ? absint( wp_unslash( $_GET['edit'] ) ) : 0;
		$modules   = $this->get_modules();

		if ( empty( $record_id ) || empty( $modules[ $module_key ]['single_callback'] ) ) {
			return $this->get_default_record( $module_key );
		}

		$record = $this->get_record_by_id( $module_key, $record_id );

		if ( empty( $record ) ) {
			$this->add_request_notice( 'error', sprintf( __( 'The requested %s could not be found.', 'kemetale-booking-system' ), strtolower( $modules[ $module_key ]['singular_label'] ) ) );

			return $this->get_default_record( $module_key );
		}

		return array_merge( $this->get_default_record( $module_key ), $record );
	}

	/**
	 * Returns default record values for a module.
	 *
	 * @param string $module_key Module key.
	 *
	 * @return array<string, mixed>
	 */
	private function get_default_record( $module_key ) {
		$modules = $this->get_modules();
		$record  = array(
			'id' => 0,
		);

		if ( empty( $modules[ $module_key ]['fields'] ) ) {
			return $record;
		}

		foreach ( $modules[ $module_key ]['fields'] as $field_key => $field ) {
			if ( isset( $field['default'] ) ) {
				$record[ $field_key ] = $field['default'];
			} elseif ( 'select' === $field['type'] && ! empty( $field['options'] ) ) {
				$keys                 = array_keys( $field['options'] );
				$record[ $field_key ] = ! empty( $field['allow_empty'] ) ? '' : reset( $keys );
			} else {
				$record[ $field_key ] = '';
			}
		}

		if ( 'trips' === $module_key ) {
			$record['status']             = 'scheduled';
			$record['trip_type']          = 'cabin_trip';
			$record['max_capacity']       = 19;
			$record['available_capacity'] = 19;
		}

		if ( 'boats' === $module_key ) {
			$record['max_charter_capacity'] = 19;
			$record['status']               = 'active';
		}

		if ( 'rooms' === $module_key ) {
			$record['max_occupancy'] = 2;
			$record['sort_order']    = 0;
			$record['status']        = 'active';
		}

		if ( 'routes' === $module_key ) {
			$record['status'] = 'active';
		}

		if ( 'partners' === $module_key ) {
			$record['partner_type']   = 'agency';
			$record['discount_type']  = 'none';
			$record['discount_value'] = 0;
			$record['status']         = 'active';
		}

		if ( 'pricing-rules' === $module_key ) {
			$record['price_type']      = 'base';
			$record['base_price']      = 0;
			$record['per_night_price'] = 0;
			$record['status']          = 'active';
		}

		return $record;
	}

	/**
	 * Returns the settings option values.
	 *
	 * @return array<string, mixed>
	 */
	private function get_settings() {
		return wp_parse_args(
			(array) get_option( Kemetale_Booking_System_Database::OPTION_SETTINGS, array() ),
			kbs_get_default_settings()
		);
	}

	/**
	 * Returns the settings form record.
	 *
	 * @return array<string, mixed>
	 */
	private function get_settings_record() {
		if ( 'settings' === $this->sticky_module && ! empty( $this->sticky_values ) ) {
			return wp_parse_args( $this->sticky_values, kbs_get_default_settings() );
		}

		return $this->get_settings();
	}

	/**
	 * Returns a single record for a module.
	 *
	 * @param string $module_key Module key.
	 * @param int    $record_id Record ID.
	 *
	 * @return array<string, mixed>|null
	 */
	private function get_record_by_id( $module_key, $record_id ) {
		$modules = $this->get_modules();

		if ( empty( $record_id ) || empty( $modules[ $module_key ]['single_callback'] ) ) {
			return $this->get_default_record( $module_key );
		}

		$callback = $modules[ $module_key ]['single_callback'];
		$record   = $this->repository->$callback( $record_id );

		if ( empty( $record ) ) {
			return null;
		}

		return array_merge( $this->get_default_record( $module_key ), $record );
	}

	/**
	 * Returns the drawer panel state for a module.
	 *
	 * @param string               $module_key Module key.
	 * @param array<string, mixed> $record Current record.
	 *
	 * @return array<string, mixed>
	 */
	/**
	 * Returns the drawer panel state for a module.
	 *
	 * @param string               $module_key Module key.
	 * @param array<string, mixed> $record Current record.
	 *
	 * @return array<string, mixed>
	 */
	private function get_panel_state($module_key, $record)
	{
		$modules = $this->get_modules();
		$module = $modules[$module_key];

		$is_open = false;
		$is_edit_mode = 'settings' === $module_key;

		/*
		 * Important:
		 * Drawer should NOT open automatically from URL during normal JS flow.
		 * It only opens automatically after validation errors using sticky state.
		 */
		if ($this->sticky_module === $module_key) {
			$is_open = true;
			$is_edit_mode = !empty($this->sticky_record_id) || 'settings' === $module_key;
		}

		return array(
			'is_open' => $is_open,
			'is_edit_mode' => $is_edit_mode,
			'title' => $this->get_panel_title($module, $is_edit_mode),
			'submit_label' => $this->get_panel_submit_label($module, $is_edit_mode),
		);
	}

	/**
	 * Returns the panel title for a module.
	 *
	 * @param array<string, mixed> $module Module configuration.
	 * @param bool                 $is_edit_mode Whether edit mode is active.
	 *
	 * @return string
	 */
	private function get_panel_title( $module, $is_edit_mode ) {
		if ( 'settings' === $module['key'] ) {
			return __( 'Edit Settings', 'kemetale-booking-system' );
		}

		return $is_edit_mode
			? sprintf( __( 'Edit %s', 'kemetale-booking-system' ), $module['singular_label'] )
			: sprintf( __( 'Add New %s', 'kemetale-booking-system' ), $module['singular_label'] );
	}

	/**
	 * Returns the panel submit label for a module.
	 *
	 * @param array<string, mixed> $module Module configuration.
	 * @param bool                 $is_edit_mode Whether edit mode is active.
	 *
	 * @return string
	 */
	private function get_panel_submit_label( $module, $is_edit_mode ) {
		if ( 'settings' === $module['key'] ) {
			return __( 'Save Settings', 'kemetale-booking-system' );
		}

		return $is_edit_mode ? __( 'Update Record', 'kemetale-booking-system' ) : __( 'Create Record', 'kemetale-booking-system' );
	}

	/**
	 * Returns grouped form sections for a module.
	 *
	 * @param string               $module_key Module key.
	 * @param array<string, mixed> $module Module configuration.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function get_form_sections( $module_key, $module ) {
		$sections = array();

		switch ( $module_key ) {
			case 'boats':
				$sections = array(
					array(
						'title'       => __( 'Identity', 'kemetale-booking-system' ),
						'description' => __( 'Core naming and slug fields for the boat record.', 'kemetale-booking-system' ),
						'fields'      => array( 'boat_name', 'boat_slug' ),
					),
					array(
						'title'       => __( 'Capacity And Status', 'kemetale-booking-system' ),
						'description' => __( 'Controls full-charter limits and whether the boat should stay active for planning.', 'kemetale-booking-system' ),
						'fields'      => array( 'max_charter_capacity', 'status' ),
					),
				);
				break;
			case 'rooms':
				$sections = array(
					array(
						'title'       => __( 'Assignment', 'kemetale-booking-system' ),
						'description' => __( 'Attach the room to the correct boat before setting room details.', 'kemetale-booking-system' ),
						'fields'      => array( 'boat_id' ),
					),
					array(
						'title'       => __( 'Room Details', 'kemetale-booking-system' ),
						'description' => __( 'Use the room type, label, and short code that match the client workbook.', 'kemetale-booking-system' ),
						'fields'      => array( 'room_group', 'room_name', 'room_code' ),
					),
					array(
						'title'       => __( 'Inventory Controls', 'kemetale-booking-system' ),
						'description' => __( 'Set occupancy, sort order, and whether this room should remain operationally active.', 'kemetale-booking-system' ),
						'fields'      => array( 'max_occupancy', 'sort_order', 'status' ),
					),
				);
				break;
			case 'routes':
				$sections = array(
					array(
						'title'       => __( 'Route Identity', 'kemetale-booking-system' ),
						'description' => __( 'Name and code the reusable route pair the client wants to plan against.', 'kemetale-booking-system' ),
						'fields'      => array( 'route_name', 'route_code' ),
					),
					array(
						'title'       => __( 'Movement', 'kemetale-booking-system' ),
						'description' => __( 'Define the cities and the client-facing transit note for this route.', 'kemetale-booking-system' ),
						'fields'      => array( 'origin', 'destination', 'transit_time' ),
					),
					array(
						'title'       => __( 'Operational Status', 'kemetale-booking-system' ),
						'description' => __( 'Pause a route without deleting it when it should be preserved but not planned against.', 'kemetale-booking-system' ),
						'fields'      => array( 'status' ),
					),
				);
				break;
			case 'trips':
				$sections = array(
					array(
						'title'       => __( 'Trip Setup', 'kemetale-booking-system' ),
						'description' => __( 'Define the boat, route, and trip type so the calendar reflects the right business meaning.', 'kemetale-booking-system' ),
						'fields'      => array( 'trip_name', 'boat_id', 'route_id', 'trip_type' ),
					),
					array(
						'title'       => __( 'Dates And Capacity', 'kemetale-booking-system' ),
						'description' => __( 'Set the travel window plus total and remaining capacity for planning purposes.', 'kemetale-booking-system' ),
						'fields'      => array( 'start_date', 'end_date', 'max_capacity', 'available_capacity', 'status' ),
					),
					array(
						'title'       => __( 'Internal Notes', 'kemetale-booking-system' ),
						'description' => __( 'Use this area for charter context, sales notes, or exceptions the client team should remember.', 'kemetale-booking-system' ),
						'fields'      => array( 'notes' ),
					),
				);
				break;
			case 'partners':
				$sections = array(
					array(
						'title'       => __( 'Partner Identity', 'kemetale-booking-system' ),
						'description' => __( 'Capture the partner relationship details the client will recognize later.', 'kemetale-booking-system' ),
						'fields'      => array( 'partner_name', 'partner_code', 'partner_type', 'contact_email' ),
					),
					array(
						'title'       => __( 'Commercial Terms', 'kemetale-booking-system' ),
						'description' => __( 'Define the discount model and status that should apply to this partner channel.', 'kemetale-booking-system' ),
						'fields'      => array( 'discount_type', 'discount_value', 'status' ),
					),
				);
				break;
			case 'pricing-rules':
				$sections = array(
					array(
						'title'       => __( 'Rule Identity', 'kemetale-booking-system' ),
						'description' => __( 'Start with a clear internal name so the client can quickly recognize the rule.', 'kemetale-booking-system' ),
						'fields'      => array( 'rule_name', 'price_type' ),
					),
					array(
						'title'       => __( 'Rule Scope', 'kemetale-booking-system' ),
						'description' => __( 'Choose where the rule applies: boat-wide, room-specific, route-specific, or a combination.', 'kemetale-booking-system' ),
						'fields'      => array( 'boat_id', 'room_id', 'route_id' ),
					),
					array(
						'title'       => __( 'Pricing Values', 'kemetale-booking-system' ),
						'description' => __( 'Capture the base amount, nightly amount, and active status for this rule.', 'kemetale-booking-system' ),
						'fields'      => array( 'base_price', 'per_night_price', 'status' ),
					),
				);
				break;
			case 'settings':
				$sections = array(
					array(
						'title'       => __( 'Branding', 'kemetale-booking-system' ),
						'description' => __( 'These fields shape the admin identity and future customer-facing messaging.', 'kemetale-booking-system' ),
						'fields'      => array( 'brand_headline', 'support_email', 'primary_cta' ),
					),
					array(
						'title'       => __( 'Booking Controls', 'kemetale-booking-system' ),
						'description' => __( 'Set the operational defaults for approval windows and minimum trip duration.', 'kemetale-booking-system' ),
						'fields'      => array( 'booking_link_expiry_hours', 'minimum_nights' ),
					),
					array(
						'title'       => __( 'Payment Stages', 'kemetale-booking-system' ),
						'description' => __( 'Define the staged-payment percentages the client team wants to work with.', 'kemetale-booking-system' ),
						'fields'      => array( 'default_deposit_percentage', 'final_payment_percentage' ),
					),
				);
				break;
		}

		if ( empty( $sections ) ) {
			$sections[] = array(
				'title'       => __( 'Details', 'kemetale-booking-system' ),
				'description' => '',
				'fields'      => array_keys( $module['fields'] ),
			);
		}

		return $sections;
	}

	/**
	 * Returns status filter options for a module table.
	 *
	 * @param array<string, mixed> $module Module configuration.
	 *
	 * @return array<string, string>
	 */
	private function get_module_status_filter_options( $module ) {
		if ( ! empty( $module['fields']['status']['options'] ) ) {
			return $module['fields']['status']['options'];
		}

		if ( 'gap-requests' === $module['key'] ) {
			return array(
				'new'      => __( 'New', 'kemetale-booking-system' ),
				'pending'  => __( 'Pending', 'kemetale-booking-system' ),
				'approved' => __( 'Approved', 'kemetale-booking-system' ),
				'rejected' => __( 'Rejected', 'kemetale-booking-system' ),
			);
		}

		return array();
	}

	/**
	 * Returns a plain-text search string for a row.
	 *
	 * @param array<string, mixed> $row Row values.
	 *
	 * @return string
	 */
	private function get_row_search_value( $row ) {
		$parts = array();

		foreach ( $row as $key => $value ) {
			if ( 'id' === $key || is_array( $value ) || is_object( $value ) ) {
				continue;
			}

			$parts[] = wp_strip_all_tags( (string) $value );
		}

		return strtolower( implode( ' ', array_filter( $parts ) ) );
	}

	/**
	 * Returns field options.
	 *
	 * @param array<string, mixed> $field Field config.
	 *
	 * @return array<string|int, string>
	 */
	private function get_field_options( $field ) {
		if ( ! empty( $field['options'] ) ) {
			return $field['options'];
		}

		if ( ! empty( $field['options_callback'] ) ) {
			$callback = $field['options_callback'];

			return $this->repository->$callback();
		}

		return array();
	}

	/**
	 * Sanitizes input for a module.
	 *
	 * @param string                 $module_key Module key.
	 * @param array<string, mixed>   $source Raw request data.
	 *
	 * @return array<string, mixed>
	 */
	private function sanitize_module_input( $module_key, $source ) {
		$modules = $this->get_modules();
		$data    = array();

		if ( empty( $modules[ $module_key ]['fields'] ) ) {
			return $data;
		}

		foreach ( $modules[ $module_key ]['fields'] as $field_key => $field ) {
			$raw_value          = isset( $source[ $field_key ] ) ? wp_unslash( $source[ $field_key ] ) : '';
			$data[ $field_key ] = $this->sanitize_field_value( $field, $raw_value );
		}

		if ( 'boats' === $module_key && empty( $data['boat_slug'] ) && ! empty( $data['boat_name'] ) ) {
			$data['boat_slug'] = sanitize_title( $data['boat_name'] );
		}

		if ( 'trips' === $module_key && 'confirmed_charter' === $data['trip_type'] && empty( $data['available_capacity'] ) ) {
			$data['available_capacity'] = 0;
		}

		if ( 'trips' === $module_key && 'open_gap' === $data['trip_type'] && empty( $data['available_capacity'] ) && ! empty( $data['max_capacity'] ) ) {
			$data['available_capacity'] = $data['max_capacity'];
		}

		if ( 'partners' === $module_key && 'none' === $data['discount_type'] ) {
			$data['discount_value'] = 0;
		}

		return $data;
	}

	/**
	 * Sanitizes one field.
	 *
	 * @param array<string, mixed> $field Field config.
	 * @param mixed                $raw_value Raw value.
	 *
	 * @return mixed
	 */
	private function sanitize_field_value( $field, $raw_value ) {
		switch ( $field['sanitize'] ) {
			case 'email':
				return sanitize_email( (string) $raw_value );
			case 'absint':
				return absint( $raw_value );
			case 'float':
				return is_numeric( $raw_value ) ? (float) $raw_value : 0;
			case 'slug':
				return sanitize_title( (string) $raw_value );
			case 'date':
				return preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $raw_value ) ? (string) $raw_value : '';
			case 'select':
				return sanitize_key( (string) $raw_value );
			case 'textarea':
				return sanitize_textarea_field( (string) $raw_value );
			default:
				return sanitize_text_field( (string) $raw_value );
		}
	}

	/**
	 * Validates sanitized module data.
	 *
	 * @param string               $module_key Module key.
	 * @param array<string, mixed> $data Sanitized data.
	 *
	 * @return true|WP_Error
	 */
	private function validate_module_input( $module_key, $data ) {
		$modules = $this->get_modules();
		$module  = $modules[ $module_key ];

		foreach ( $module['fields'] as $field_key => $field ) {
			$value = isset( $data[ $field_key ] ) ? $data[ $field_key ] : '';

			if ( ! empty( $field['required'] ) && ( '' === $value || null === $value ) ) {
				return new WP_Error( 'kbs_required', sprintf( __( '%s is required.', 'kemetale-booking-system' ), $field['label'] ) );
			}

			if ( 'select' === $field['type'] && ! $this->is_valid_select_value( $field, $value ) ) {
				return new WP_Error( 'kbs_invalid_selection', sprintf( __( 'Choose a valid value for %s.', 'kemetale-booking-system' ), $field['label'] ) );
			}

			if ( isset( $field['min'] ) && '' !== $value && is_numeric( $value ) && (float) $value < (float) $field['min'] ) {
				return new WP_Error( 'kbs_minimum', sprintf( __( '%s must be at least %s.', 'kemetale-booking-system' ), $field['label'], $field['min'] ) );
			}

			if ( isset( $field['max'] ) && '' !== $value && is_numeric( $value ) && (float) $value > (float) $field['max'] ) {
				return new WP_Error( 'kbs_maximum', sprintf( __( '%s must be no more than %s.', 'kemetale-booking-system' ), $field['label'], $field['max'] ) );
			}
		}

		if ( 'settings' === $module_key ) {
			if ( $data['default_deposit_percentage'] < 0 || $data['default_deposit_percentage'] > 100 || $data['final_payment_percentage'] < 0 || $data['final_payment_percentage'] > 100 ) {
				return new WP_Error( 'kbs_settings_percent', __( 'Deposit and final payment percentages must be between 0 and 100.', 'kemetale-booking-system' ) );
			}

			if ( round( (float) $data['default_deposit_percentage'] + (float) $data['final_payment_percentage'], 2 ) > 100 ) {
				return new WP_Error( 'kbs_settings_total', __( 'Deposit and final payment percentages should not exceed 100 in total.', 'kemetale-booking-system' ) );
			}

			return true;
		}

		if ( 'trips' === $module_key ) {
			if ( $data['end_date'] < $data['start_date'] ) {
				return new WP_Error( 'kbs_trip_dates', __( 'Trip end date must be on or after the start date.', 'kemetale-booking-system' ) );
			}

			if ( $data['available_capacity'] > $data['max_capacity'] ) {
				return new WP_Error( 'kbs_trip_capacity', __( 'Available capacity cannot be greater than max capacity.', 'kemetale-booking-system' ) );
			}

			return true;
		}

		if ( 'partners' === $module_key && 'none' !== $data['discount_type'] && $data['discount_value'] <= 0 ) {
			return new WP_Error( 'kbs_partner_discount', __( 'Enter a discount value greater than zero when a discount type is selected.', 'kemetale-booking-system' ) );
		}

		if ( 'pricing-rules' === $module_key && empty( $data['boat_id'] ) && empty( $data['room_id'] ) && empty( $data['route_id'] ) ) {
			return new WP_Error( 'kbs_pricing_scope', __( 'Choose at least one scope: boat, room, or route.', 'kemetale-booking-system' ) );
		}

		return true;
	}

	/**
	 * Returns whether a select field value belongs to its allowed options.
	 *
	 * @param array<string, mixed> $field Field configuration.
	 * @param mixed                $value Submitted value.
	 *
	 * @return bool
	 */
	private function is_valid_select_value( $field, $value ) {
		if ( '' === $value || null === $value ) {
			return ! empty( $field['allow_empty'] ) || empty( $field['required'] );
		}

		$options = $this->get_field_options( $field );

		foreach ( array_keys( $options ) as $option_key ) {
			if ( (string) $option_key === (string) $value ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns trip inventory summary cards.
	 *
	 * @return array<int, array<string, string|int>>
	 */
	private function get_trip_inventory_summary() {
		$trips   = $this->repository->get_trips();
		$summary = array(
			'cabin_trip'        => 0,
			'confirmed_charter' => 0,
			'open_gap'          => 0,
		);

		foreach ( $trips as $trip ) {
			if ( isset( $summary[ $trip['trip_type'] ] ) ) {
				$summary[ $trip['trip_type'] ]++;
			}
		}

		return array(
			array(
				'label' => __( 'Cabin Trips', 'kemetale-booking-system' ),
				'value' => $summary['cabin_trip'],
				'class' => 'is-cabin',
			),
			array(
				'label' => __( 'Confirmed Charters', 'kemetale-booking-system' ),
				'value' => $summary['confirmed_charter'],
				'class' => 'is-charter',
			),
			array(
				'label' => __( 'Open Gaps', 'kemetale-booking-system' ),
				'value' => $summary['open_gap'],
				'class' => 'is-gap',
			),
		);
	}

	/**
	 * Builds calendar months from trip rows.
	 *
	 * @param array<int, array<string, mixed>> $trips Trips.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function build_calendar_months( $trips ) {
		if ( empty( $trips ) ) {
			return array();
		}

		$month_starts = array();

		foreach ( $trips as $trip ) {
			try {
				$cursor     = new DateTimeImmutable( $trip['start_date'] );
				$last_month = ( new DateTimeImmutable( $trip['end_date'] ) )->modify( 'first day of this month' );
				$cursor     = $cursor->modify( 'first day of this month' );
			} catch ( Exception $exception ) {
				continue;
			}

			while ( $cursor <= $last_month ) {
				$month_starts[ $cursor->format( 'Y-m' ) ] = $cursor;
				$cursor                                   = $cursor->modify( '+1 month' );
			}
		}

		ksort( $month_starts );

		$months = array();

		foreach ( $month_starts as $month_start ) {
			$months[] = $this->build_calendar_month( $month_start, $trips );
		}

		return $months;
	}

	/**
	 * Builds one calendar month.
	 *
	 * @param DateTimeImmutable                $month_start Month start.
	 * @param array<int, array<string, mixed>> $trips Trips.
	 *
	 * @return array<string, mixed>
	 */
	private function build_calendar_month( DateTimeImmutable $month_start, $trips ) {
		$month_end    = $month_start->modify( 'last day of this month' );
		$month_offset = (int) $month_start->format( 'N' ) - 1;
		$end_offset   = 7 - (int) $month_end->format( 'N' );
		$grid_start   = $month_start->modify( '-' . $month_offset . ' days' );
		$grid_end     = $month_end->modify( '+' . $end_offset . ' days' );
		$today        = current_datetime()->format( 'Y-m-d' );
		$days         = array();
		$cursor       = $grid_start;

		while ( $cursor <= $grid_end ) {
			$day_key = $cursor->format( 'Y-m-d' );
			$badges  = array();

			foreach ( $trips as $trip ) {
				if ( $day_key < $trip['start_date'] || $day_key > $trip['end_date'] ) {
					continue;
				}

				$badges[] = array(
					'label' => $trip['trip_type_label'],
					'class' => $trip['trip_type_class'],
					'title' => $trip['trip_name'],
				);
			}

			$days[] = array(
				'day_number'       => $cursor->format( 'j' ),
				'is_current_month' => $cursor->format( 'm' ) === $month_start->format( 'm' ),
				'is_today'         => $today === $day_key,
				'badges'           => array_slice( $badges, 0, 2 ),
				'more_count'       => max( 0, count( $badges ) - 2 ),
			);

			$cursor = $cursor->modify( '+1 day' );
		}

		return array(
			'label' => wp_date( 'F Y', $month_start->getTimestamp() ),
			'days'  => $days,
		);
	}

	/**
	 * Returns persistent and in-request notices.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function get_notices() {
		$notices = $this->request_notices;
		$key     = $this->get_notice_key();
		$saved   = get_transient( $key );

		if ( ! empty( $saved ) && is_array( $saved ) ) {
			$notices = array_merge( $notices, $saved );
			delete_transient( $key );
		}

		return $notices;
	}

	/**
	 * Adds an in-request notice.
	 *
	 * @param string $type Notice type.
	 * @param string $message Notice message.
	 *
	 * @return void
	 */
	private function add_request_notice( $type, $message ) {
		$this->request_notices[] = array(
			'type'    => $type,
			'message' => $message,
		);
	}

	/**
	 * Persists a notice for the next request.
	 *
	 * @param string $type Notice type.
	 * @param string $message Notice message.
	 *
	 * @return void
	 */
	private function persist_notice( $type, $message ) {
		set_transient(
			$this->get_notice_key(),
			array(
				array(
					'type'    => $type,
					'message' => $message,
				),
			),
			30
		);
	}

	/**
	 * Returns the notice transient key.
	 *
	 * @return string
	 */
	private function get_notice_key() {
		return 'kbs_admin_notice_' . get_current_user_id();
	}

	/**
	 * Redirects to a module page.
	 *
	 * @param string $module_key Module key.
	 *
	 * @return void
	 */
	private function redirect_to_module( $module_key ) {
		wp_safe_redirect( $this->get_module_url( $module_key ) );
		exit;
	}

	/**
	 * Returns whether the current request targets a plugin admin page.
	 *
	 * @return bool
	 */
	private function is_plugin_admin_request() {
		$page    = $this->get_current_page_slug();
		$modules = $this->get_modules();

		if ( $this->plugin_name === $page ) {
			return true;
		}

		foreach ( $modules as $module ) {
			if ( $module['page_slug'] === $page ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Confirms the current admin screen belongs to the plugin.
	 *
	 * @param string $hook_suffix Current admin hook.
	 *
	 * @return bool
	 */
	private function is_plugin_admin_screen( $hook_suffix ) {
		return false !== strpos( (string) $hook_suffix, $this->plugin_name );
	}
}
<?php
/**
 * Public-facing functionality.
 *
 * @package Kemetale_Booking_System
 */

if ( ! defined( 'WPINC' ) ) {
	exit;
}

/**
 * Handles shortcode registration, assets, and public inquiry actions.
 */
class Kemetale_Booking_System_Public {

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
	 * Initializes the public class.
	 *
	 * @param string $plugin_name Plugin slug.
	 * @param string $version Plugin version.
	 */
	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
	}

	/**
	 * Registers frontend style and script handles.
	 *
	 * @return void
	 */
	public function register_assets() {
		wp_register_style(
			$this->plugin_name . '-public',
			KBS_PLUGIN_URL . 'public/css/kemetale-booking-system-public.css',
			array(),
			time(),
			'all'
		);

		wp_register_script(
			$this->plugin_name . '-public',
			KBS_PLUGIN_URL . 'public/js/kemetale-booking-system-public.js',
			array(),
			time(),
			true
		);
	}

	/**
	 * Registers public shortcodes.
	 *
	 * @return void
	 */
	public function register_shortcodes() {
		add_shortcode( 'kemetale_booking_system', array( $this, 'render_booking_shortcode' ) );
	}

	/**
	 * Renders the booking availability shortcode.
	 *
	 * @param array<string, string> $atts Shortcode attributes.
	 *
	 * @return string
	 */
	public function render_booking_shortcode( $atts = array() ) {
		wp_enqueue_style( $this->plugin_name . '-public' );
		wp_enqueue_script( $this->plugin_name . '-public' );

		$settings      = wp_parse_args( (array) get_option( Kemetale_Booking_System_Database::OPTION_SETTINGS, array() ), kbs_get_default_settings() );
		$atts          = shortcode_atts(
			array(
				'title' => __( 'Explore Kemet Availability', 'kemetale-booking-system' ),
			),
			$atts,
			'kemetale_booking_system'
		);
		$availability  = $this->get_availability_data();
		$routes        = $this->get_active_routes();
		$rooms         = $this->get_active_rooms();
		$pricing_rules = $this->get_public_pricing_rules();
		$partners      = $this->get_public_partners();
		$minimum_nights = max( 1, (int) $settings['minimum_nights'] );

		wp_localize_script(
			$this->plugin_name . '-public',
			'kbsPublic',
			array(
				'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
				'nonce'         => wp_create_nonce( 'kbs_public_gap_request' ),
				'minimumNights' => $minimum_nights,
				'messages'      => array(
					'chooseOpenGap' => __( 'Please choose an Open Gap or Cabin Trip to submit an inquiry.', 'kemetale-booking-system' ),
					'minNights'     => sprintf( __( 'Minimum trip duration is %d nights.', 'kemetale-booking-system' ), $minimum_nights ),
					'withinGap'     => __( 'Selected dates must stay within the Open Gap window.', 'kemetale-booking-system' ),
					'required'      => __( 'Please complete all required fields.', 'kemetale-booking-system' ),
					'submitting'    => __( 'Submitting...', 'kemetale-booking-system' ),
					'success'       => __( 'Request submitted. The Kemetale team can now review it in Gap Requests.', 'kemetale-booking-system' ),
					'error'         => __( 'Request could not be submitted. Please check the form and try again.', 'kemetale-booking-system' ),
				),
			)
		);

		ob_start();
		require KBS_PLUGIN_DIR . 'public/partials/kemetale-booking-system-shortcode.php';

		return (string) ob_get_clean();
	}

	/**
	 * Handles frontend gap inquiry submissions.
	 *
	 * @return void
	 */
	public function ajax_submit_gap_request() {
		check_ajax_referer( 'kbs_public_gap_request', 'nonce' );

		$trip_id         = isset( $_POST['trip_id'] ) ? absint( wp_unslash( $_POST['trip_id'] ) ) : 0;
		$route_id        = isset( $_POST['route_id'] ) ? absint( wp_unslash( $_POST['route_id'] ) ) : 0;
		$request_type    = isset( $_POST['request_type'] ) ? sanitize_key( wp_unslash( $_POST['request_type'] ) ) : '';
		$start_date      = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
		$duration_nights = isset( $_POST['duration_nights'] ) ? absint( wp_unslash( $_POST['duration_nights'] ) ) : 0;
		$guest_count     = isset( $_POST['guest_count'] ) ? absint( wp_unslash( $_POST['guest_count'] ) ) : 1;
		$customer_name   = isset( $_POST['customer_name'] ) ? sanitize_text_field( wp_unslash( $_POST['customer_name'] ) ) : '';
		$customer_email  = isset( $_POST['customer_email'] ) ? sanitize_email( wp_unslash( $_POST['customer_email'] ) ) : '';
		$partner_code    = isset( $_POST['partner_code'] ) ? sanitize_text_field( wp_unslash( $_POST['partner_code'] ) ) : '';
		$notes           = isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '';
		$selected_rooms  = $this->sanitize_selected_rooms( isset( $_POST['selected_rooms'] ) ? wp_unslash( $_POST['selected_rooms'] ) : '' );
		$minimum_nights  = max( 1, (int) wp_parse_args( (array) get_option( Kemetale_Booking_System_Database::OPTION_SETTINGS, array() ), kbs_get_default_settings() )['minimum_nights'] );

		if ( empty( $trip_id ) || empty( $route_id ) || empty( $customer_name ) || empty( $customer_email ) || ! is_email( $customer_email ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Please complete name, email, gap, and route fields.', 'kemetale-booking-system' ),
				),
				400
			);
		}

		if ( ! in_array( $request_type, array( 'charter', 'cabin_waitlist' ), true ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Choose a valid request type.', 'kemetale-booking-system' ),
				),
				400
			);
		}

		if ( 'cabin_waitlist' === $request_type && empty( $selected_rooms ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Choose at least one room for a cabin/waitlist request.', 'kemetale-booking-system' ),
				),
				400
			);
		}

		if ( 'cabin_waitlist' === $request_type ) {
			$guest_count = $this->get_selected_room_guest_total( $selected_rooms );

			if ( $guest_count <= 0 ) {
				wp_send_json_error(
					array(
						'message' => __( 'Selected room guest total must be greater than zero.', 'kemetale-booking-system' ),
					),
					400
				);
			}
		}

		$trip = $this->get_trip_for_public_request( $trip_id );

		if ( empty( $trip ) || ! in_array( $trip['trip_type'], array( 'open_gap', 'cabin_trip' ), true ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'This inquiry can only be submitted for an active Open Gap or Cabin Trip.', 'kemetale-booking-system' ),
				),
				400
			);
		}

		if ( 'cabin_trip' === $trip['trip_type'] && 'cabin_waitlist' !== $request_type ) {
			wp_send_json_error(
				array(
					'message' => __( 'Scheduled cabin trips only accept cabin/waitlist requests.', 'kemetale-booking-system' ),
				),
				400
			);
		}

		if ( 'cabin_waitlist' === $request_type ) {
			$room_capacity_check = $this->validate_selected_room_capacity( (int) $trip['boat_id'], $selected_rooms );
			if ( is_wp_error( $room_capacity_check ) ) {
				wp_send_json_error( array( 'message' => $room_capacity_check->get_error_message() ), 400 );
			}
		}

		if ( $guest_count > max( 1, (int) $trip['available_capacity'] ) ) {
			wp_send_json_error(
				array(
					'message' => sprintf( __( 'Guest count cannot exceed the available capacity of %d guest(s).', 'kemetale-booking-system' ), max( 1, (int) $trip['available_capacity'] ) ),
				),
				400
			);
		}

		if ( 'open_gap' === $trip['trip_type'] && $duration_nights < $minimum_nights ) {
			wp_send_json_error(
				array(
					'message' => sprintf( __( 'Minimum trip duration is %d nights.', 'kemetale-booking-system' ), $minimum_nights ),
				),
				400
			);
		}

		if ( $duration_nights < 1 ) {
			wp_send_json_error(
				array(
					'message' => __( 'Choose a valid trip duration.', 'kemetale-booking-system' ),
				),
				400
			);
		}

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start_date ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Choose a valid start date.', 'kemetale-booking-system' ),
				),
				400
			);
		}

		try {
			$start = new DateTimeImmutable( $start_date );
			$end   = $start->modify( '+' . $duration_nights . ' days' );
			$gap_start = new DateTimeImmutable( $trip['start_date'] );
			$gap_end   = new DateTimeImmutable( $trip['end_date'] );
		} catch ( Exception $exception ) {
			wp_send_json_error(
				array(
					'message' => __( 'Date selection could not be validated.', 'kemetale-booking-system' ),
				),
				400
			);
		}

		$today = current_datetime()->setTime( 0, 0, 0 );

		if ( $start < $today ) {
			wp_send_json_error(
				array(
					'message' => __( 'Past dates are not available for new inquiries.', 'kemetale-booking-system' ),
				),
				400
			);
		}

		if ( $gap_end < $today || $start < $gap_start || $end > $gap_end ) {
			wp_send_json_error(
				array(
					'message' => 'open_gap' === $trip['trip_type']
						? __( 'Selected dates must stay within an active future Open Gap window.', 'kemetale-booking-system' )
						: __( 'Selected dates must stay within the scheduled Cabin Trip window.', 'kemetale-booking-system' ),
				),
				400
			);
		}

		if ( $this->date_range_has_confirmed_booking( (int) $trip['boat_id'], $start_date, $end->format( 'Y-m-d' ), $trip_id ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'This gap/date range has already been booked or blocked. Please choose another available gap.', 'kemetale-booking-system' ),
				),
				400
			);
		}

		$partner        = null;
		$request_source = 'direct';
		$discount_type  = 'none';
		$discount_value = 0;

		if ( ! empty( $partner_code ) ) {
			$partner = $this->get_active_partner_by_code( $partner_code );

			if ( empty( $partner ) ) {
				wp_send_json_error(
					array(
						'message' => __( 'Partner code is not valid or is currently inactive.', 'kemetale-booking-system' ),
					),
					400
				);
			}

			$request_source = 'b2b';
			$partner_code    = $partner['partner_code'];
			$discount_type   = ! empty( $partner['discount_type'] ) ? $partner['discount_type'] : 'none';
			$discount_value  = isset( $partner['discount_value'] ) ? (float) $partner['discount_value'] : 0;
		}

		global $wpdb;
		$tables    = ( new Kemetale_Booking_System_Database( $wpdb ) )->get_table_names();
		$timestamp = current_time( 'mysql' );
		$selected_room_summary = $this->format_selected_rooms_for_notes( $selected_rooms );
		$price_estimate = $this->calculate_request_price_estimate(
			$trip,
			$route_id,
			$request_type,
			$duration_nights,
			max( 1, $guest_count ),
			$selected_rooms,
			$discount_type,
			$discount_value
		);

		$request_notes = sprintf(
			"Request type: %s\nTotal guests: %d\nSelected rooms:\n%s\nRequest source: %s\nPartner: %s\nPartner code: %s\nDiscount: %s\nPricing estimate:\n- Subtotal: %s\n- Discount: %s\n- Total: %s\nGuest notes: %s",
			'cabin_waitlist' === $request_type ? 'Cabin Trip / Waitlist' : 'Full Charter',
			max( 1, $guest_count ),
			$selected_room_summary ? $selected_room_summary : '- Full boat / no room selection',
			'b2b' === $request_source ? 'B2B Partner' : 'Direct Guest',
			! empty( $partner['partner_name'] ) ? $partner['partner_name'] : 'N/A',
			$partner_code ? $partner_code : 'N/A',
			$this->format_partner_discount_label( $discount_type, $discount_value ),
			$this->format_money( $price_estimate['subtotal'] ),
			$this->format_money( $price_estimate['discount'] ),
			$this->format_money( $price_estimate['total'] ),
			$notes ? $notes : 'N/A'
		);

		$inserted = $wpdb->insert(
			$tables['gap_requests'],
			array(
				'trip_id'          => $trip_id,
				'route_id'         => $route_id,
				'partner_id'       => ! empty( $partner['id'] ) ? (int) $partner['id'] : null,
				'request_type'     => $request_type,
				'customer_name'    => $customer_name,
				'customer_email'   => $customer_email,
				'requested_date'   => $start_date,
				'start_date'       => $start_date,
				'end_date'         => $end->format( 'Y-m-d' ),
				'duration_nights'  => $duration_nights,
				'guest_count'      => max( 1, $guest_count ),
				'partner_code'     => $partner_code,
				'request_source'   => $request_source,
				'partner_discount_type' => $discount_type,
				'partner_discount_value' => $discount_value,
				'estimated_price'  => $price_estimate['total'],
				'estimated_subtotal' => $price_estimate['subtotal'],
				'estimated_discount' => $price_estimate['discount'],
				'estimated_total' => $price_estimate['total'],
				'final_price' => 0,
				'status'           => 'pending',
				'notes'            => $request_notes,
				'created_at'       => $timestamp,
				'updated_at'       => $timestamp,
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%f', '%f', '%f', '%f', '%f', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			wp_send_json_error(
				array(
					'message' => __( 'The request could not be saved. Please try again.', 'kemetale-booking-system' ),
				),
				500
			);
		}

		wp_send_json_success(
			array(
				'message'    => 'b2b' === $request_source
					? __( 'B2B request submitted successfully. The partner discount was captured for admin review.', 'kemetale-booking-system' )
					: __( 'Request submitted successfully. It is now pending admin review.', 'kemetale-booking-system' ),
				'request_id' => (int) $wpdb->insert_id,
				'source'     => $request_source,
				'estimate'   => $price_estimate,
			)
		);
	}

	/**
	 * Returns the total guests selected across room preferences.
	 *
	 * @param array<int,array<string,mixed>> $selected_rooms Selected rooms.
	 *
	 * @return int
	 */
	private function get_selected_room_guest_total( $selected_rooms ) {
		$total = 0;

		foreach ( $selected_rooms as $room ) {
			$total += isset( $room['guests'] ) ? absint( $room['guests'] ) : 0;
		}

		return $total;
	}

	/**
	 * Validates submitted room guest counts against active room capacity.
	 *
	 * @param int $boat_id Boat ID.
	 * @param array<int,array<string,mixed>> $selected_rooms Selected rooms.
	 *
	 * @return true|WP_Error
	 */
	private function validate_selected_room_capacity( $boat_id, $selected_rooms ) {
		if ( empty( $selected_rooms ) ) {
			return true;
		}

		global $wpdb;
		$tables = ( new Kemetale_Booking_System_Database( $wpdb ) )->get_table_names();
		$table  = $tables['rooms'];

		foreach ( $selected_rooms as $room ) {
			$room_id = isset( $room['room_id'] ) ? absint( $room['room_id'] ) : 0;
			$guests  = isset( $room['guests'] ) ? absint( $room['guests'] ) : 0;

			if ( $room_id <= 0 || $guests <= 0 ) {
				return new WP_Error( 'kbs_room_invalid', __( 'Selected room guest count is invalid.', 'kemetale-booking-system' ) );
			}

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name generated by plugin.
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT room_code, room_name, max_occupancy FROM {$table} WHERE id = %d AND boat_id = %d AND (status = 'active' OR is_active = 1) LIMIT 1",
					$room_id,
					$boat_id
				),
				ARRAY_A
			);

			if ( empty( $row ) ) {
				return new WP_Error( 'kbs_room_not_found', __( 'One of the selected rooms is not available for this boat.', 'kemetale-booking-system' ) );
			}

			$max_occupancy = max( 1, (int) $row['max_occupancy'] );
			if ( $guests > $max_occupancy ) {
				$label = trim( (string) $row['room_code'] . ' ' . (string) $row['room_name'] );
				return new WP_Error(
					'kbs_room_capacity',
					sprintf( __( '%1$s can host up to %2$d guest(s). Please adjust the room guest count.', 'kemetale-booking-system' ), $label ? $label : __( 'Selected room', 'kemetale-booking-system' ), $max_occupancy )
				);
			}
		}

		return true;
	}


	/**
	 * Calculates a simple demo pricing estimate for a gap inquiry.
	 *
	 * @param array<string,mixed>              $trip Trip row.
	 * @param int                              $route_id Selected route ID.
	 * @param string                           $request_type Request type.
	 * @param int                              $duration_nights Duration in nights.
	 * @param int                              $guest_count Guest count.
	 * @param array<int,array<string,mixed>>   $selected_rooms Selected rooms.
	 * @param string                           $discount_type Discount type.
	 * @param float                            $discount_value Discount value.
	 *
	 * @return array<string,float|string>
	 */
	private function calculate_request_price_estimate( $trip, $route_id, $request_type, $duration_nights, $guest_count, $selected_rooms, $discount_type, $discount_value ) {
		$rules    = $this->get_matching_pricing_rules( (int) $trip['boat_id'], (int) $route_id );
		$rule     = ! empty( $rules ) ? $rules[0] : null;
		$nights   = max( 1, (int) $duration_nights );
		$guests   = max( 1, (int) $guest_count );
		$subtotal = 0;

		if ( $rule ) {
			$base      = isset( $rule['base_price'] ) ? (float) $rule['base_price'] : 0;
			$per_night = isset( $rule['per_night_price'] ) ? (float) $rule['per_night_price'] : 0;
			$subtotal  = $base + ( $per_night * $nights );
		}

		if ( 'cabin_waitlist' === $request_type ) {
			$room_count = max( 1, count( $selected_rooms ) );
			if ( $rule ) {
				$subtotal = ( (float) $rule['base_price'] * $room_count ) + ( (float) $rule['per_night_price'] * $nights * $room_count );
			} else {
				$subtotal = 450 * $nights * $room_count;
			}
		} elseif ( ! $rule ) {
			$subtotal = 4200 + ( 1250 * $nights );
		}

		$discount = 0;
		if ( 'percentage' === $discount_type && (float) $discount_value > 0 ) {
			$discount = $subtotal * ( (float) $discount_value / 100 );
		} elseif ( 'fixed' === $discount_type && (float) $discount_value > 0 ) {
			$discount = min( $subtotal, (float) $discount_value );
		}

		$total = max( 0, $subtotal - $discount );

		return array(
			'subtotal' => round( $subtotal, 2 ),
			'discount' => round( $discount, 2 ),
			'total'    => round( $total, 2 ),
			'currency' => 'USD',
		);
	}

	/**
	 * Returns matching active pricing rules for a boat/route scope.
	 *
	 * @param int $boat_id Boat ID.
	 * @param int $route_id Route ID.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function get_matching_pricing_rules( $boat_id, $route_id ) {
		global $wpdb;

		$tables = ( new Kemetale_Booking_System_Database( $wpdb ) )->get_table_names();
		$table  = $tables['pricing_rules'];

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name generated by plugin.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, rule_name, boat_id, room_id, route_id, price_type, base_price, per_night_price, currency, priority
				FROM {$table}
				WHERE (status = 'active' OR is_active = 1)
				AND (boat_id IS NULL OR boat_id = 0 OR boat_id = %d)
				AND (route_id IS NULL OR route_id = 0 OR route_id = %d)
				ORDER BY priority ASC, id ASC",
				$boat_id,
				$route_id
			),
			ARRAY_A
		);
	}

	/**
	 * Formats money for internal notes.
	 *
	 * @param float $amount Amount.
	 *
	 * @return string
	 */
	private function format_money( $amount ) {
		return '$' . number_format( (float) $amount, 2, '.', ',' );
	}


	/**
	 * Returns an active partner by submitted code.
	 *
	 * @param string $partner_code Submitted partner code.
	 *
	 * @return array<string,mixed>|null
	 */
	private function get_active_partner_by_code( $partner_code ) {
		global $wpdb;

		$partner_code = strtoupper( trim( (string) $partner_code ) );

		if ( '' === $partner_code ) {
			return null;
		}

		$tables = ( new Kemetale_Booking_System_Database( $wpdb ) )->get_table_names();
		$table  = $tables['partners'];

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name generated by plugin.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, partner_name, partner_code, discount_type, discount_value, status FROM {$table} WHERE UPPER(partner_code) = %s AND status = %s LIMIT 1",
				$partner_code,
				'active'
			),
			ARRAY_A
		);

		return ! empty( $row ) ? $row : null;
	}

	/**
	 * Formats a partner discount label for request notes.
	 *
	 * @param string $discount_type Partner discount type.
	 * @param float  $discount_value Partner discount value.
	 *
	 * @return string
	 */
	private function format_partner_discount_label( $discount_type, $discount_value ) {
		$discount_type  = sanitize_key( (string) $discount_type );
		$discount_value = (float) $discount_value;

		if ( 'percentage' === $discount_type && $discount_value > 0 ) {
			return rtrim( rtrim( number_format( $discount_value, 2, '.', '' ), '0' ), '.' ) . '%';
		}

		if ( 'fixed' === $discount_type && $discount_value > 0 ) {
			return '$' . number_format( $discount_value, 2, '.', '' );
		}

		return 'None';
	}

	/**
	 * Sanitizes the JSON room selection submitted by the frontend.
	 *
	 * @param string $raw_value JSON encoded selected room data.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function sanitize_selected_rooms( $raw_value ) {
		$decoded = json_decode( (string) $raw_value, true );

		if ( ! is_array( $decoded ) ) {
			return array();
		}

		$rooms = array();

		foreach ( $decoded as $room ) {
			if ( ! is_array( $room ) ) {
				continue;
			}

			$room_id = isset( $room['room_id'] ) ? absint( $room['room_id'] ) : 0;
			$guests  = isset( $room['guests'] ) ? absint( $room['guests'] ) : 0;

			if ( $room_id <= 0 || $guests <= 0 ) {
				continue;
			}

			$rooms[] = array(
				'room_id'   => $room_id,
				'room_code' => isset( $room['room_code'] ) ? sanitize_text_field( $room['room_code'] ) : '',
				'room_name' => isset( $room['room_name'] ) ? sanitize_text_field( $room['room_name'] ) : '',
				'guests'    => $guests,
			);
		}

		return $rooms;
	}

	/**
	 * Formats selected rooms for storing in the demo request notes.
	 *
	 * @param array<int, array<string, mixed>> $rooms Selected rooms.
	 *
	 * @return string
	 */
	private function format_selected_rooms_for_notes( $rooms ) {
		if ( empty( $rooms ) ) {
			return '';
		}

		$labels = array();

		foreach ( $rooms as $room ) {
			$label = trim( (string) $room['room_code'] . ' ' . (string) $room['room_name'] );
			$labels[] = sprintf(
				'- %s: %d guest%s',
				$label ? $label : sprintf( 'Room #%d', (int) $room['room_id'] ),
				(int) $room['guests'],
				1 === (int) $room['guests'] ? '' : 's'
			);
		}

		return implode( "\n", $labels );
	}

	/**
	 * Returns frontend availability data.
	 *
	 * @return array<string, mixed>
	 */
	private function get_availability_data() {
		global $wpdb;

		$tables       = ( new Kemetale_Booking_System_Database( $wpdb ) )->get_table_names();
		$trips_table  = $tables['trips'];
		$boats_table  = $tables['boats'];
		$routes_table = $tables['routes'];
		$stats        = array(
			'cabin_trip'        => 0,
			'confirmed_charter' => 0,
			'open_gap'          => 0,
		);

		$today_key = current_datetime()->format( 'Y-m-d' );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table names generated by plugin.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT trips.id, trips.boat_id, trips.route_id, trips.trip_name, trips.trip_type, trips.status, trips.start_date, trips.end_date,
					trips.max_capacity, trips.available_capacity, boats.boat_name, routes.route_name, routes.origin, routes.destination, routes.transit_time
				FROM {$trips_table} AS trips
				LEFT JOIN {$boats_table} AS boats ON boats.id = trips.boat_id
				LEFT JOIN {$routes_table} AS routes ON routes.id = trips.route_id
				WHERE trips.end_date >= %s
				AND trips.status NOT IN ('cancelled', 'inactive', 'closed', 'converted')
				ORDER BY trips.start_date ASC, trips.id ASC",
				$today_key
			),
			ARRAY_A
		);

		$items = array();

		foreach ( (array) $rows as $row ) {
			if ( 'open_gap' === $row['trip_type'] && $this->date_range_has_confirmed_booking( (int) $row['boat_id'], $row['start_date'], $row['end_date'], (int) $row['id'] ) ) {
				continue;
			}

			if ( isset( $stats[ $row['trip_type'] ] ) ) {
				$stats[ $row['trip_type'] ]++;
			}

			$items[] = array(
				'id'                 => (int) $row['id'],
				'boat_id'            => (int) $row['boat_id'],
				'route_id'           => (int) $row['route_id'],
				'title'              => $row['trip_name'],
				'trip_type'          => $row['trip_type'],
				'trip_type_label'    => $this->get_trip_type_label( $row['trip_type'] ),
				'status'             => $row['status'],
				'start_date'         => $row['start_date'],
				'end_date'           => $row['end_date'],
				'start_label'        => $this->format_date( $row['start_date'] ),
				'end_label'          => $this->format_date( $row['end_date'] ),
				'boat_name'          => $row['boat_name'],
				'route_name'         => $row['route_name'],
				'origin'             => $row['origin'],
				'destination'        => $row['destination'],
				'transit_time'       => $row['transit_time'],
				'max_capacity'       => (int) $row['max_capacity'],
				'available_capacity' => (int) $row['available_capacity'],
			);
		}

		return array(
			'trips' => $items,
			'stats' => $stats,
		);
	}



	/**
	 * Checks whether a date range is already blocked by a confirmed/scheduled booking for the same boat.
	 *
	 * Open Gap trips are ignored because they represent availability, not a booking.
	 *
	 * @param int    $boat_id Boat ID.
	 * @param string $start_date Start date in Y-m-d format.
	 * @param string $end_date End date in Y-m-d format.
	 * @param int    $exclude_trip_id Optional trip ID to exclude from the check.
	 *
	 * @return bool
	 */
	private function date_range_has_confirmed_booking( $boat_id, $start_date, $end_date, $exclude_trip_id = 0 ) {
		global $wpdb;

		$boat_id         = absint( $boat_id );
		$exclude_trip_id = absint( $exclude_trip_id );
		$start_date      = sanitize_text_field( (string) $start_date );
		$end_date        = sanitize_text_field( (string) $end_date );

		if ( empty( $boat_id ) || empty( $start_date ) || empty( $end_date ) ) {
			return false;
		}

		// Basic date format guard so the prepared query always receives expected values.
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start_date ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end_date ) ) {
			return false;
		}

		$tables = ( new Kemetale_Booking_System_Database( $wpdb ) )->get_table_names();

		if ( empty( $tables['trips'] ) ) {
			return false;
		}

		$trips_table = $tables['trips'];

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name generated by plugin.
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$trips_table}
				WHERE boat_id = %d
				AND id != %d
				AND trip_type != %s
				AND status IN ('scheduled', 'confirmed', 'approved')
				AND start_date <= %s
				AND end_date >= %s",
				$boat_id,
				$exclude_trip_id,
				'open_gap',
				$end_date,
				$start_date
			)
		);

		return $count > 0;
	}


	/**
	 * Returns active pricing rules for frontend estimate preview.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function get_public_pricing_rules() {
		global $wpdb;

		$tables = ( new Kemetale_Booking_System_Database( $wpdb ) )->get_table_names();
		$table  = $tables['pricing_rules'];

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name generated by plugin.
		$rows = $wpdb->get_results(
			"SELECT id, rule_name, boat_id, room_id, route_id, price_type, base_price, per_night_price, currency, priority
			FROM {$table}
			WHERE status = 'active' OR is_active = 1
			ORDER BY priority ASC, id ASC",
			ARRAY_A
		);

		$rules = array();
		foreach ( (array) $rows as $row ) {
			$rules[] = array(
				'id'              => (int) $row['id'],
				'rule_name'       => $row['rule_name'],
				'boat_id'         => ! empty( $row['boat_id'] ) ? (int) $row['boat_id'] : 0,
				'room_id'         => ! empty( $row['room_id'] ) ? (int) $row['room_id'] : 0,
				'route_id'        => ! empty( $row['route_id'] ) ? (int) $row['route_id'] : 0,
				'price_type'      => $row['price_type'],
				'base_price'      => (float) $row['base_price'],
				'per_night_price' => (float) $row['per_night_price'],
				'currency'        => ! empty( $row['currency'] ) ? $row['currency'] : 'USD',
				'priority'        => (int) $row['priority'],
			);
		}

		return $rules;
	}

	/**
	 * Returns active partners for frontend demo discount preview.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function get_public_partners() {
		global $wpdb;

		$tables = ( new Kemetale_Booking_System_Database( $wpdb ) )->get_table_names();
		$table  = $tables['partners'];

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name generated by plugin.
		$rows = $wpdb->get_results( "SELECT id, partner_name, partner_code, discount_type, discount_value FROM {$table} WHERE status = 'active' ORDER BY partner_name ASC", ARRAY_A );
		$partners = array();

		foreach ( (array) $rows as $row ) {
			$partners[] = array(
				'id'             => (int) $row['id'],
				'partner_name'   => $row['partner_name'],
				'partner_code'   => $row['partner_code'],
				'discount_type'  => $row['discount_type'],
				'discount_value' => (float) $row['discount_value'],
			);
		}

		return $partners;
	}


	/**
	 * Returns active rooms grouped-ready for the frontend room selector.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function get_active_rooms() {
		global $wpdb;

		$tables = ( new Kemetale_Booking_System_Database( $wpdb ) )->get_table_names();
		$rooms_table = $tables['rooms'];
		$boats_table = $tables['boats'];

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table names generated by plugin.
		$rows = $wpdb->get_results(
			"SELECT rooms.id, rooms.boat_id, rooms.room_name, rooms.room_code, rooms.room_group, rooms.max_occupancy, rooms.sort_order, boats.boat_name
			FROM {$rooms_table} AS rooms
			LEFT JOIN {$boats_table} AS boats ON boats.id = rooms.boat_id
			WHERE rooms.is_active = 1
			ORDER BY rooms.boat_id ASC, rooms.sort_order ASC, rooms.id ASC",
			ARRAY_A
		);

		$rooms = array();

		foreach ( (array) $rows as $row ) {
			$rooms[] = array(
				'id'            => (int) $row['id'],
				'boat_id'       => (int) $row['boat_id'],
				'boat_name'     => $row['boat_name'],
				'room_name'     => $row['room_name'],
				'room_code'     => $row['room_code'],
				'room_group'    => $row['room_group'],
				'max_occupancy' => (int) $row['max_occupancy'],
				'sort_order'    => (int) $row['sort_order'],
			);
		}

		return $rooms;
	}

	/**
	 * Returns active routes for the gap inquiry dropdown.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function get_active_routes() {
		global $wpdb;

		$tables = ( new Kemetale_Booking_System_Database( $wpdb ) )->get_table_names();
		$table  = $tables['routes'];

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name generated by plugin.
		$rows = $wpdb->get_results( "SELECT id, route_name, origin, destination, transit_time FROM {$table} WHERE status = 'active' OR is_active = 1 ORDER BY route_name ASC", ARRAY_A );
		$routes = array();

		foreach ( (array) $rows as $row ) {
			$routes[] = array(
				'id'           => (int) $row['id'],
				'route_name'   => $row['route_name'],
				'origin'       => $row['origin'],
				'destination'  => $row['destination'],
				'transit_time' => $row['transit_time'],
			);
		}

		return $routes;
	}

	/**
	 * Returns one trip for request validation.
	 *
	 * @param int $trip_id Trip ID.
	 *
	 * @return array<string, mixed>|null
	 */
	private function get_trip_for_public_request( $trip_id ) {
		global $wpdb;

		$tables = ( new Kemetale_Booking_System_Database( $wpdb ) )->get_table_names();
		$table  = $tables['trips'];

		$today_key = current_datetime()->format( 'Y-m-d' );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name generated by plugin.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE id = %d AND trip_type IN ('open_gap', 'cabin_trip') AND end_date >= %s AND status NOT IN ('cancelled', 'inactive')",
				$trip_id,
				$today_key
			),
			ARRAY_A
		);

		return ! empty( $row ) ? $row : null;
	}


	/**
	 * Registers public query variables for private booking links.
	 *
	 * @param array<int,string> $vars Query vars.
	 *
	 * @return array<int,string>
	 */
	public function register_query_vars( $vars ) {
		$vars[] = 'kbs_booking';

		return $vars;
	}

	/**
	 * Renders the demo private booking summary page when a booking token is present.
	 *
	 * @return void
	 */
	public function maybe_render_booking_summary() {
		$token = get_query_var( 'kbs_booking' );

		if ( empty( $token ) && isset( $_GET['kbs_booking'] ) ) {
			$token = sanitize_text_field( wp_unslash( $_GET['kbs_booking'] ) );
		}

		if ( empty( $token ) ) {
			return;
		}

		$link = $this->get_private_booking_link( $token );

		status_header( ! empty( $link ) ? 200 : 404 );
		nocache_headers();
		wp_enqueue_style(
			$this->plugin_name . '-public-summary',
			KBS_PLUGIN_URL . 'public/css/kemetale-booking-system-public.css',
			array(),
			time(),
			'all'
		);

		$title = ! empty( $link ) ? __( 'Private Booking Summary', 'kemetale-booking-system' ) : __( 'Booking Link Not Available', 'kemetale-booking-system' );
		?>
		<!doctype html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<title><?php echo esc_html( $title ); ?></title>
			<?php wp_head(); ?>
		</head>
		<body <?php body_class( 'kbs-booking-summary-body' ); ?>>
			<main class="kbs-booking-summary-page">
				<?php if ( empty( $link ) ) : ?>
					<section class="kbs-booking-summary-card is-error">
						<p class="kbs-public-overline"><?php esc_html_e( 'Private Link', 'kemetale-booking-system' ); ?></p>
						<h1><?php esc_html_e( 'This booking link is not available.', 'kemetale-booking-system' ); ?></h1>
						<p><?php esc_html_e( 'The link may be expired, inactive, or incorrectly copied. Please contact the Kemetale team for a fresh private booking link.', 'kemetale-booking-system' ); ?></p>
					</section>
				<?php else : ?>
					<?php $this->render_private_booking_summary( $link ); ?>
				<?php endif; ?>
			</main>
			<?php wp_footer(); ?>
		</body>
		</html>
		<?php
		exit;
	}

	/**
	 * Returns booking link details for a public token.
	 *
	 * @param string $token Private link token.
	 *
	 * @return array<string,mixed>|null
	 */
	private function get_private_booking_link( $token ) {
		global $wpdb;

		$token = sanitize_text_field( (string) $token );

		if ( '' === $token ) {
			return null;
		}

		$tables       = ( new Kemetale_Booking_System_Database( $wpdb ) )->get_table_names();
		$link_table   = $tables['booking_links'];
		$gap_table    = $tables['gap_requests'];
		$trip_table   = $tables['trips'];
		$route_table  = $tables['routes'];
		$partner_table = $tables['partners'];

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table names generated by plugin.
		$link = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT links.*, gap.customer_name, gap.customer_email, gap.request_type, gap.start_date, gap.end_date, gap.duration_nights, gap.guest_count, gap.estimated_total, gap.final_price, gap.partner_code, gap.request_source, gap.notes AS request_notes, trips.trip_name, trips.trip_type, trips.boat_id, routes.route_name, partners.partner_name
				FROM {$link_table} AS links
				LEFT JOIN {$gap_table} AS gap ON gap.id = links.request_id
				LEFT JOIN {$trip_table} AS trips ON trips.id = links.trip_id
				LEFT JOIN {$route_table} AS routes ON routes.id = gap.route_id
				LEFT JOIN {$partner_table} AS partners ON partners.id = links.partner_id
				WHERE links.link_code = %s
				LIMIT 1",
				$token
			),
			ARRAY_A
		);

		if ( empty( $link ) || 'active' !== (string) $link['status'] ) {
			return null;
		}

		if ( ! empty( $link['expires_at'] ) && strtotime( (string) $link['expires_at'] ) < current_time( 'timestamp' ) ) {
			return null;
		}

		return $link;
	}

	/**
	 * Renders private booking summary content.
	 *
	 * @param array<string,mixed> $link Booking link data.
	 *
	 * @return void
	 */
	private function render_private_booking_summary( $link ) {
		$final_price = ! empty( $link['final_price'] ) ? (float) $link['final_price'] : ( ! empty( $link['estimated_total'] ) ? (float) $link['estimated_total'] : 0 );
		$deposit     = $final_price * 0.25;
		$half        = $final_price * 0.50;
		?>
		<section class="kbs-booking-summary-card">
			<div class="kbs-booking-summary-hero">
				<p class="kbs-public-overline"><?php esc_html_e( 'Private Booking Link', 'kemetale-booking-system' ); ?></p>
				<h1><?php esc_html_e( 'Review Your Kemetale Booking', 'kemetale-booking-system' ); ?></h1>
				<p><?php esc_html_e( 'This is a demo booking summary generated after admin approval. Live payment is intentionally not connected yet.', 'kemetale-booking-system' ); ?></p>
			</div>

			<div class="kbs-booking-summary-grid">
				<div class="kbs-booking-summary-box">
					<span><?php esc_html_e( 'Guest', 'kemetale-booking-system' ); ?></span>
					<strong><?php echo esc_html( ! empty( $link['customer_name'] ) ? $link['customer_name'] : __( 'Guest pending', 'kemetale-booking-system' ) ); ?></strong>
					<small><?php echo esc_html( ! empty( $link['customer_email'] ) ? $link['customer_email'] : '' ); ?></small>
				</div>
				<div class="kbs-booking-summary-box">
					<span><?php esc_html_e( 'Trip Dates', 'kemetale-booking-system' ); ?></span>
					<strong><?php echo esc_html( $this->format_date( $link['start_date'] ) . ' - ' . $this->format_date( $link['end_date'] ) ); ?></strong>
					<small><?php echo esc_html( sprintf( __( '%d nights', 'kemetale-booking-system' ), (int) $link['duration_nights'] ) ); ?></small>
				</div>
				<div class="kbs-booking-summary-box">
					<span><?php esc_html_e( 'Request Type', 'kemetale-booking-system' ); ?></span>
					<strong><?php echo esc_html( 'cabin_waitlist' === (string) $link['request_type'] ? __( 'Cabin / Waitlist', 'kemetale-booking-system' ) : __( 'Full Charter', 'kemetale-booking-system' ) ); ?></strong>
					<small><?php echo esc_html( ! empty( $link['route_name'] ) ? $link['route_name'] : __( 'Route pending', 'kemetale-booking-system' ) ); ?></small>
				</div>
				<div class="kbs-booking-summary-box">
					<span><?php esc_html_e( 'Expires', 'kemetale-booking-system' ); ?></span>
					<strong><?php echo esc_html( wp_date( get_option( 'date_format' ), strtotime( (string) $link['expires_at'] ) ) ); ?></strong>
					<small><?php echo esc_html( wp_date( get_option( 'time_format' ), strtotime( (string) $link['expires_at'] ) ) ); ?></small>
				</div>
			</div>

			<div class="kbs-booking-summary-columns">
				<div class="kbs-booking-summary-panel">
					<h2><?php esc_html_e( 'Approved Price', 'kemetale-booking-system' ); ?></h2>
					<div class="kbs-booking-price-main"><?php echo esc_html( '$' . number_format_i18n( $final_price, 2 ) ); ?></div>
					<p><?php esc_html_e( 'Final payment handling will be connected in the production Stripe/payment phase.', 'kemetale-booking-system' ); ?></p>
				</div>

				<div class="kbs-booking-summary-panel">
					<h2><?php esc_html_e( 'Demo Payment Options', 'kemetale-booking-system' ); ?></h2>
					<ul class="kbs-booking-payment-list">
						<li><strong><?php esc_html_e( 'Pay in full:', 'kemetale-booking-system' ); ?></strong> <?php echo esc_html( '$' . number_format_i18n( $final_price, 2 ) ); ?></li>
						<li><strong><?php esc_html_e( '25% deposit:', 'kemetale-booking-system' ); ?></strong> <?php echo esc_html( '$' . number_format_i18n( $deposit, 2 ) ); ?></li>
						<li><strong><?php esc_html_e( '50% reminder:', 'kemetale-booking-system' ); ?></strong> <?php echo esc_html( '$' . number_format_i18n( $half, 2 ) ); ?></li>
						<li><strong><?php esc_html_e( 'Balance:', 'kemetale-booking-system' ); ?></strong> <?php esc_html_e( 'Due 90 days before scheduled trip.', 'kemetale-booking-system' ); ?></li>
						<li><strong><?php esc_html_e( 'Cash option:', 'kemetale-booking-system' ); ?></strong> <?php esc_html_e( 'Available for admin-managed payment.', 'kemetale-booking-system' ); ?></li>
					</ul>
					<button type="button" class="kbs-public-primary-button" disabled><?php esc_html_e( 'Demo Payment Step - Stripe Not Connected', 'kemetale-booking-system' ); ?></button>
				</div>
			</div>
		</section>
		<?php
	}

	/**
	 * Formats a date for display.
	 *
	 * @param string $date Date in Y-m-d format.
	 *
	 * @return string
	 */
	private function format_date( $date ) {
		$timestamp = strtotime( (string) $date );

		if ( ! $timestamp ) {
			return '';
		}

		return wp_date( get_option( 'date_format' ), $timestamp );
	}

	/**
	 * Returns a friendly trip type label.
	 *
	 * @param string $type Trip type.
	 *
	 * @return string
	 */
	private function get_trip_type_label( $type ) {
		$labels = array(
			'cabin_trip'        => __( 'Cabin Trip', 'kemetale-booking-system' ),
			'confirmed_charter' => __( 'Confirmed Charter', 'kemetale-booking-system' ),
			'open_gap'          => __( 'Open Gap', 'kemetale-booking-system' ),
		);

		return isset( $labels[ $type ] ) ? $labels[ $type ] : __( 'Trip', 'kemetale-booking-system' );
	}
}

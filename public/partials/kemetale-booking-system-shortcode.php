<?php
/**
 * Availability calendar shortcode markup.
 *
 * @package Kemetale_Booking_System
 */

if ( ! defined( 'WPINC' ) ) {
	exit;
}

$calendar_payload = array(
	'trips'         => $availability['trips'],
	'routes'        => $routes,
	'rooms'         => $rooms,
	'pricingRules'  => isset( $pricing_rules ) ? $pricing_rules : array(),
	'partners'      => isset( $partners ) ? $partners : array(),
	'minimumNights' => $minimum_nights,
	'today'         => current_datetime()->format( 'Y-m-d' ),
);
?>
<section class="kbs-public-booking" data-kbs-booking data-kbs-calendar='<?php echo esc_attr( wp_json_encode( $calendar_payload ) ); ?>'>
	<div class="kbs-public-shell">
		<header class="kbs-public-hero">
			<div>
				<span class="kbs-public-pill"><?php esc_html_e( 'Live Availability Demo', 'kemetale-booking-system' ); ?></span>
				<h2><?php echo esc_html( $atts['title'] ); ?></h2>
				<p><?php esc_html_e( 'View cabin trips, confirmed private charters, and open gap windows in one compact monthly calendar. Open gaps and scheduled cabin trips can now be submitted as pending inquiries.', 'kemetale-booking-system' ); ?></p>
			</div>
			<div class="kbs-public-stats" aria-label="<?php esc_attr_e( 'Availability summary', 'kemetale-booking-system' ); ?>">
				<article class="is-cabin">
					<span><?php esc_html_e( 'Cabin Trips', 'kemetale-booking-system' ); ?></span>
					<strong><?php echo esc_html( number_format_i18n( (int) $availability['stats']['cabin_trip'] ) ); ?></strong>
				</article>
				<article class="is-charter">
					<span><?php esc_html_e( 'Confirmed Charters', 'kemetale-booking-system' ); ?></span>
					<strong><?php echo esc_html( number_format_i18n( (int) $availability['stats']['confirmed_charter'] ) ); ?></strong>
				</article>
				<article class="is-gap">
					<span><?php esc_html_e( 'Open Gaps', 'kemetale-booking-system' ); ?></span>
					<strong><?php echo esc_html( number_format_i18n( (int) $availability['stats']['open_gap'] ) ); ?></strong>
				</article>
			</div>
		</header>

		<div class="kbs-public-toolbar">
			<div class="kbs-public-filters" role="group" aria-label="<?php esc_attr_e( 'Availability filters', 'kemetale-booking-system' ); ?>">
				<button type="button" class="is-active" data-kbs-filter="all"><?php esc_html_e( 'All', 'kemetale-booking-system' ); ?></button>
				<button type="button" data-kbs-filter="cabin_trip"><span class="kbs-dot is-cabin"></span><?php esc_html_e( 'Cabin Trips', 'kemetale-booking-system' ); ?></button>
				<button type="button" data-kbs-filter="confirmed_charter"><span class="kbs-dot is-charter"></span><?php esc_html_e( 'Confirmed Charters', 'kemetale-booking-system' ); ?></button>
				<button type="button" data-kbs-filter="open_gap"><span class="kbs-dot is-gap"></span><?php esc_html_e( 'Open Gaps', 'kemetale-booking-system' ); ?></button>
			</div>
			<p><strong><?php esc_html_e( 'Tip:', 'kemetale-booking-system' ); ?></strong> <?php esc_html_e( 'Click an Open Gap to submit a custom inquiry.', 'kemetale-booking-system' ); ?></p>
		</div>

		<div class="kbs-public-layout">
			<div class="kbs-public-calendar-card">
				<div class="kbs-public-calendar-head">
					<button type="button" class="kbs-nav-button" data-kbs-prev-month aria-label="<?php esc_attr_e( 'Previous month', 'kemetale-booking-system' ); ?>">&larr;</button>
					<div>
						<span><?php esc_html_e( 'Availability Calendar', 'kemetale-booking-system' ); ?></span>
						<h3 data-kbs-month-title><?php esc_html_e( 'Loading...', 'kemetale-booking-system' ); ?></h3>
					</div>
					<button type="button" class="kbs-nav-button" data-kbs-next-month aria-label="<?php esc_attr_e( 'Next month', 'kemetale-booking-system' ); ?>">&rarr;</button>
				</div>
				<div class="kbs-public-weekdays" aria-hidden="true">
					<span><?php esc_html_e( 'Mon', 'kemetale-booking-system' ); ?></span>
					<span><?php esc_html_e( 'Tue', 'kemetale-booking-system' ); ?></span>
					<span><?php esc_html_e( 'Wed', 'kemetale-booking-system' ); ?></span>
					<span><?php esc_html_e( 'Thu', 'kemetale-booking-system' ); ?></span>
					<span><?php esc_html_e( 'Fri', 'kemetale-booking-system' ); ?></span>
					<span><?php esc_html_e( 'Sat', 'kemetale-booking-system' ); ?></span>
					<span><?php esc_html_e( 'Sun', 'kemetale-booking-system' ); ?></span>
				</div>
				<div class="kbs-public-calendar-grid" data-kbs-calendar-grid></div>
			</div>

			<aside class="kbs-public-details" data-kbs-details>
				<div class="kbs-details-header">
					<span class="kbs-public-pill is-dark"><?php esc_html_e( 'Selected Availability', 'kemetale-booking-system' ); ?></span>
					<h3 data-kbs-detail-title><?php esc_html_e( 'Select an Open Gap', 'kemetale-booking-system' ); ?></h3>
					<p data-kbs-detail-copy><?php esc_html_e( 'Open gaps can be turned into a custom cabin waitlist or full charter inquiry.', 'kemetale-booking-system' ); ?></p>
				</div>

				<div class="kbs-detail-meta" data-kbs-detail-meta></div>

				<form class="kbs-gap-form" data-kbs-gap-form hidden>
					<input type="hidden" name="trip_id" data-kbs-trip-id />
					<input type="hidden" name="selected_rooms" data-kbs-selected-rooms />
					<input type="hidden" name="estimated_subtotal" data-kbs-estimated-subtotal />
					<input type="hidden" name="estimated_discount" data-kbs-estimated-discount />
					<input type="hidden" name="estimated_total" data-kbs-estimated-total />
					<div class="kbs-form-grid">
						<label>
							<span><?php esc_html_e( 'Start Date', 'kemetale-booking-system' ); ?></span>
							<input type="date" name="start_date" data-kbs-start-date required />
						</label>
						<label>
							<span><?php esc_html_e( 'Duration', 'kemetale-booking-system' ); ?></span>
							<select name="duration_nights" data-kbs-duration required></select>
						</label>
						<label>
							<span><?php esc_html_e( 'Route', 'kemetale-booking-system' ); ?></span>
							<select name="route_id" data-kbs-route required>
								<option value=""><?php esc_html_e( 'Select route', 'kemetale-booking-system' ); ?></option>
								<?php foreach ( $routes as $route ) : ?>
									<option value="<?php echo esc_attr( (string) $route['id'] ); ?>">
										<?php echo esc_html( $route['route_name'] . ' — ' . $route['transit_time'] ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</label>
						<label>
							<span><?php esc_html_e( 'Request Type', 'kemetale-booking-system' ); ?></span>
							<select name="request_type" data-kbs-request-type required>
								<option value="charter"><?php esc_html_e( 'Full Charter Request', 'kemetale-booking-system' ); ?></option>
								<option value="cabin_waitlist"><?php esc_html_e( 'Cabin Trip / Waitlist', 'kemetale-booking-system' ); ?></option>
							</select>
						</label>
						<label data-kbs-guests-wrap>
							<span><?php esc_html_e( 'Total Guests', 'kemetale-booking-system' ); ?></span>
							<input type="number" name="guest_count" min="1" max="19" value="2" data-kbs-guests required />
							<small class="kbs-guests-help"><?php esc_html_e( 'For full charter requests, enter the total guest count. For cabin/waitlist requests, this is calculated from selected rooms.', 'kemetale-booking-system' ); ?></small>
							<div class="kbs-room-guest-total" data-kbs-room-guest-total hidden></div>
						</label>
						<label>
							<span><?php esc_html_e( 'Partner Code', 'kemetale-booking-system' ); ?></span>
							<input type="text" name="partner_code" placeholder="Optional B2B code" data-kbs-partner-code />
						</label>
						<label>
							<span><?php esc_html_e( 'Your Name', 'kemetale-booking-system' ); ?></span>
							<input type="text" name="customer_name" data-kbs-customer-name required />
						</label>
						<label>
							<span><?php esc_html_e( 'Email', 'kemetale-booking-system' ); ?></span>
							<input type="email" name="customer_email" data-kbs-customer-email required />
						</label>
						<label class="is-full">
							<span><?php esc_html_e( 'Notes', 'kemetale-booking-system' ); ?></span>
							<textarea name="notes" rows="3" placeholder="Tell us about your preferred experience." data-kbs-notes></textarea>
						</label>
					</div>

					<div class="kbs-room-selection" data-kbs-room-selection hidden>
						<div class="kbs-room-selection-head">
							<div>
								<span><?php esc_html_e( 'Room Selection', 'kemetale-booking-system' ); ?></span>
								<strong><?php esc_html_e( 'Choose preferred rooms for a cabin / waitlist request', 'kemetale-booking-system' ); ?></strong>
							</div>
							<p><?php esc_html_e( 'For cabin/waitlist requests, select one or more rooms below. Total guests are calculated automatically from the room guest dropdowns.', 'kemetale-booking-system' ); ?></p>
						</div>
						<div class="kbs-room-groups" data-kbs-room-groups></div>
						<div class="kbs-room-empty" data-kbs-room-empty hidden>
							<?php esc_html_e( 'No active rooms are available for this boat yet. Add rooms in Admin → Rooms.', 'kemetale-booking-system' ); ?>
						</div>
					</div>
					<div class="kbs-price-estimate" data-kbs-price-estimate hidden></div>
					<div class="kbs-form-summary" data-kbs-form-summary></div>
					<div class="kbs-form-message" data-kbs-form-message aria-live="polite"></div>
					<button type="submit" class="kbs-submit-gap" data-kbs-submit-gap>
						<span><?php esc_html_e( 'Submit Request', 'kemetale-booking-system' ); ?></span>
					</button>
				</form>
			</aside>
		</div>
	</div>
</section>

<?php
/**
 * Admin display wrapper.
 *
 * @package Kemetale_Booking_System
 */

if ( ! defined( 'WPINC' ) ) {
	exit;
}
?>
<div class="wrap kbs-admin">
	<?php $this->render_admin_screen( $page_data ); ?>
</div>

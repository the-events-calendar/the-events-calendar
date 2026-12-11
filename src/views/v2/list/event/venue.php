<?php
/**
 * View: List Single Event Venue
 *
 * Override this template in your own theme by creating a file at:
 * [your-theme]/tribe/events/v2/list/event/venue.php
 *
 * See more documentation about our views templating system.
 *
 * @link http://evnt.is/1aiy
 *
 * @since 6.2.0 Added the `tec_events_view_venue_after_address` action.
 * @since 6.15.3 Added post password protection.
 * @since 6.18.4.1 Hides the Venue address from users who may not see the Venue.
 * @since 6.18.6 Hides the Venue title from users who may not read the Venue.
 *
 * @version 6.18.6
 *
 * @var WP_Post $event The event post object with properties added by the `tribe_get_event` function.
 * @var string  $slug  The slug of the view.
 *
 * @see tribe_get_event() For the format of the event object.
 */

if ( ! $event->venues->count() ) {
	return;
}

$venue = $event->venues[0];
if ( is_int( $venue ) ) {
	$venue = tribe_get_venue_object( $venue );
}
if ( ! $venue instanceof WP_Post ) {
	return;
}

$separator            = esc_html_x( ', ', 'Address separator', 'the-events-calendar' );
$append_after_address = array_filter( array_map( 'trim', [ $venue->state_province, $venue->state, $venue->province ] ) );
$address              = $venue->address . ( $venue->address && ( $append_after_address || $venue->city ) ? $separator : '' );
?>
<address class="tribe-events-calendar-list__event-venue tribe-common-b2">
	<span class="tribe-events-calendar-list__event-venue-title tribe-common-b2--bold">
		<?php
		if ( Tribe__Events__Linked_Posts::instance()->is_linked_post_readable( $venue->ID ) ) {
			echo wp_kses_post( $venue->post_title );
		}
		?>
	</span>
	<span class="tribe-events-calendar-list__event-venue-address">
		<?php
		if ( Tribe__Events__Linked_Posts::instance()->is_linked_post_visible( $venue->ID ) ) {
			echo esc_html( $address );

			if ( ! empty( $venue->city ) ) :
				echo esc_html( $venue->city );
				if ( $append_after_address ) :
					echo $separator;
				endif;
			endif;

			if ( $append_after_address ) :
				echo esc_html( reset( $append_after_address ) );
			endif;

			if ( ! empty( $venue->country ) ) :
				echo $separator . esc_html( $venue->country );
			endif;
		}
		?>
	</span>
	<?php
	/**
	 * Fires after the full venue has been displayed.
	 *
	 * @since 6.2.0
	 *
	 * @param WP_Post $event Event post object.
	 * @param string  $slug  Slug of the view.
	 */
	do_action( 'tec_events_view_venue_after_address', $event, $slug );
	?>
</address>

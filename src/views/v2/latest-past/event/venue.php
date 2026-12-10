<?php
/**
 * View: Latest Past Single Event Venue
 *
 * Override this template in your own theme by creating a file at:
 * [your-theme]/tribe/events/v2/latest-past/event/venue.php
 *
 * See more documentation about our views templating system.
 *
 * @link http://evnt.is/1aiy
 *
 * @version 6.18.6
 *
 * @since 6.18.4.1 Hides the Venue address from users who may not see the Venue.
 * @since 6.18.6 Hides the Venue title from users who may not read the Venue.
 *
 * @var WP_Post $event The event post object with properties added by the `tribe_get_event` function.
 *
 * @see tribe_get_event() For the format of the event object.
 */

if ( ! $event->venues->count() ) {
	return;
}

$separator            = esc_html_x( ', ', 'Address separator', 'the-events-calendar' );
$venue                = $event->venues[0];
$append_after_address = array_filter( array_map( 'trim', [ $venue->city, $venue->state_province, $venue->state, $venue->province ] ) );
$address              = $venue->address . ( $venue->address && $append_after_address ? $separator : '' );
?>
<address class="tribe-events-calendar-latest-past__event-venue tribe-common-b2">
	<span class="tribe-events-calendar-latest-past__event-venue-title tribe-common-b2--bold">
		<?php
		if ( Tribe__Events__Linked_Posts::instance()->is_linked_post_readable( $venue->ID ) ) {
			echo wp_kses_post( $venue->post_title );
		}
		?>
	</span>
	<span class="tribe-events-calendar-latest-past__event-venue-address">
		<?php if ( Tribe__Events__Linked_Posts::instance()->is_linked_post_visible( $venue->ID ) ) : ?>
			<?php echo esc_html( $address ); ?>
			<?php if ( $append_after_address ) : ?>
				<?php echo esc_html( reset( $append_after_address ) ); ?>
			<?php endif; ?>
		<?php endif; ?>
	</span>
</address>

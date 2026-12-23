<?php
$record = Tribe__Events__Aggregator__Records::instance()->get_editable_by_post_id( tec_get_request_var( 'id', 0 ) );

if ( tribe_is_error( $record ) ) {
	return;
}

$aggregator_action = 'edit';
?>
<input type="hidden" name="aggregator[post_id]" id="tribe-post_id" value="<?php echo esc_attr( $record->post->ID ); ?>">
<?php

include dirname( __FILE__ ) . '/import-form.php';

<?php

use Tribe__Date_Utils as Date;

/**
 * Initialize Gutenberg Event Meta fields
 *
 * @since 4.7
 */
class Tribe__Events__Editor__Meta extends Tribe__Editor__Meta {
	/**
	 * The linked posts stored on each Event before a REST save, keyed by Event ID.
	 *
	 * @since 6.18.3
	 *
	 * @var array<int,array<string,list<string>>>
	 */
	private array $links_before_save = [];

	/**
	 * Register the required Meta fields for good Gutenberg saving
	 *
	 * @since 4.7
	 * @since 6.18.3 Falls back to the site timezone when a saved _EventTimezone is not a real
	 *            timezone identifier or UTC offset.
	 *
	 * @return void
	 */
	public function register() {

		// Provide backwards compatibility for meta data
		$post_type = Tribe__Events__Main::POSTTYPE;
		add_filter( "rest_prepare_{$post_type}", [ $this, 'meta_backwards_compatibility' ], 10, 3 );
		add_filter( "rest_after_insert_{$post_type}", [ $this, 'add_utc_dates' ], 10, 2 );
		add_filter( "rest_after_insert_{$post_type}", [ $this, 'update_cost' ], 10, 2 );
		add_filter( "rest_pre_insert_{$post_type}", [ $this, 'remember_linked_posts' ] );
		add_action( "rest_after_insert_{$post_type}", [ $this, 'remove_invalid_linked_posts' ] );
		add_filter( 'delete_post_metadata', [ $this, 'filter_allow_meta_delete_non_existent_key' ], 15, 5 );

		register_meta( 'post', '_EventAllDay', $this->boolean() );
		register_meta(
			'post',
			'_EventTimezone',
			array_merge(
				$this->text(),
				[
					// Block editor and REST saves never reach Tribe__Events__API::saveEventMeta().
					'sanitize_callback' => static function ( $value ) {
						$value = sanitize_text_field( $value );

						return Tribe__Events__Timezones::is_valid_timezone( $value )
							? $value
							: Tribe__Events__Timezones::wp_timezone_string();
					},
				]
			)
		);
		register_meta( 'post', '_EventStartDate', $this->text() );
		register_meta( 'post', '_EventEndDate', $this->text() );
		register_meta( 'post', '_EventStartDateUTC', $this->text() );
		register_meta( 'post', '_EventEndDateUTC', $this->text() );
		register_meta( 'post', '_EventShowMap', $this->boolean() );
		register_meta( 'post', '_EventShowMapLink', $this->boolean() );
		register_meta( 'post', '_EventURL', $this->text() );
		register_meta( 'post', '_EventCost', $this->text() );
		register_meta( 'post', '_EventCostDescription', $this->text() );
		register_meta( 'post', '_EventCurrencySymbol', $this->text() );
		register_meta( 'post', '_EventCurrencyCode', $this->text() );
		register_meta( 'post', '_EventCurrencyPosition', $this->text() );

		// Use sanitize_textarea_field to allow whitespaces
		register_meta(
			'post',
			'_EventDateTimeSeparator',
			array_merge(
				$this->text(),
				[
					'sanitize_callback' => [ $this, 'sanitize_separator' ],
				]
			)
		);
		register_meta(
			'post',
			'_EventTimeRangeSeparator',
			array_merge(
				$this->text(),
				[
					'sanitize_callback' => [ $this, 'sanitize_separator' ],
				]
			)
		);
		register_meta(
			'post',
			'_EventOrganizerID',
			array_merge(
				$this->numeric_array(),
				[
					'description' => __( 'Event Organizers', 'the-events-calendar' ),
				]
			)
		);

		register_meta(
			'post',
			'_EventVenueID',
			array_merge(
				$this->numeric_array(),
				[
					'description' => __( 'Event Venue', 'the-events-calendar' ),
				]
			)
		);

		// Organizers Meta
		register_meta( 'post', '_OrganizerEmail', $this->text() );
		register_meta( 'post', '_OrganizerPhone', $this->text() );
		register_meta( 'post', '_OrganizerWebsite', $this->text() );

		// Venue Meta
		register_meta( 'post', '_VenueAddress', $this->text() );
		register_meta( 'post', '_VenueCity', $this->text() );
		register_meta( 'post', '_VenueCountry', $this->text() );
		register_meta( 'post', '_VenueProvince', $this->text() );
		register_meta( 'post', '_VenueState', $this->text() );
		register_meta( 'post', '_VenueZip', $this->text() );
		register_meta( 'post', '_VenuePhone', $this->text() );
		register_meta( 'post', '_VenueURL', $this->text() );
		register_meta( 'post', '_VenueStateProvince', $this->text() );
		register_meta( 'post', '_VenueLat', $this->text() );
		register_meta( 'post', '_VenueLng', $this->text() );
		register_meta( 'post', '_VenueShowMap', $this->boolean() );
		register_meta( 'post', '_VenueShowMapLink', $this->boolean() );
	}

	/**
	 * Short-circuits deleting metadata items that don't exist, for compatibility purposes we need to make sure
	 * WordPress doesn't throw an error when the meta is not present.
	 *
	 * @since 5.5.0
	 * @since 4.6.0 Apply to all Rest Endpoints not only Events.
	 *
	 * @param null|bool $delete     Whether to allow metadata deletion of the given type.
	 * @param int       $object_id  ID of the object metadata is for.
	 * @param string    $meta_key   Metadata key.
	 * @param mixed     $meta_value Metadata value. Must be serializable if non-scalar.
	 * @param bool      $delete_all Whether to delete the matching metadata entries
	 *                              for all objects, ignoring the specified $object_id.
	 *                              Default false.
	 *
	 * @return bool
	 */
	public function filter_allow_meta_delete_non_existent_key( $delete, $object_id, $meta_key, $meta_value, $delete_all ) {
		if ( ! empty( $meta_value ) ) {
			return $delete;
		}

		$meta_keys_to_allow = [
			'_EventOrganizerID' => true,
			'_EventVenueID' => true,
		];

		if ( ! isset( $meta_keys_to_allow[ $meta_key ] ) ) {
			return $delete;
		}

		if ( ! function_exists( 'wp_is_json_request' ) || ! wp_is_json_request() ) {
			return $delete;
		}

		global $wp;

		$current_url = home_url( $wp->request );
		$allowed_rest_url = rest_url( 'wp/v2' );

		// Only this overwrite on the Tribe Events Endpoint.
		if ( false === strpos( $current_url, $allowed_rest_url ) ) {
			return $delete;
		}

		$current_value = array_filter( get_post_meta( $object_id, $meta_key ) );

		// Let the WP method run it's course, if we have a value.
		if ( ! empty( $current_value ) ) {
			return $delete;
		}

		// If we got to this point we allow the deletion without caring about the value.
		return true;
	}

	/**
	 * Make sure we make the REST response backwards compatible.
	 *
	 * @since 4.7
	 *
	 * @param WP_REST_Response $data
	 * @param WP_Post          $post    Post object.
	 * @param WP_REST_Request  $request Request object.
	 *
	 * @return WP_REST_Response $data
	 */
	public function meta_backwards_compatibility( $data, $post, $request ) {

		$all_day = get_post_meta( $post->ID, '_EventAllDay', true );

		if ( $all_day ) {
			// transform `yes` and `no` to booleans
			$data->data['meta']['_EventAllDay'] = tribe_is_truthy( $all_day );
		}

		return $data;
	}

	/**
	 * Make sure we allow other plugins and customizations to filter the cost field.
	 *
	 * @since 5.7.1
	 *
	 * @param \stdClass        $post_data The post insertion/update payload.
	 * @param \WP_REST_Request $request The current insertion or update request object.
	 *
	 * @return \stdClass The post insertion/update payload.
	 */
	public function update_cost( $post_data, $request ) {
		$post_id = $request->get_param( 'id' );

		// Fetch cost data from the request (if set).
		$json = $request->get_json_params();

		$meta = Tribe__Utils__Array::get( $json, 'meta', [] );

		// If the cost is set in the submitted data, set THAT as the default else set an appropriate default for the cost.
		$cost = isset( $meta['_EventCost'] ) ? [ $meta['_EventCost'] ] : (array) tribe_get_cost( $post_id );

		// Update the cost for the event.
		\Tribe__Events__API::update_event_cost( $post_id, $cost );

		return $post_data;
	}

	/**
	 * Writes the UTC start and end dates of an Event saved through the REST API, from its stored dates.
	 *
	 * @since 4.9
	 * @since 6.18.3 Uses the stored, sanitized timezone instead of the one in the request.
	 * @since 6.18.7 Reads the meta from any request body format, also covers a create, skips an Event with no stored
	 *            start or end date, stores the timezone when missing, and recalculates a stored `_EventDuration`.
	 *            Rewrites a stored date that is not in the database format, in the Event timezone even when the date
	 *            carries another offset, and skips dates PHP cannot parse. Computes the UTC dates from the local ones, and
	 *            moves the end on, and stores it, when the repeated hour of a clock change would make the range shorter
	 *            than sent.
	 *
	 * @param \WP_Post|\stdClass $post_data The inserted or updated post.
	 * @param \WP_REST_Request   $request   The current insertion or update request object.
	 *
	 * @return \WP_Post|\stdClass|void The post, unchanged, when the request sends no date, the Event has no
	 *                                  stored start or end date, or PHP cannot parse one; nothing otherwise.
	 */
	public function add_utc_dates( $post_data, WP_REST_Request $request ) {
		$meta = $request->get_param( 'meta' );

		// No changes to start or end? No need to update UTC dates.
		if ( ! ( isset( $meta['_EventStartDate'] ) || isset( $meta['_EventEndDate'] ) ) ) {
			return $post_data;
		}

		$post_id = $post_data instanceof WP_Post ? $post_data->ID : $request->get_param( 'id' );

		// The meta is saved by now, so this reads the sanitized timezone rather than the one in the request.
		$timezone_string = Tribe__Events__Timezones::get_event_timezone_string( $post_id );
		$timezone        = Tribe__Timezones::build_timezone_object( $timezone_string );
		$utc             = new DateTimeZone( 'UTC' );

		$start_date = get_post_meta( $post_id, '_EventStartDate', true );
		$end_date   = get_post_meta( $post_id, '_EventEndDate', true );

		// A create can send one date, or none, and add the other later: there is no range to convert yet.
		if ( ! $start_date || ! $end_date ) {
			return $post_data;
		}

		$start_object = Tribe__Date_Utils::build_date_object( $start_date, $timezone, false );
		$end_object   = Tribe__Date_Utils::build_date_object( $end_date, $timezone, false );

		if ( ! $start_object || ! $end_object ) {
			return $post_data;
		}

		$sent_duration = $end_object->getTimestamp() - $start_object->getTimestamp();

		// PHP ignores the timezone argument for a date that carries its own offset, such as `2030-11-24T10:00:00+00:00`.
		$start_object->setTimezone( $timezone );
		$end_object->setTimezone( $timezone );

		/*
		 * The custom tables require each UTC date to match its local date read in the Event timezone, and PHP reads
		 * a local time in the repeated hour of an autumn clock change at one of its two offsets only. Compute the UTC
		 * dates the same way: a date sent at the other offset keeps its local time, and its UTC date moves by the
		 * length of the clock change.
		 */
		$utc_start_object = Tribe__Date_Utils::build_date_object( $start_object->format( Date::DBDATETIMEFORMAT ), $timezone )->setTimezone( $utc );
		$utc_end_object   = Tribe__Date_Utils::build_date_object( $end_object->format( Date::DBDATETIMEFORMAT ), $timezone )->setTimezone( $utc );

		$end_moved = $sent_duration >= 0 && $utc_end_object->getTimestamp() - $utc_start_object->getTimestamp() < $sent_duration;

		if ( $end_moved ) {
			$utc_end_object = $this->get_earliest_readable_date( $utc_start_object->getTimestamp() + $sent_duration, $timezone );
			$end_object     = ( clone $utc_end_object )->setTimezone( $timezone );
		}

		$duration = $utc_end_object->getTimestamp() - $utc_start_object->getTimestamp();

		/*
		 * The REST API stores the dates as sent, and the custom tables read them as they are stored: rewrite one
		 * such as `11/24/2030 10:00` or `tomorrow 10:00` in the database format, and a moved end in any format.
		 */
		$stored_dates = [
			'_EventStartDate' => [ $start_date, $start_object, false ],
			'_EventEndDate'   => [ $end_date, $end_object, $end_moved ],
		];

		foreach ( $stored_dates as $meta_key => [ $stored_date, $date_object, $moved ] ) {
			// Parsed in UTC, a date already in the database format comes back unchanged, even in a clock change gap.
			$parsed = Tribe__Date_Utils::build_date_object( $stored_date, 'UTC' );

			if ( $moved || $parsed->format( Date::DBDATETIMEFORMAT ) !== $stored_date ) {
				update_post_meta( $post_id, $meta_key, $date_object->format( Date::DBDATETIMEFORMAT ) );
			}
		}

		$utc_start_date = $utc_start_object->format( Date::DBDATETIMEFORMAT );
		$utc_end_date   = $utc_end_object->format( Date::DBDATETIMEFORMAT );

		update_post_meta( $post_id, '_EventStartDateUTC', $utc_start_date );
		update_post_meta( $post_id, '_EventEndDateUTC', $utc_end_date );

		if ( ! get_post_meta( $post_id, '_EventTimezone', true ) ) {
			update_post_meta( $post_id, '_EventTimezone', $timezone_string );
		}

		if ( $duration >= 0 && metadata_exists( 'post', $post_id, '_EventDuration' ) ) {
			update_post_meta( $post_id, '_EventDuration', $duration );
		}
	}

	/**
	 * Remembers the linked posts stored on an Event before a REST update writes its meta.
	 *
	 * @since 6.18.3
	 *
	 * @param stdClass|WP_Error $prepared_post The post the REST request is about to insert or update.
	 *
	 * @return stdClass|WP_Error The post, unchanged.
	 */
	public function remember_linked_posts( $prepared_post ) {
		if ( ! empty( $prepared_post->ID ) ) {
			$this->links_before_save[ $prepared_post->ID ] = tribe( 'tec.linked-posts' )->get_stored_links( $prepared_post->ID );
		}

		return $prepared_post;
	}

	/**
	 * Removes a just-saved `_EventOrganizerID` / `_EventVenueID` value that is not the expected
	 * linked post type or is password protected.
	 *
	 * @since 6.18.3
	 *
	 * @param WP_Post $post Inserted or updated Event post object.
	 *
	 * @return void
	 */
	public function remove_invalid_linked_posts( $post ) {
		tribe( 'tec.linked-posts' )->prune_invalid_linked_posts( $post->ID, $this->links_before_save[ $post->ID ] ?? [] );

		unset( $this->links_before_save[ $post->ID ] );
	}

	/**
	 * Gets the earliest date, from a time on, whose local time in a timezone reads back to it.
	 *
	 * @since 6.18.7
	 *
	 * @param int          $timestamp The time the date cannot be before.
	 * @param DateTimeZone $timezone  The timezone the local time is read in.
	 *
	 * @return DateTime The date, in UTC.
	 */
	private function get_earliest_readable_date( int $timestamp, DateTimeZone $timezone ): DateTime {
		$date      = new DateTime( '@' . $timestamp );
		$local     = ( clone $date )->setTimezone( $timezone )->format( Date::DBDATETIMEFORMAT );
		$read_back = Tribe__Date_Utils::build_date_object( $local, $timezone );

		// Read at the later offset of a repeated hour, the local time gives a later date, which reads back to itself.
		if ( $read_back->getTimestamp() >= $timestamp ) {
			return $read_back->setTimezone( new DateTimeZone( 'UTC' ) );
		}

		// Read at the earlier offset, no time at the later one reads back: take the first one after the repeated hour.
		$transitions  = $timezone->getTransitions( $read_back->getTimestamp(), $timestamp + 1 );
		$clock_change = end( $transitions );

		return $date->setTimestamp( $clock_change['ts'] + $transitions[0]['offset'] - $clock_change['offset'] );
	}
}

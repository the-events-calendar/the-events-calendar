<?php
/**
 * Trait to handle the ORM for events.
 *
 * @since 6.15.0
 *
 * @package TEC\Events\REST\TEC\V1\Traits
 */

declare( strict_types=1 );

namespace TEC\Events\REST\TEC\V1\Traits;

use TEC\Common\Contracts\Repository_Interface;
use TEC\Events\Custom_Tables\V1\WP_Query\Custom_Tables_Query;
use TEC\Events\Custom_Tables\V1\WP_Query\Monitors\WP_Query_Monitor;

/**
 * Trait to handle the ORM for events.
 *
 * @since 6.15.0
 *
 * @package TEC\Events\REST\TEC\V1\Traits
 */
trait With_Events_ORM {
	/**
	 * Returns the ORM for the endpoint.
	 *
	 * @since 6.15.0
	 * @since 6.15.12 Updated the return type to Repository_Interface.
	 *
	 * @return Repository_Interface
	 */
	public function get_orm(): Repository_Interface {
		return tribe_events();
	}

	/**
	 * Returns the ORM the endpoint reads Events with.
	 *
	 * Without an add-on that renders each Occurrence as its own entry, an Event is read by its own dates:
	 * the read skips the Custom Tables Query, so the Occurrences a deactivated add-on left behind match
	 * no date filter.
	 *
	 * @since 6.18.6
	 *
	 * @return Repository_Interface The ORM to read Events with.
	 */
	private function get_events_read_orm(): Repository_Interface {
		$orm = $this->get_orm();

		if ( ! Custom_Tables_Query::recurring_occurrences_supported() ) {
			$orm->where( WP_Query_Monitor::ignore_flag(), true );
		}

		return $orm;
	}
}

<?php

use TEC\Common\Encryption\Secrets\Registry;

/**
 * Fetch the Tribe Settings to use on the JS side
 *
 * @since 4.7
 */
class Tribe__Events__Editor__Settings {
	/**
	 * Hook into the required places to make it work
	 *
	 * @since 4.7
	 *
	 * @return void
	 */
	public function hook() {

	}

	/**
	 * Based on a set of rules determines if a Tribe Option is private or not
	 *
	 * @since 4.7
	 * @since 6.18.7 Treats the options declared as secrets as private.
	 *
	 * @param string $key Which key we are checking against
	 *
	 * @return boolean
	 */
	public function is_private_option( $key ) {
		$unsafe_rules = [
			'_token',
			'_key',
		];

		foreach ( $unsafe_rules as $rule ) {
			if ( preg_match( '/' . $rule . '/', $key ) ) {
				return true;
			}
		}

		return class_exists( Registry::class )
			&& tribe( Registry::class )->is_declared( Tribe__Main::OPTIONNAME, (string) $key );
	}

	/**
	 * Get all Public options of Tribe Options
	 *
	 * @since 4.7
	 *
	 * @todo   move the filtering into Core Tribe__Settings_Manager::get_options
	 *
	 * @return array
	 */
	public function get_options() {
		$raw_options = Tribe__Settings_Manager::get_options();
		$options = [];

		foreach ( $raw_options as $key => $option ) {
			if ( $this->is_private_option( $key ) ) {
				continue;
			}

			$options[ $key ] = tribe_get_option( $key );
		}

		return $options;
	}
}

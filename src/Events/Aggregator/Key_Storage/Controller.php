<?php
/**
 * Declares the Event Aggregator keys as secrets, so they are stored encrypted.
 *
 * @since 6.18.7
 *
 * @package TEC\Events\Aggregator\Key_Storage
 */

declare( strict_types=1 );

namespace TEC\Events\Aggregator\Key_Storage;

use TEC\Common\Contracts\Provider\Controller as Controller_Contract;
use TEC\Common\Encryption\Secrets\Field;
use TEC\Common\Encryption\Secrets\Location;
use TEC\Common\Encryption\Secrets\Option;
use TEC\Common\Encryption\Secrets\Registry;
use Tribe__Main as Tribe_Main;

/**
 * Declares to the secret registry of common where Event Aggregator stores its keys: the Eventbrite and Meetup security
 * keys, the legacy Meetup API key and Facebook token in the Tribe options, and the security key a cached response of the
 * Event Aggregator service carries. The registry keeps them encrypted and gives every reader the plain value, so
 * nothing here, and no reader, encrypts or decrypts.
 *
 * Without the registry, in an older common, nothing is declared and the keys are stored and read as they are.
 *
 * @since 6.18.7
 */
final class Controller extends Controller_Contract {
	/**
	 * The Tribe option keys that hold a key.
	 *
	 * @since 6.18.7
	 *
	 * @var string[]
	 */
	private const TRIBE_OPTION_KEYS = [ 'eb_security_key', 'meetup_security_key', 'meetup_api_key', 'fb_token' ];

	/**
	 * The option rows of the transients that cache the responses of the Event Aggregator service for 15 minutes. They
	 * carry the security key on a first connection.
	 *
	 * @since 6.18.7
	 *
	 * @var string[]
	 */
	private const AUTH_RESPONSE_ROWS = [
		'_transient_tribe_aggregator_has_eventbrite_authorized_response',
		'_transient_tribe_aggregator_has_meetup_authorized_response',
	];

	/**
	 * Returns whether the loaded common has the secret registry.
	 *
	 * @since 6.18.7
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return class_exists( Registry::class );
	}

	/**
	 * Declares the keys to the secret registry.
	 *
	 * @since 6.18.7
	 *
	 * @return void
	 */
	protected function do_register(): void {
		$registry = $this->container->get( Registry::class );

		foreach ( $this->get_secrets() as [ $location, $fields ] ) {
			// Not add_shared(): Eventbrite Tickets ships no common and needs TEC, so it reads through this registry.
			$registry->add( $location, ...$fields );
		}
	}

	/**
	 * Removes the declarations of the keys. The stored values stay as they are.
	 *
	 * @since 6.18.7
	 *
	 * @return void
	 */
	public function unregister(): void {
		if ( ! class_exists( Registry::class ) ) {
			return;
		}

		$registry = $this->container->get( Registry::class );

		foreach ( $this->get_secrets() as [ $location, $fields ] ) {
			$registry->remove( $location, ...$fields );
		}
	}

	/**
	 * Returns the locations of the keys and the fields of each that hold one.
	 *
	 * @since 6.18.7
	 *
	 * @return array<array{0: Location, 1: Field[]}>
	 */
	private function get_secrets(): array {
		$secrets = [
			[
				new Option( Tribe_Main::OPTIONNAME ),
				array_map( static fn( string $key ): Field => new Field( $key ), self::TRIBE_OPTION_KEYS ),
			],
		];

		foreach ( self::AUTH_RESPONSE_ROWS as $row ) {
			$secrets[] = [ new Option( $row ), [ new Field( 'data.secret_key' ) ] ];
		}

		return $secrets;
	}
}

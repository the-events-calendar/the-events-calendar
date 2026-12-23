<?php

namespace Tribe\Events\Linked_Posts;

use Codeception\TestCase\WPTestCase;
use Generator;
use Tribe__Events__Main as TEC;

/**
 * Saving the single Venue or Organizer editor stores the fields of its meta box, and leaves the
 * post's own record (status, author, dates, title, content, excerpt) to the editor's top-level fields.
 */
final class Editor_Saved_Fields_Test extends WPTestCase {
	/**
	 * @after
	 */
	public function reset_request(): void {
		unset( $_POST['post_ID'], $_POST['venue'], $_POST['organizer'], $_REQUEST['venue'], $_REQUEST['organizer'] );
	}

	public function linked_post_provider(): Generator {
		yield 'venue' => [ TEC::VENUE_POST_TYPE, 'venue', '_VenuePhone', 'Venue' ];
		yield 'organizer' => [ TEC::ORGANIZER_POST_TYPE, 'organizer', '_OrganizerPhone', 'Organizer' ];
	}

	/**
	 * @test
	 * @dataProvider linked_post_provider
	 */
	public function it_should_keep_the_status_of_a_draft_its_author_cannot_publish( string $post_type, string $form, string $phone_meta_key ): void {
		$phone   = '555-0101';
		$post_id = $this->create_linked_post_as( 'contributor', $post_type, 'draft' );

		$this->save_editor(
			$post_id,
			$form,
			[
				'post_status' => 'publish',
				'Phone'       => $phone,
			]
		);

		$this->assertSame( 'draft', get_post_status( $post_id ) );
		$this->assertSame( $phone, get_post_meta( $post_id, $phone_meta_key, true ) );
	}

	/**
	 * @test
	 * @dataProvider linked_post_provider
	 */
	public function it_should_keep_the_status_of_a_draft_its_author_can_publish( string $post_type, string $form ): void {
		$post_id = $this->create_linked_post_as( 'administrator', $post_type, 'draft' );

		$this->save_editor( $post_id, $form, [ 'post_status' => 'publish' ] );

		$this->assertSame( 'draft', get_post_status( $post_id ) );
	}

	/**
	 * @test
	 * @dataProvider linked_post_provider
	 */
	public function it_should_keep_the_author( string $post_type, string $form ): void {
		$post_id    = $this->create_linked_post_as( 'contributor', $post_type, 'draft' );
		$author_id  = get_current_user_id();
		$other_user = static::factory()->user->create( [ 'role' => 'subscriber' ] );

		$this->save_editor( $post_id, $form, [ 'post_author' => $other_user ] );

		$this->assertEquals( $author_id, get_post_field( 'post_author', $post_id ) );
	}

	/**
	 * @test
	 * @dataProvider linked_post_provider
	 */
	public function it_should_keep_the_post_date( string $post_type, string $form ): void {
		$post_date = '2020-02-02 10:00:00';
		$post_id   = $this->create_linked_post_as(
			'administrator',
			$post_type,
			'publish',
			[
				'post_date'     => $post_date,
				'post_date_gmt' => get_gmt_from_date( $post_date ),
			]
		);

		$this->save_editor(
			$post_id,
			$form,
			[
				'post_date'     => '2021-03-03 11:00:00',
				'post_date_gmt' => '2021-03-03 11:00:00',
			]
		);

		$this->assertSame( $post_date, get_post_field( 'post_date', $post_id ) );
	}

	/**
	 * @test
	 * @dataProvider linked_post_provider
	 */
	public function it_should_keep_the_title_the_content_and_the_excerpt( string $post_type, string $form, string $phone_meta_key, string $name_field ): void {
		$phone   = '555-0105';
		$record  = [
			'post_title'   => 'Riverside Hall',
			'post_content' => 'Doors open at seven.',
			'post_excerpt' => 'By the river.',
		];
		$post_id = $this->create_linked_post_as( 'contributor', $post_type, 'draft', $record );

		$this->save_editor(
			$post_id,
			$form,
			[
				$name_field   => 'Another name',
				'Description' => 'Another description.',
				'Excerpt'     => 'Another excerpt.',
				'Phone'       => $phone,
			]
		);

		foreach ( $record as $field => $value ) {
			$this->assertSame( $value, get_post_field( $field, $post_id ) );
		}
		$this->assertSame( $phone, get_post_meta( $post_id, $phone_meta_key, true ) );
	}

	/**
	 * @test
	 */
	public function it_should_pass_fields_added_to_the_venue_meta_box_to_the_updated_action(): void {
		$added_fields = [
			'OverwriteCoords' => 'true',
			'Lat'             => '40.7128',
			'Lng'             => '-74.0060',
		];
		$post_id      = $this->create_linked_post_as( 'administrator', TEC::VENUE_POST_TYPE, 'publish' );
		$updated_with = [];
		$capture      = static function ( $venue_id, $data ) use ( &$updated_with ) {
			$updated_with = $data;
		};
		add_action( 'tribe_events_venue_updated', $capture, 10, 2 );

		$this->save_editor( $post_id, 'venue', $added_fields );

		remove_action( 'tribe_events_venue_updated', $capture, 10 );
		$this->assertSame( $added_fields, array_intersect_key( $updated_with, $added_fields ) );
	}

	/**
	 * @test
	 */
	public function it_should_store_the_venue_fields_the_form_renders(): void {
		$fields  = [
			'Address' => '742 Evergreen Terrace',
			'City'    => 'Springfield',
			'Zip'     => '97403',
			'Phone'   => '555-0102',
			'URL'     => 'https://venue.example.com',
		];
		$post_id = $this->create_linked_post_as( 'contributor', TEC::VENUE_POST_TYPE, 'draft' );

		$this->save_editor( $post_id, 'venue', $fields );

		foreach ( $fields as $field => $value ) {
			$this->assertSame( $value, get_post_meta( $post_id, '_Venue' . $field, true ) );
		}
	}

	/**
	 * @test
	 */
	public function it_should_store_the_organizer_fields_the_form_renders(): void {
		$fields  = [
			'Phone'   => '555-0103',
			'Website' => 'https://organizer.example.com',
			'Email'   => 'organizer@example.com',
		];
		$post_id = $this->create_linked_post_as( 'contributor', TEC::ORGANIZER_POST_TYPE, 'draft' );

		$this->save_editor( $post_id, 'organizer', $fields );

		foreach ( $fields as $field => $value ) {
			$this->assertSame( $value, get_post_meta( $post_id, '_Organizer' . $field, true ) );
		}
	}

	/**
	 * @test
	 * @dataProvider linked_post_provider
	 */
	public function it_should_store_nothing_when_the_form_key_is_not_a_list_of_fields( string $post_type, string $form, string $phone_meta_key ): void {
		$phone       = '555-0104';
		$meta_prefix = str_replace( 'Phone', '', $phone_meta_key );
		$post_id     = $this->create_linked_post_as( 'administrator', $post_type, 'draft' );
		update_post_meta( $post_id, $phone_meta_key, $phone );

		$this->save_editor( $post_id, $form, 'post_status=publish' );

		$this->assertSame( 'draft', get_post_status( $post_id ) );
		$this->assertSame( $phone, get_post_meta( $post_id, $phone_meta_key, true ) );
		/* A value that was not a list used to be stored as one field, under the key 0. */
		$this->assertFalse( metadata_exists( 'post', $post_id, $meta_prefix . '0' ) );
	}

	/**
	 * @test
	 * @dataProvider linked_post_provider
	 */
	public function it_should_store_the_posted_fields_when_the_request_holds_other_ones( string $post_type, string $form, string $phone_meta_key ): void {
		$phone   = '555-0107';
		$post_id = $this->create_linked_post_as( 'administrator', $post_type, 'draft' );
		/* $_REQUEST is filled before save_post, so a rewrite of $_POST does not reach it. */
		$_REQUEST[ $form ] = [ 'Phone' => '555-0108' ];

		$this->save_editor( $post_id, $form, [ 'Phone' => $phone ] );

		$this->assertSame( $phone, get_post_meta( $post_id, $phone_meta_key, true ) );
	}

	/**
	 * @test
	 */
	public function it_should_keep_the_venue_map_settings_when_the_form_key_is_not_a_list_of_fields(): void {
		$post_id = $this->create_linked_post_as( 'administrator', TEC::VENUE_POST_TYPE, 'draft' );
		update_post_meta( $post_id, '_VenueShowMap', 'true' );
		update_post_meta( $post_id, '_VenueShowMapLink', 'true' );

		$this->save_editor( $post_id, 'venue', 'Phone=555-0106' );

		$this->assertSame( 'true', get_post_meta( $post_id, '_VenueShowMap', true ) );
		$this->assertSame( 'true', get_post_meta( $post_id, '_VenueShowMapLink', true ) );
	}

	private function create_linked_post_as( string $role, string $post_type, string $status, array $overrides = [] ): int {
		$user_id = static::factory()->user->create( [ 'role' => $role ] );
		wp_set_current_user( $user_id );

		return static::factory()->post->create(
			array_merge(
				[
					'post_type'   => $post_type,
					'post_status' => $status,
					'post_author' => $user_id,
				],
				$overrides
			)
		);
	}

	/**
	 * Submits the editor's meta box the way the edit screen does: slashed, under the form's own key.
	 *
	 * @param array<string,string|int>|string $fields The value of the form's key in the request.
	 */
	private function save_editor( int $post_id, string $form, $fields ): void {
		$_POST['post_ID'] = $post_id;
		$_POST[ $form ]   = wp_slash( $fields );

		$handler = 'venue' === $form ? 'save_venue_data' : 'save_organizer_data';
		TEC::instance()->$handler( $post_id, get_post( $post_id ) );
	}
}

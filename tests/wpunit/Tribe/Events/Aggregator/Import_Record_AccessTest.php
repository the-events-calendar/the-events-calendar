<?php

namespace Tribe\Events\Aggregator;

use Prophecy\Argument;
use RuntimeException;
use Tribe\Events\Test\Testcases\Aggregator\V1\Aggregator_TestCase;
use Tribe\Events\Test\Traits\Aggregator\AggregatorMaker;
use Tribe\Events\Test\Traits\Aggregator\RecordMaker;
use Tribe\Tests\Traits\With_Uopz;
use Tribe__Events__Aggregator__Record__Abstract as Record;
use Tribe__Events__Aggregator__Records as Records;
use Tribe__Events__Aggregator__Service as Service;
use Tribe__Events__Aggregator__Tabs__New as New_Tab;

final class Import_Record_AccessTest extends Aggregator_TestCase {
	use RecordMaker;
	use AggregatorMaker;
	use With_Uopz;

	/**
	 * The service registered before the test replaced it.
	 *
	 * @var Service
	 */
	private $service_backup;

	/**
	 * The import IDs whose data was requested from the service during the test.
	 *
	 * @var array<string>
	 */
	private $fetched_import_ids = [];

	/**
	 * The request method before the test changed it.
	 *
	 * @var string|null
	 */
	private $request_method_backup;

	/**
	 * Whether the submitted options were saved to the record before the test stopped the import.
	 *
	 * @var bool
	 */
	private $reached_finalize = false;

	public function setUp() {
		parent::setUp();

		$this->request_method_backup = $_SERVER['REQUEST_METHOD'] ?? null;
		$this->reached_finalize      = false;

		$this->service_backup     = tribe( 'events-aggregator.service' );
		$this->fetched_import_ids = [];
		$fetched_import_ids       = &$this->fetched_import_ids;

		$service = $this->prophesize( Service::class );
		$service->api()->willReturn( true );
		$service->is_over_limit( true )->willReturn( false );
		// Answers with the fallback message it is given, the most a response could carry.
		$service->get_service_message( Argument::cetera() )->will(
			function ( array $args ) {
				return $args[2] ?? '';
			}
		);
		$service->get_import( Argument::cetera() )->will(
			function ( array $args ) use ( &$fetched_import_ids ) {
				$fetched_import_ids[] = $args[0];

				return (object) [
					'status'       => 'success',
					'message_code' => 'success',
					'message'      => 'Fetched',
					'data'         => (object) [
						'import_id'   => $args[0],
						'source_name' => 'Calendar named by the service',
						'events'      => [],
					],
				];
			}
		);
		tribe_register( 'events-aggregator.service', $service->reveal() );
		tribe_register( 'events-aggregator.main', $this->make_aggregator_instance() );
	}

	public function tearDown() {
		unset( $_REQUEST['import_id'], $_REQUEST['tribe_aggregator_nonce'], $_POST['aggregator'], $_SERVER['REQUEST_METHOD'] );

		if ( null !== $this->request_method_backup ) {
			$_SERVER['REQUEST_METHOD'] = $this->request_method_backup;
		}

		wp_set_current_user( 0 );
		tribe_register( 'events-aggregator.service', $this->service_backup );
		$this->restore_aggregator();

		parent::tearDown();
	}

	/**
	 * @test
	 */
	public function should_return_a_record_the_user_created() {
		$record = $this->make_record_as( 'author', 'import-of-the-author' );

		$resolved = Records::instance()->get_editable_by_import_id( 'import-of-the-author' );

		$this->assertInstanceOf( Record::class, $resolved );
		$this->assertSame( $record->id, $resolved->id );
	}

	/**
	 * @test
	 */
	public function should_return_another_users_record_to_a_user_who_may_edit_others_records() {
		$record = $this->make_record_as( 'author', 'import-of-the-author' );
		$this->become( 'editor' );

		$resolved = Records::instance()->get_editable_by_import_id( 'import-of-the-author' );

		$this->assertInstanceOf( Record::class, $resolved );
		$this->assertSame( $record->id, $resolved->id );
	}

	/**
	 * @test
	 */
	public function should_report_a_record_the_user_cannot_edit_as_an_unknown_import_id() {
		$this->make_record_as( 'editor', 'import-of-the-editor' );
		$this->become( 'author' );

		$not_editable = Records::instance()->get_editable_by_import_id( 'import-of-the-editor' );
		$unknown      = Records::instance()->get_editable_by_import_id( 'import-that-does-not-exist' );

		$this->assertWPError( $not_editable );
		$this->assertWPError( $unknown );
		$this->assertSame( $unknown->get_error_code(), $not_editable->get_error_code() );
	}

	/**
	 * @test
	 */
	public function should_only_return_a_record_whose_origin_is_the_requested_one() {
		$record = $this->make_record_as( 'author', 'import-of-the-author' );

		$same_origin  = Records::instance()->get_editable_by_import_id( 'import-of-the-author', $record->origin );
		$other_origin = Records::instance()->get_editable_by_import_id( 'import-of-the-author', 'not-' . $record->origin );

		$this->assertInstanceOf( Record::class, $same_origin );
		$this->assertWPError( $other_origin );
	}

	/**
	 * @test
	 */
	public function should_finalize_an_import_the_user_created() {
		$record      = $this->make_record_as( 'author', 'import-of-the-author' );
		$post_status = 'draft';

		$reached_finalize = $this->finalize_import(
			[
				'import_id'   => 'import-of-the-author',
				'origin'      => $record->origin,
				'post_status' => $post_status,
			]
		);

		$this->assertTrue( $reached_finalize );
		$this->assertSame( $post_status, Records::instance()->get_by_post_id( $record->id )->meta['post_status'] );
	}

	/**
	 * @test
	 */
	public function should_not_finalize_an_import_the_user_cannot_edit() {
		$record = $this->make_record_as( 'editor', 'import-of-the-editor' );
		$this->become( 'author' );

		$reached_finalize = $this->finalize_import(
			[
				'import_id'   => 'import-of-the-editor',
				'origin'      => $record->origin,
				'post_status' => 'draft',
			]
		);

		$this->assertFalse( $reached_finalize );
		$this->assert_record_is_unchanged( $record );
	}

	/**
	 * @test
	 */
	public function should_not_finalize_an_import_submitted_with_another_origin() {
		$record = $this->make_record_as( 'author', 'import-of-the-author' );

		$reached_finalize = $this->finalize_import(
			[
				'import_id'   => 'import-of-the-author',
				'origin'      => 'not-' . $record->origin,
				'post_status' => 'draft',
			]
		);

		$this->assertFalse( $reached_finalize );
		$this->assert_record_is_unchanged( $record );
	}

	/**
	 * @return array<string, array{string, string}> The record's type and the type the import is submitted as.
	 */
	public function import_type_mismatch_provider(): array {
		return [
			'one-time import submitted as scheduled' => [ 'manual', 'schedule' ],
			'scheduled import submitted as one-time' => [ 'schedule', 'manual' ],
		];
	}

	/**
	 * @test
	 * @dataProvider import_type_mismatch_provider
	 */
	public function should_not_finalize_an_import_submitted_with_another_type( string $record_type, string $submitted_type ) {
		$record = $this->make_record_as( 'author', 'import-of-the-author' );
		$record->update_meta( 'type', $record_type );
		$record = Records::instance()->get_by_post_id( $record->id );

		$reached_finalize = $this->finalize_import(
			[
				'import_id'   => 'import-of-the-author',
				'origin'      => $record->origin,
				'import_type' => $submitted_type,
				'post_status' => 'draft',
			]
		);

		$this->assertFalse( $reached_finalize );
		$this->assert_record_is_unchanged( $record );
	}

	/**
	 * @test
	 */
	public function should_not_finalize_an_import_that_was_already_finalized() {
		$record = $this->make_record_as( 'author', 'import-of-the-author' );
		$record->finalize();

		$reached_finalize = $this->finalize_import(
			[
				'import_id'   => 'import-of-the-author',
				'origin'      => $record->origin,
				'post_status' => 'draft',
			]
		);

		$this->assertFalse( $reached_finalize );
		$this->assert_record_is_unchanged( $record );
	}

	/**
	 * @test
	 */
	public function should_answer_with_an_error_when_the_submitted_import_is_not_finalized() {
		$record = $this->make_record_as( 'editor', 'import-of-the-editor' );
		$this->become( 'author' );

		$response = $this->submit_import( 'import-of-the-editor', $record );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'error:create-import-failed', $response['data']->message_code );
		$this->assertStringNotContainsString( 'import-of-the-editor', $response['data']->message );
		$this->assert_record_is_unchanged( $record );
	}

	/**
	 * @test
	 */
	public function should_answer_with_an_error_when_the_schedule_of_the_import_is_not_created() {
		$record = $this->make_record_as( 'author', 'import-of-the-author' );
		$record->update_meta( 'type', 'schedule' );
		$record->update_meta( 'frequency', 'frequency-that-is-not-registered' );

		$response = $this->submit_import( 'import-of-the-author', $record );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'error:create-import-failed', $response['data']->message_code );
	}

	/**
	 * @test
	 * @dataProvider import_type_mismatch_provider
	 */
	public function should_answer_with_an_error_when_the_import_is_submitted_with_another_type( string $record_type, string $submitted_type ) {
		$record = $this->make_record_as( 'author', 'import-of-the-author' );
		$record->update_meta( 'type', $record_type );
		$record = Records::instance()->get_by_post_id( $record->id );
		$this->stop_before_the_import_is_processed();

		$response = $this->submit_import( 'import-of-the-author', $record, $submitted_type );

		$this->assertFalse( $this->reached_finalize );
		$this->assertFalse( $response['success'] );
		$this->assertSame( 'error:create-import-failed', $response['data']->message_code );
		$this->assert_record_is_unchanged( $record );
	}

	/**
	 * @test
	 */
	public function should_finalize_a_scheduled_import_submitted_as_scheduled() {
		$record = $this->make_record_as( 'author', 'import-of-the-author' );
		$record->update_meta( 'type', 'schedule' );
		$record = Records::instance()->get_by_post_id( $record->id );
		$this->stop_before_the_import_is_processed();

		$this->submit_import( 'import-of-the-author', $record, 'schedule' );

		$this->assertTrue( $this->reached_finalize );
	}

	/**
	 * @test
	 */
	public function should_fetch_the_data_of_an_import_the_user_created() {
		$record = $this->make_record_as( 'author', 'import-of-the-author' );

		$response = $this->fetch_import( 'import-of-the-author' );

		$this->assertTrue( $response['success'] );
		$this->assertSame( $record->origin, $response['data']->data->origin );
		$this->assertSame( [ 'import-of-the-author' ], $this->fetched_import_ids );
	}

	/**
	 * @test
	 */
	public function should_not_fetch_the_data_of_an_import_the_user_cannot_edit() {
		$record = $this->make_record_as( 'editor', 'import-of-the-editor' );
		$this->become( 'author' );

		$response = $this->fetch_import( 'import-of-the-editor' );

		$this->assertFalse( $response['success'] );
		$this->assertWPError( $response['data'] );
		$this->assertSame( [], $this->fetched_import_ids );
		$this->assert_record_is_unchanged( $record );
	}

	/**
	 * Switches the current user to a new user with the given role.
	 *
	 * @param string $role The role of the new user.
	 */
	private function become( string $role ): void {
		wp_set_current_user( $this->factory()->user->create( [ 'role' => $role ] ) );
	}

	/**
	 * Creates an import record as a new user with the given role, who stays the current user.
	 *
	 * @param string $role      The role of the user creating the record.
	 * @param string $import_id The import ID of the record.
	 *
	 * @return Record The created record.
	 */
	private function make_record_as( string $role, string $import_id ): Record {
		$this->become( $role );

		return $this->make_manual_record( $import_id );
	}

	/**
	 * Submits an import for finalization, stopping where the import would start to be processed.
	 *
	 * @param array{import_id: string, origin: string, import_type?: string, post_status: string} $data The submitted import options.
	 *
	 * @return bool Whether the submitted options were saved to the record.
	 */
	private function finalize_import( array $data ): bool {
		$this->stop_before_the_import_is_processed();

		try {
			New_Tab::instance()->handle_import_finalize( $data );
		} catch ( RuntimeException $stopped ) {
			return $this->reached_finalize;
		}

		return $this->reached_finalize;
	}

	/**
	 * Stops a finalized import once its submitted options are saved, recording that it got there.
	 */
	private function stop_before_the_import_is_processed(): void {
		add_action(
			'tribe_events_aggregator_tabs_new_handle_import_finalize',
			function () {
				$this->reached_finalize = true;

				throw new RuntimeException( 'Stop before the import is processed.' );
			}
		);
	}

	/**
	 * Requests the data of an import as the current user, capturing the JSON response that ends the request.
	 *
	 * @param string $import_id The requested import ID.
	 *
	 * @return array{success: bool, data: mixed} The captured response.
	 */
	private function fetch_import( string $import_id ): array {
		$_REQUEST['import_id']              = $import_id;
		$_REQUEST['tribe_aggregator_nonce'] = wp_create_nonce( 'tribe-aggregator-ajax-nonce' );

		return $this->capture_json_response( [ New_Tab::instance(), 'ajax_fetch_import' ] );
	}

	/**
	 * Submits the import form for an import as the current user, capturing the JSON response that ends the request.
	 *
	 * @param string      $import_id   The submitted import ID.
	 * @param Record      $record      The record whose origin and source the form is submitted with.
	 * @param string|null $import_type The submitted import type; `null` submits the record's own type.
	 *
	 * @return array{success: bool, data: mixed} The captured response.
	 */
	private function submit_import( string $import_id, Record $record, ?string $import_type = null ): array {
		$this->set_const_value( 'DOING_AJAX', true );
		$_SERVER['REQUEST_METHOD']          = 'POST';
		$_REQUEST['tribe_aggregator_nonce'] = wp_create_nonce( 'tribe-aggregator-save-import' );
		$_POST['aggregator']                = [
			'action'        => 'new',
			'origin'        => $record->origin,
			'import_id'     => $import_id,
			$record->origin => [
				'source'      => $record->meta['source'],
				'import_type' => $import_type ?? ( $record->meta['type'] ?? 'manual' ),
			],
		];

		return $this->capture_json_response( [ New_Tab::instance(), 'ajax_create_import' ] );
	}

	/**
	 * Runs a request handler, capturing the JSON response that ends the request.
	 *
	 * @param callable $handler The request handler.
	 *
	 * @return array{success: bool, data: mixed} The captured response.
	 */
	private function capture_json_response( callable $handler ): array {
		$response = [];
		$respond  = static function ( bool $success ) use ( &$response ) {
			return static function ( $data = null ) use ( &$response, $success ) {
				$response = [
					'success' => $success,
					'data'    => $data,
				];

				throw new RuntimeException( 'The JSON response ends the request.' );
			};
		};
		$this->set_fn_return( 'wp_send_json_error', $respond( false ), true );
		$this->set_fn_return( 'wp_send_json_success', $respond( true ), true );

		try {
			$handler();
		} catch ( RuntimeException $ended ) {
			return $response;
		}

		return $response;
	}

	/**
	 * @param Record $record The record as it was created.
	 */
	private function assert_record_is_unchanged( Record $record ): void {
		$stored = Records::instance()->get_by_post_id( $record->id );

		$this->assertEquals( $record->meta, $stored->meta );
		$this->assertSame( $record->post->post_status, $stored->post->post_status );
	}
}

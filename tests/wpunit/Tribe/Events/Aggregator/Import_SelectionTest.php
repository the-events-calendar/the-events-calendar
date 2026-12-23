<?php

namespace Tribe\Events\Aggregator;

use RuntimeException;
use Tribe\Events\Test\Testcases\Aggregator\V1\Aggregator_TestCase;
use Tribe\Events\Test\Traits\Aggregator\RecordMaker;
use Tribe__Events__Aggregator__Record__Abstract as Record;
use Tribe__Events__Aggregator__Records as Records;
use Tribe__Events__Aggregator__Tabs__New as New_Tab;

final class Import_SelectionTest extends Aggregator_TestCase {
	use RecordMaker;

	public function setUp() {
		parent::setUp();

		wp_set_current_user( $this->factory()->user->create( [ 'role' => 'author' ] ) );
	}

	public function tearDown() {
		wp_set_current_user( 0 );

		parent::tearDown();
	}

	/**
	 * @test
	 */
	public function should_save_the_selected_events_as_a_list() {
		$record = $this->make_manual_record( 'selected-import' );

		$this->finalize( $record, '["event-1","event-2"]' );

		$this->assertSame( [ 'event-1', 'event-2' ], $this->reload( $record )->meta['ids_to_import'] );
	}

	/**
	 * @return array<string, array{string|array<string>}> A submitted selection that is not a JSON list.
	 */
	public function selection_that_is_not_a_list_provider(): array {
		return [
			'text'   => [ wp_json_encode( serialize( [ 'event-1' ] ) ) ],
			'number' => [ '42' ],
			'all'    => [ 'all' ],
			'fields' => [ [ 'event-1' ] ],
		];
	}

	/**
	 * @test
	 * @dataProvider selection_that_is_not_a_list_provider
	 */
	public function should_import_every_event_when_the_submitted_selection_is_not_a_list( $selected_rows ) {
		$record = $this->make_manual_record( 'selected-import' );

		$this->finalize( $record, $selected_rows );
		$record = $this->reload( $record );
		$record->update_meta( 'finalized', true );

		$events = $record->prep_import_data( $this->import_data() );

		$this->assertSame( [ 'event-1', 'event-2' ], wp_list_pluck( $events, 'uid' ) );
	}

	/**
	 * @test
	 */
	public function should_import_only_the_selected_events() {
		$record = $this->make_manual_record( 'selected-import', [ 'finalized' => true ] );
		$record->update_meta( 'ids_to_import', [ 'event-2' ] );

		$events = $this->reload( $record )->prep_import_data( $this->import_data() );

		$this->assertSame( [ 'event-2' ], wp_list_pluck( $events, 'uid' ) );
	}

	/**
	 * @test
	 */
	public function should_import_no_event_when_the_saved_selection_is_not_a_list() {
		$record = $this->make_manual_record( 'selected-import', [ 'finalized' => true ] );
		$record->update_meta( 'ids_to_import', serialize( [ 'event-1' ] ) );

		$events = $this->reload( $record )->prep_import_data( $this->import_data() );

		$this->assertSame( [], $events );
	}

	/**
	 * Submits the import's options with the given selection, stopping once they are saved.
	 *
	 * @param Record $record        The previewed import.
	 * @param string|array<string> $selected_rows The submitted selection; WordPress slashes it as it slashes all request data.
	 */
	private function finalize( Record $record, $selected_rows ): void {
		add_action(
			'tribe_events_aggregator_tabs_new_handle_import_finalize',
			static function (): void {
				throw new RuntimeException( 'Stop before the import is processed.' );
			}
		);

		try {
			New_Tab::instance()->handle_import_finalize(
				[
					'import_id'     => $record->meta['import_id'],
					'origin'        => $record->origin,
					'post_status'   => 'draft',
					'selected_rows' => wp_slash( $selected_rows ),
				]
			);
		} catch ( RuntimeException $stopped ) {
			return;
		}

		$this->fail( 'The import options were not saved.' );
	}

	/**
	 * @param Record $record The record to read again.
	 *
	 * @return Record The record as stored.
	 */
	private function reload( Record $record ): Record {
		return Records::instance()->get_by_post_id( $record->id );
	}

	/**
	 * @return object The service's data for an import of two events.
	 */
	private function import_data() {
		return (object) [
			'data' => (object) [
				'events' => [
					(object) [ 'uid' => 'event-1' ],
					(object) [ 'uid' => 'event-2' ],
				],
			],
		];
	}
}

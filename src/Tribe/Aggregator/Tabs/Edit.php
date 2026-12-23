<?php

use TEC\Events\Traits\Can_Edit_Events;

class Tribe__Events__Aggregator__Tabs__Edit extends Tribe__Events__Aggregator__Tabs__Abstract {

	use Can_Edit_Events;

	/**
	 * Static Singleton Holder
	 *
	 * @var self|null
	 */
	private static $instance;

	public $priority = 10;

	/**
	 * Static Singleton Factory Method
	 *
	 * @return self
	 */
	public static function instance() {
		if ( empty( self::$instance ) ) {
			self::$instance = new self;
		}

		return self::$instance;
	}

	public function __construct() {
		// Setup Abstract hooks
		parent::__construct();

		add_action( 'wp_ajax_tribe_aggregator_preview_import', [ $this, 'ajax_preview_import' ] );

		add_action( 'tribe_aggregator_page_request', [ $this, 'deny_access_without_edit_permission' ], 5 );
		add_action( 'tribe_aggregator_page_request', [ $this, 'handle_submit' ] );
	}

	/**
	 * Refuses the Edit tab request unless it names an import record the current user can edit.
	 *
	 * It runs on the page request, before any output, so the record's settings never reach the page.
	 *
	 * @since 6.18.7
	 *
	 * @return void
	 */
	public function deny_access_without_edit_permission(): void {
		if ( ! $this->is_active() ) {
			return;
		}

		$record = Tribe__Events__Aggregator__Records::instance()->get_editable_by_post_id( tec_get_request_var( 'id', 0 ) );

		if ( ! tribe_is_error( $record ) ) {
			return;
		}

		wp_die(
			esc_html__( 'You do not have permission to edit this import.', 'the-events-calendar' ),
			'',
			403
		);
	}

	public function enqueue_media() {
		if ( ! $this->is_active() ) {
			return;
		}

		wp_enqueue_media();
	}

	public function is_visible() {
		return true;
	}

	public function get_slug() {
		return 'edit';
	}

	public function get_label() {
		return esc_html__( 'Edit Import', 'the-events-calendar' );
	}

	public function handle_submit() {
		$this->messages = [
			'error',
			'success',
			'warning',
		];

		if ( empty( $_POST['aggregator']['action'] ) || 'edit' !== $_POST['aggregator']['action'] ) {
			return;
		}

		if ( ! $this->current_user_can_edit_events() ) {
			if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
				wp_send_json_error(
					[
						'message_code' => 'error:edit-import-denied',
						'message'      => __( 'You do not have permission to edit this import.', 'the-events-calendar' ),
					],
					403
				);
			}

			ob_start();
			?>
			<p>
				<?php esc_html_e( 'You do not have permission to edit this import.', 'the-events-calendar' ); ?>
			</p>
			<?php
			tribe_notice( 'tribe-aggregator-edit-import-denied', ob_get_clean(), 'type=error' );

			return;
		}

		$submission = parent::handle_submit();

		if ( empty( $submission['record'] ) || empty( $submission['post_data'] ) || empty( $submission['meta'] ) ) {
			return;
		}

		$record    = $submission['record'];
		$post_data = $submission['post_data'];
		$meta      = $submission['meta'];

		if ( ! empty( $post_data['post_id'] ) ) {
			$this->finalize_schedule_edit( $record, $post_data, $meta );
			return;
		}

		$post = $record->create( $meta['type'], [], $meta );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$result = $record->queue_import();

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		return $result;
	}

	/**
	 * Finalizes the saving of a scheduled import
	 *
	 * @param Tribe__Events__Aggregator__Record__Abstract $record Record object
	 * @param array $post_data Massaged POSTed data
	 * @param array $meta Meta to be saved to the schedule
	 */
	public function finalize_schedule_edit( $record, $post_data, $meta ) {
		$this->messages = [
			'error'   => [],
			'success' => [],
			'warning' => [],
		];

		$meta['post_status'] = empty( $post_data['post_status'] ) ? 'draft' : $post_data['post_status'];
		$meta['category'] = Tribe__Utils__Array::get( $post_data, 'category', null );

		$result = $record->save( $post_data['post_id'], [], $meta );

		if ( is_wp_error( $result ) ) {
			$this->messages['error'][] = $result->get_error_message();

			ob_start();
			?>
			<p>
				<?php echo implode( ' ', $this->messages['error'] ); ?>
			</p>
			<?php

			$html = ob_get_clean();

			tribe_notice( 'tribe-aggregator-schedule-edit-failed', $html, 'type=error' );
			return $result;
		}

		$this->messages['success'][] = esc_html__( 'Scheduled import was successfully updated.', 'the-events-calendar' );

		ob_start();
		?>
		<p>
			<?php echo implode( ' ', $this->messages['success'] ); ?>
			<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . Tribe__Events__Main::POSTTYPE . '&page=aggregator&tab=scheduled' ) ); ?>" ><?php esc_html_e( 'View All Scheduled Imports', 'the-events-calendar' ); ?></a>
		</p>
		<?php

		$html = ob_get_clean();

		$this->messages['success'][] = __( 'Your Scheduled Import has been updated!', 'the-events-calendar' );
		tribe_notice( 'tribe-aggregator-schedule-edit-complete', $html, 'type=success' );

		return $result;
	}


	/**
	 * Handles the previewing of a scheduled import edit
	 */
	public function ajax_preview_import() {
		$this->validate_nonce( 'tribe-aggregator-save-import' );

		if ( ! $this->current_user_can_edit_events() ) {
			wp_send_json_error(
				[
					'message_code' => 'error:create-import-failed',
					'message'      => __( 'You do not have permission to create an import.', 'the-events-calendar' ),
				],
				403
			);
		}

		$result = $this->handle_submit();

		if ( is_wp_error( $result ) ) {
			$result = (object) [
				'message_code' => $result->get_error_code(),
				'message'      => $result->get_error_message(),
			];
			wp_send_json_error( $result );
		}

		wp_send_json_success( $result );
	}
}

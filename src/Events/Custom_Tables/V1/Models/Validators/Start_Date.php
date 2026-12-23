<?php
/**
 * Validates a Start Date UTC input.
 *
 * @since   6.0.0
 *
 * @package TEC\Events\Custom_Tables\V1\Models\Validators
 */

namespace TEC\Events\Custom_Tables\V1\Models\Validators;

use TEC\Events\Custom_Tables\V1\Models\Model;
use Tribe__Date_Utils as Dates;

/**
 * Class Start_Date_UTC
 *
 * @since   6.0.0
 *
 * @package TEC\Events\Custom_Tables\V1\Models\Validators
 */
class Start_Date extends Validator {

	/**
	 * @var Valid_Date
	 */
	private $date_validator;
	/**
	 * @var Range_Dates
	 */
	private $range_dates;

	public function __construct( Valid_Date $date_validator, Range_Dates $range_dates ) {
		$this->date_validator = $date_validator;
		$this->range_dates    = $range_dates;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 6.18.7 Compares the dates in the Event timezone.
	 */
	public function validate( Model $model, $name, $value ) {

		if ( ! $this->date_validator->validate( $model, 'start_date', $value ) ) {
			$this->add_error_message( 'The start_date is not a valid date.' );

			return false;
		}

		// THere's no end date this can be considered valid.
		if ( empty( $model->end_date ) ) {
			return true;
		}

		// The end date exists but is not valid.
		if ( ! $this->date_validator->validate( $model, 'end_date', $model->end_date ) ) {
			return true;
		}

		$timezone = $this->range_dates->get_model_timezone( $model );
		$start    = Dates::build_date_object( $model->start_date, $timezone );
		$end      = Dates::build_date_object( $model->end_date, $timezone );

		if ( $this->range_dates->compare( $start, $end ) ) {
			return true;
		}

		$this->add_error_message( 'The start_date should happen before the end_date' );

		return false;
	}
}

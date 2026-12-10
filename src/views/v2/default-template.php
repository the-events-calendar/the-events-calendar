<?php
/**
 * View: Default Template for Events
 *
 * Override this template in your own theme by creating a file at:
 * [your-theme]/tribe/events/v2/default-template.php
 *
 * See more documentation about our views templating system.
 *
 * @link http://evnt.is/1aiy
 *
 * @version 6.18.6
 *
 * @since 6.18.6 Added an ABSPATH check, so a direct request exits instead of causing a fatal error.
 */

use Tribe\Events\Views\V2\Template_Bootstrap;

defined( 'ABSPATH' ) || exit;

get_header();

echo tribe( Template_Bootstrap::class )->get_view_html();

get_footer();

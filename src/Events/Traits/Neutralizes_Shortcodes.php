<?php
/**
 * Encodes shortcode brackets in rendered view HTML.
 *
 * @since 6.18.4.1
 *
 * @package TEC\Events\Traits
 */

namespace TEC\Events\Traits;

use TEC\Events\Views\Embedded_View_Safety;
use Tribe__Editor__Blocks__Abstract;

/**
 * Code that prints view HTML into post content passes it through `neutralize_shortcodes()`.
 *
 * @since 6.18.4.1
 * @since 6.18.5.1 Also used by the Calendar Embeds page; the work moved to `Embedded_View_Safety`.
 */
trait Neutralizes_Shortcodes {
	/**
	 * Encodes the bracket that opens each registered shortcode in the view HTML.
	 *
	 * @since 6.18.3.1
	 * @since 6.18.4.1 Moved from the Archive Events block to a trait shared by the event blocks.
	 * @since 6.18.5.1 Delegates to `Embedded_View_Safety`; a failed check logs the class and, for a block, its name.
	 *
	 * @param string $html The rendered view HTML.
	 *
	 * @return string The HTML with its shortcode brackets encoded, or an empty string when the check fails.
	 */
	private function neutralize_shortcodes( string $html ): string {
		$log_context = [ 'source' => static::class ];

		if ( $this instanceof Tribe__Editor__Blocks__Abstract ) {
			$log_context['block'] = $this->name();
		}

		return tribe( Embedded_View_Safety::class )->neutralize_shortcodes( $html, $log_context );
	}
}

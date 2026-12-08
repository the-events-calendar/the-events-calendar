<?php
/**
 * Helpers for views rendered into post content.
 *
 * @since 6.18.5.1
 *
 * @package TEC\Events\Views
 */

namespace TEC\Events\Views;

use Tribe__Context as Context;

/**
 * Prepares the context and the HTML of views rendered into post content.
 *
 * Other plugins may run with an older TEC, so they reach this class behind a `class_exists()` check.
 *
 * @since 6.18.5.1
 */
final class Embedded_View_Safety {
	/**
	 * Returns a copy of the context that does not read the view data sent with the request.
	 *
	 * A view rendered from its own arguments, such as an embed or a shortcode, does not take the request's
	 * `view_data`, which belongs to the AJAX navigation. The values the global context already read from it
	 * are dropped: `view_data` and every location reading it through `Context::LOCATION_FUNC` are read again
	 * on first use, after the caller has turned off the request readers.
	 *
	 * @since 6.18.5.1
	 *
	 * @param Context $context The context to copy.
	 *
	 * @return Context The copy, without the readers of the request's view data.
	 */
	public function without_request_view_data( Context $context ): Context {
		$locations = $context->get_locations();
		$overrides = [];

		/*
		 * `disable_read_from()` does not cover `Context::FUNC` readers, and a closure cannot be told apart from
		 * outside: these are the ones that read the request through `Utils\View::get_data()` or its `url`.
		 */
		foreach ( [ 'keyword', 'event_date', 'view_url', 'view_prev_url' ] as $key ) {
			$location = $locations[ $key ] ?? [];
			unset( $location['read'][ Context::FUNC ] );
			$overrides[ $key ] = $location;
		}

		$context = $context->add_locations( $overrides );

		$stale = array_merge( [ 'view_data' ], array_keys( $overrides ) );

		foreach ( $locations as $key => $location ) {
			if ( 'view_data' === ( $location['read'][ Context::LOCATION_FUNC ][0] ?? null ) ) {
				$stale[] = $key;
			}
		}

		foreach ( array_unique( $stale ) as $key ) {
			$context->refresh( $key );
		}

		return $context;
	}

	/**
	 * Encodes the bracket that opens each registered shortcode in the view HTML.
	 *
	 * In HTML `&#91;` displays as `[`; in script text (the view's JSON) `\u005b` parses as `[`.
	 *
	 * @since 6.18.5.1
	 *
	 * @param string              $html        The rendered view HTML.
	 * @param array<string,mixed> $log_context What the error log names when the check fails, such as the `source` class.
	 *
	 * @return string The HTML with its shortcode brackets encoded, or an empty string when the check fails.
	 */
	public function neutralize_shortcodes( string $html, array $log_context = [] ): string {
		global $shortcode_tags;

		if ( empty( $shortcode_tags ) || false === strpos( $html, '[' ) ) {
			return $html;
		}

		$tags    = implode( '|', array_map( static fn( $tag ) => preg_quote( $tag, '/' ), array_keys( $shortcode_tags ) ) );
		$pattern = '/\\[(?=\\/?(?:' . $tags . ')(?![\\w-]))/';
		$length  = strlen( $html );
		$offset  = 0;
		$result  = '';

		/*
		 * Scripts are found with a string scan, not a regex: matching a whole view JSON hits
		 * PCRE's backtrack limit at about 1 MB. Script text is not HTML, so it gets `\u005b`,
		 * which a script reads as `[`; `&#91;` would change the value.
		 */
		while ( $offset < $length ) {
			$start = stripos( $html, '<script', $offset );
			$end   = false === $start ? false : stripos( $html, '</script>', $start );

			if ( false === $end ) {
				$start = $length;
				$end   = $length;
			} else {
				$end += strlen( '</script>' );
			}

			$text   = preg_replace( $pattern, '&#91;', substr( $html, $offset, $start - $offset ) );
			$script = preg_replace( $pattern, '\\u005b', substr( $html, $start, $end - $start ) );

			if ( null === $text || null === $script ) {
				return $this->fail_shortcode_check( $log_context );
			}

			$result .= $text . $script;
			$offset  = $end;
		}

		return $result;
	}

	/**
	 * Logs a failed shortcode check and returns empty HTML.
	 *
	 * Printing part of the view would ship broken markup, so nothing is rendered.
	 *
	 * @since 6.18.5.1
	 *
	 * @param array<string,mixed> $log_context What the error log names, such as the `source` class.
	 *
	 * @return string An empty string.
	 */
	private function fail_shortcode_check( array $log_context ): string {
		$log_context['preg_error'] = preg_last_error();

		do_action( 'tribe_log', 'error', 'View HTML could not be checked for shortcodes.', $log_context );

		return '';
	}
}

<?php

abstract class Tribe__Events__REST__V1__Endpoints__Archive_Base
	extends Tribe__Events__REST__V1__Endpoints__Base {
	/**
	 * The maximum number of characters a linked post search may contain.
	 *
	 * @since 6.18.7
	 *
	 * @var int
	 */
	protected const SEARCH_MAX_LENGTH = 100;

	/**
	 * The maximum number of words a linked post search may contain.
	 *
	 * @since 6.18.7
	 *
	 * @var int
	 */
	protected const SEARCH_MAX_WORDS = 10;

	/**
	 * The minimum number of characters a word needs to be searched for; shorter words are ignored.
	 *
	 * @since 6.18.7
	 *
	 * @var int
	 */
	protected const SEARCH_MIN_WORD_LENGTH = 2;

	/**
	 * @var string The post type managed by this archive
	 */
	protected $post_type = '';

	/**
	 * @var array An array mapping the REST request supported query vars to the args used in a TEC WP_Query.
	 */
	protected $supported_query_vars = [];

	/**
	 * @var Tribe__Events__REST__Interfaces__Post_Repository
	 */
	protected $repository;

	/**
	 * @var Tribe__Events__Validator__Interface
	 */
	protected $validator;
	/**
	 * @var int The total number of posts according to the current request parameters and user access rights.
	 */
	protected $total;

	/**
	 * The password the request being handled carries, empty when it carries none.
	 *
	 * @since 6.18.7
	 *
	 * @var string
	 */
	protected $search_password = '';

	/**
	 * Tribe__Events__REST__V1__Endpoints__Archive_Event constructor.
	 *
	 * @param Tribe__REST__Messages_Interface                  $messages
	 * @param Tribe__Events__REST__Interfaces__Post_Repository $repository
	 * @param Tribe__Events__Validator__Interface              $validator
	 */
	public function __construct(
		Tribe__REST__Messages_Interface $messages,
		Tribe__Events__REST__Interfaces__Post_Repository $repository,
		Tribe__Events__Validator__Interface $validator
	) {
		parent::__construct( $messages );
		$this->repository = $repository;
		$this->validator = $validator;
	}

	/**
	 * Validates that an event ID parameter is a valid, existing event.
	 *
	 * @since 6.17.2
	 *
	 * @param mixed  $value      The parameter value to validate.
	 * @param string $param_name The parameter name, used in error messages.
	 *
	 * @return true|WP_Error True if valid, or WP_Error on failure.
	 */
	protected function validate_event_id_param( $value, $param_name ) {
		if ( ! $this->validator->is_event_id_format( $value ) ) {
			return new WP_Error(
				'rest-invalid-event-id',
				sprintf(
					/* translators: %s: The parameter name. */
					__( 'The "%s" parameter must be a valid numeric event ID.', 'the-events-calendar' ),
					$param_name
				),
				[ 'status' => 400 ]
			);
		}

		$event = get_post( (int) $value );
		if ( empty( $event ) || Tribe__Events__Main::POSTTYPE !== $event->post_type ) {
			return new WP_Error(
				'rest-invalid-event-id',
				sprintf(
					/* translators: %s: The parameter name. */
					__( 'The specified ID for the "%s" parameter is not a valid event.', 'the-events-calendar' ),
					$param_name
				),
				[ 'status' => 400 ]
			);
		}

		return true;
	}

	/**
	 * Parses the `per_page` argument from the request.
	 *
	 * @param int $per_page The `per_page` param provided by the request.
	 *
	 * @return bool|int The `per_page` argument provided in the request or `false` if not set.
	 */
	public function sanitize_per_page( $per_page ) {
		return ! empty( $per_page ) ?
			min( $this->get_max_posts_per_page(), intval( $per_page ) )
			: false;
	}

	/**
	 * Returns the maximum number of posts per page fetched via the REST API.
	 *
	 * @return int
	 */
	abstract public function get_max_posts_per_page();

	/**
	 * Returns the total number of pages depending on the `per_page` setting.
	 *
	 * @param int $total
	 * @param int $per_page
	 *
	 * @return int
	 */
	protected function get_total_pages( $total, $per_page = null ) {
		$per_page = $per_page ? $per_page : get_option( 'posts_per_page' );
		$total_pages = (int) $total > 0
			? (int) ceil( $total / $per_page )
			: 0;

		return $total_pages;
	}

	/**
	 * Returns the archive base REST URL
	 *
	 * @return string
	 */
	abstract protected function get_base_rest_url();

	/**
	 * Builds and returns the current rest URL depending on the query arguments.
	 *
	 * @param array $args
	 * @param array $extra_args
	 *
	 * @return string
	 */
	protected function get_current_rest_url( array $args = [], array $extra_args = [] ) {
		$url = $this->get_base_rest_url();

		$flipped = array_flip( $this->supported_query_vars );
		$values = array_intersect_key( $args, $flipped );
		$keys = array_intersect_key( $flipped, $values );

		if ( ! empty( $keys ) ) {
			$parameters = array_fill_keys( array_values( $keys ), '' );
			foreach ( $keys as $key => $value ) {
				$parameters[ $value ] = $args[ $key ];
			}

			// transform array arguments into CSV lists
			foreach ( $parameters as $key => &$value ) {
				if ( is_array( $value ) ) {
					$value = Tribe__Utils__Array::to_list( $value, ',' );
				}
			}

			$url = add_query_arg( $parameters, $url );
		}

		if ( ! empty( $extra_args ) ) {
			$url = add_query_arg( $extra_args, $url );
		}

		return $url;
	}

	/**
	 * Builds and returns the next page REST URL.
	 *
	 * @param string $rest_url
	 * @param int $page
	 *
	 * @return string
	 */
	protected function get_next_rest_url( $rest_url, $page ) {
		return add_query_arg( [ 'page' => $page + 1 ], remove_query_arg( 'page', $rest_url ) );
	}

	/**
	 * Builds and returns the previous page REST URL.
	 *
	 * @param string $rest_url
	 * @param int $page
	 *
	 * @return string
	 */
	protected function get_previous_rest_url( $rest_url, $page ) {
		$rest_url = remove_query_arg( 'page', $rest_url );

		return 2 === $page ? $rest_url : add_query_arg( [ 'page' => $page - 1 ], $rest_url );
	}

	/**
	 * Whether the current user is allowed to read a post returned by the archive.
	 *
	 * @since 6.17.3.1
	 *
	 * @param int $post_id The post ID to check.
	 *
	 * @return bool Whether the post can be read by the current user.
	 */
	protected function is_post_readable( $post_id ) {
		$post = get_post( $post_id );

		if ( ! $post instanceof WP_Post ) {
			return false;
		}

		if ( 'publish' === $post->post_status ) {
			return true;
		}

		return current_user_can( get_post_type_object( $this->post_type )->cap->read_post, $post->ID );
	}

	/**
	 * Whether the current user can read posts of any status, no matter who authored them.
	 *
	 * When this is the case the archive queries need no further constraining.
	 *
	 * @since 6.17.3.1
	 *
	 * @return bool Whether the current user can read every post the query could match.
	 */
	protected function can_read_others_posts() {
		$post_type_object = get_post_type_object( $this->post_type );

		if ( ! $post_type_object instanceof WP_Post_Type ) {
			return false;
		}

		return current_user_can( $post_type_object->cap->edit_others_posts )
			&& current_user_can( $post_type_object->cap->read_private_posts );
	}

	/**
	 * Returns the post stati the current user can read for the endpoint post type, for any author.
	 *
	 * Mirrors the `read_post` meta capability mapping done by WordPress in `map_meta_cap()`.
	 *
	 * @since 6.17.3.1
	 *
	 * @return array<string> A list of post stati readable by the current user for any author.
	 */
	protected function get_readable_post_stati() {
		$post_type_object = get_post_type_object( $this->post_type );

		if ( ! $post_type_object instanceof WP_Post_Type ) {
			return [];
		}

		$readable = [];

		foreach ( get_post_stati( [], 'objects' ) as $status => $status_object ) {
			// Readable by anyone, logged out users included.
			if ( 'publish' === $status ) {
				$readable[] = $status;
				continue;
			}

			if ( ! empty( $status_object->public ) ) {
				$cap = $post_type_object->cap->read;
			} elseif ( ! empty( $status_object->private ) ) {
				$cap = $post_type_object->cap->read_private_posts;
			} else {
				$cap = $post_type_object->cap->edit_others_posts;
			}

			if ( current_user_can( $cap ) ) {
				$readable[] = $status;
			}
		}

		return $readable;
	}

	/**
	 * Constrains an archive query to the posts the current user is allowed to read.
	 *
	 * The constraint is applied to the query rather than to its results so that the pagination and
	 * `found_posts` count stay consistent with the posts that are returned. A post qualifies when its
	 * status is one the user can read for any author, or when the user authored it. A search matches a
	 * password-protected post only when the user authored it or the request carries its password.
	 *
	 * @since 6.17.3.1
	 * @since 6.18.7 Kept password-protected posts out of search queries unless the user authored them or the
	 *            request carries their password.
	 *
	 * @param string        $where The `WHERE` clause of the query.
	 * @param WP_Query|null $query The query being filtered.
	 *
	 * @return string The filtered `WHERE` clause.
	 */
	public function filter_readable_posts_where( $where, $query = null ) {
		global $wpdb;

		// Only constrain queries for the post type this endpoint manages.
		if ( $query instanceof WP_Query && ! in_array( $this->post_type, (array) $query->get( 'post_type' ), true ) ) {
			return $where;
		}

		$clauses = [];
		$stati   = $this->get_readable_post_stati();

		if ( ! empty( $stati ) ) {
			$clauses[] = "{$wpdb->posts}.post_status IN ( '" . implode( "', '", array_map( 'esc_sql', $stati ) ) . "' )";
		}

		$user_id = get_current_user_id();

		if ( ! empty( $user_id ) ) {
			$clauses[] = $wpdb->prepare( "{$wpdb->posts}.post_author = %d", $user_id );
		}

		// With no readable status and no author to match on, match nothing.
		$where .= empty( $clauses )
			? ' AND 1=0 '
			: ' AND ( ' . implode( ' OR ', $clauses ) . ' ) ';

		/*
		 * WordPress keeps password-protected posts out of a search only for logged-out users, although a
		 * logged-in user can learn the protected content the same way, by testing guesses against it.
		 */
		if ( $query instanceof WP_Query && '' !== $query->get( 's', '' ) ) {
			$searchable = [ "{$wpdb->posts}.post_password = ''" ];

			if ( $user_id ) {
				$searchable[] = $wpdb->prepare( "{$wpdb->posts}.post_author = %d", $user_id );
			}

			// The column collation is case-insensitive, a post password is not.
			if ( '' !== $this->search_password ) {
				$searchable[] = $wpdb->prepare( "BINARY {$wpdb->posts}.post_password = %s", $this->search_password );
			}

			$where .= ' AND ( ' . implode( ' OR ', $searchable ) . ' ) ';
		}

		return $where;
	}

	/**
	 * Starts constraining archive queries to the posts readable by the current user.
	 *
	 * @since 6.17.3.1
	 *
	 * @return void
	 */
	protected function restrict_queries_to_readable_posts() {
		add_filter( 'posts_where', [ $this, 'filter_readable_posts_where' ], 10, 2 );
	}

	/**
	 * Stops constraining archive queries to the posts readable by the current user.
	 *
	 * @since 6.17.3.1
	 *
	 * @return void
	 */
	protected function unrestrict_queries_to_readable_posts() {
		remove_filter( 'posts_where', [ $this, 'filter_readable_posts_where' ], 10 );
	}

	/**
	 * Removes from the posts matching a search the password-protected ones the requester cannot read.
	 *
	 * The search runs over the fields a post password hides, so a protected post stays among the matches
	 * only when the requester can read its protected content: users who can edit it, and requests that
	 * carry its password.
	 *
	 * @since 6.18.5.1
	 *
	 * @param array<int>|false $post_ids The IDs of the posts matching the search, `false` when none did.
	 * @param WP_REST_Request  $request  The request the search is made for.
	 *
	 * @return array<int> The IDs of the matching posts whose protected content the requester can read.
	 */
	protected function filter_out_password_protected_matches( $post_ids, WP_REST_Request $request ): array {
		$post_type_object = get_post_type_object( $this->post_type );

		if ( ! is_array( $post_ids ) || ! $post_ids || ! $post_type_object instanceof WP_Post_Type ) {
			return [];
		}

		_prime_post_caches( $post_ids, false, false );

		$edit_cap        = $post_type_object->cap->edit_post;
		$rest_controller = new WP_REST_Posts_Controller( $this->post_type );

		$readable = array_filter(
			$post_ids,
			static function ( $post_id ) use ( $request, $rest_controller, $edit_cap ) {
				$post = get_post( $post_id );

				if ( ! $post instanceof WP_Post ) {
					return false;
				}

				if ( ! post_password_required( $post ) ) {
					return true;
				}

				if ( current_user_can( $edit_cap, $post->ID ) ) {
					return true;
				}

				/*
				 * The route declares no `password` argument, so the value can arrive as an array. A non-string
				 * password cannot match a post password, and `hash_equals()` would throw on it.
				 */
				return is_string( $request['password'] ) && $rest_controller->can_access_password_content( $post, $request );
			}
		);

		return array_values( $readable );
	}

	/**
	 * Returns the words of a search that the linked post lookup will match, or an error when the search is out
	 * of bounds.
	 *
	 * The search is split the way the lookup's matching strategy splits it, so the words counted here are the
	 * ones it queries for.
	 *
	 * @since 6.18.7
	 *
	 * @see Tribe__Duplicate__Strategy__Like::get_where_frags()
	 *
	 * @param string $search The search string from the request.
	 *
	 * @return string[]|WP_Error The words to search for, or an error when the search is too long, has too many
	 *                           words or has no word long enough to search for.
	 */
	protected function get_search_words( string $search ) {
		$words = [];

		if ( mb_strlen( $search ) <= self::SEARCH_MAX_LENGTH ) {
			$words = preg_split( '/[^a-z\d-]+/i', $search, -1, PREG_SPLIT_NO_EMPTY );
			$words = array_values(
				array_filter(
					$words,
					static function ( $word ) {
						return strlen( trim( $word, '-' ) ) >= self::SEARCH_MIN_WORD_LENGTH;
					}
				)
			);
		}

		if ( $words && count( $words ) <= self::SEARCH_MAX_WORDS ) {
			return $words;
		}

		$message = sprintf(
			$this->messages->get_message( 'archive-bad-search-terms' ),
			self::SEARCH_MAX_LENGTH,
			self::SEARCH_MAX_WORDS,
			self::SEARCH_MIN_WORD_LENGTH
		);

		return new WP_Error( 'archive-bad-search-terms', $message, [ 'status' => 400 ] );
	}

	/**
	 * Filters a list of post stati returning only those accessible by the current user for the post type
	 * managed by the endpoint.
	 *
	 * @since 4.6
	 *
	 * @param array|string $post_stati An array of post stati or a comma separated list of post stati.
	 *
	 * @return array|bool An array of post stati accessible by the current user or `false` if the no requested
	 *               stati are accessible by the user.
	 */
	public function filter_post_status_list( $post_stati = 'publish' ) {
		$stati         = Tribe__Utils__Array::list_to_array( $post_stati, ',' );
		$post_type_obj = get_post_type_object( $this->post_type );

		if ( ! current_user_can( $post_type_obj->cap->edit_posts ) ) {
			return $stati === [ 'publish' ]
				? $stati
				: false;
		}

		global $wp_post_statuses;
		$valid_stati = array_keys( $wp_post_statuses );

		return count( array_intersect( $stati, $valid_stati ) ) === count( $stati )
			? $stati
			: false;
	}
}

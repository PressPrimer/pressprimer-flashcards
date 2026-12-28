<?php
/**
 * Study REST controller
 *
 * @package PressPrimer_Flashcards
 * @subpackage API
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Study controller class
 *
 * Reading a deck is public because guests can study. Everything that
 * reads or writes saved progress needs a logged-in learner.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_REST_Study_Controller {

	/**
	 * Initialize the controller
	 *
	 * @since 1.0.0
	 */
	public function init() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Register routes
	 *
	 * @since 1.0.0
	 */
	public function register_routes() {
		$namespace = PressPrimer_Flashcards_REST_Decks_Controller::NAMESPACE_V1;
		$timezone  = [
			'type'              => 'string',
			'default'           => '',
			'sanitize_callback' => 'sanitize_text_field',
		];
		$post_id   = [
			'type'              => 'integer',
			'default'           => 0,
			'sanitize_callback' => 'absint',
		];

		register_rest_route(
			$namespace,
			'/study/decks/(?P<deck>\d+)',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_deck' ],
				// Public: get_deck() only returns decks the visitor can study.
				'permission_callback' => '__return_true',
				'args'                => [
					'timezone' => $timezone,
					// The LMS lesson the deck is shown in.
					'lesson'   => $post_id,
					'course'   => $post_id,
				],
			]
		);

		register_rest_route(
			$namespace,
			'/study/decks/(?P<deck>\d+)/progress',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'import_progress' ],
				'permission_callback' => 'is_user_logged_in',
				'args'                => [ 'timezone' => $timezone ],
			]
		);

		register_rest_route(
			$namespace,
			'/study/decks/(?P<deck>\d+)/cards/(?P<card>\d+)/rating',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'rate_card' ],
				'permission_callback' => 'is_user_logged_in',
				'args'                => [
					'timezone' => $timezone,
					'rating'   => [
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
						'maximum'  => 4,
					],
				],
			]
		);

		register_rest_route(
			$namespace,
			'/study/decks/(?P<deck>\d+)/cards/(?P<card>\d+)/answer',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'check_card' ],
				'permission_callback' => 'is_user_logged_in',
				'args'                => [
					'timezone' => $timezone,
					'right'    => [
						'type'     => 'boolean',
						'required' => true,
					],
				],
			]
		);

		register_rest_route(
			$namespace,
			'/study/decks/(?P<deck>\d+)/viewed',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'save_viewed' ],
				'permission_callback' => 'is_user_logged_in',
				'args'                => [ 'timezone' => $timezone ],
			]
		);

		register_rest_route(
			$namespace,
			'/study/summary',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_summary' ],
				'permission_callback' => 'is_user_logged_in',
				'args'                => [ 'timezone' => $timezone ],
			]
		);
	}

	/**
	 * Get a deck to study, with the learner's saved progress
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_deck( $request ) {
		$deck = PressPrimer_Flashcards_Deck::get( absint( $request['deck'] ) );

		if ( ! $deck || ! PressPrimer_Flashcards_Capabilities::can_study_deck( $deck ) ) {
			return $this->not_found();
		}

		$user_id = get_current_user_id();
		$today   = PressPrimer_Flashcards_Progress::today( $request['timezone'] );
		$cards   = [];

		foreach ( PressPrimer_Flashcards_Card::get_by_deck( $deck['id'], false ) as $card ) {
			$cards[] = [
				'id'          => $card['id'],
				'front'       => $card['front'],
				'back'        => $card['back'],
				'explanation' => $card['explanation'],
			];
		}

		return rest_ensure_response(
			[
				'id'          => $deck['id'],
				'title'       => $deck['title'],
				'description' => $deck['description'],
				'theme'       => $deck['theme'] ? $deck['theme'] : PressPrimer_Flashcards_Settings::get( 'default_theme' ),
				'accent'      => $deck['accent'],
				'study_mode'  => PressPrimer_Flashcards_Deck::get_study_mode( $deck ),
				'labels'      => PressPrimer_Flashcards_Deck::get_button_labels( $deck ),
				'shuffle'     => $deck['shuffle'],
				'swap_sides'  => $deck['swap_sides'],
				'cards'       => $cards,
				'progress'    => $user_id ? PressPrimer_Flashcards_Progress::get_for_deck( $user_id, $deck['id'] ) : [],
				'logged_in'   => $user_id > 0,
				'streak'      => $user_id ? PressPrimer_Flashcards_Progress::get_streak( $user_id, $today ) : 0,
				'today'       => $today,
				'lesson'      => PressPrimer_Flashcards_Lessons::get_state( $user_id, $request['lesson'], $request['course'], $deck['id'], $today ),
			]
		);
	}

	/**
	 * Add progress made before logging in to the learner's account
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request with a `cards` list.
	 * @return WP_REST_Response|WP_Error
	 */
	public function import_progress( $request ) {
		$deck = PressPrimer_Flashcards_Deck::get( absint( $request['deck'] ) );

		if ( ! $deck || ! PressPrimer_Flashcards_Capabilities::can_study_deck( $deck ) ) {
			return $this->not_found();
		}

		$user_id = get_current_user_id();

		// Each field is checked by the progress service.
		PressPrimer_Flashcards_Progress::import( $user_id, $deck['id'], is_array( $request['cards'] ) ? $request['cards'] : [], $request['timezone'] );

		return rest_ensure_response( [ 'progress' => PressPrimer_Flashcards_Progress::get_for_deck( $user_id, $deck['id'] ) ] );
	}

	/**
	 * Rate a card
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rate_card( $request ) {
		$deck = $this->get_deck_of_card( $request );

		if ( ! $deck ) {
			return $this->not_found();
		}

		return rest_ensure_response(
			PressPrimer_Flashcards_Progress::rate(
				get_current_user_id(),
				$deck['id'],
				absint( $request['card'] ),
				(int) $request['rating'],
				PressPrimer_Flashcards_Progress::today( $request['timezone'] )
			)
		);
	}

	/**
	 * Save whether the learner knew a card
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function check_card( $request ) {
		$deck = $this->get_deck_of_card( $request );

		if ( ! $deck ) {
			return $this->not_found();
		}

		return rest_ensure_response(
			PressPrimer_Flashcards_Progress::check(
				get_current_user_id(),
				$deck['id'],
				absint( $request['card'] ),
				(bool) $request['right'],
				PressPrimer_Flashcards_Progress::today( $request['timezone'] )
			)
		);
	}

	/**
	 * Count a learner's way through a deck without answers
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_viewed( $request ) {
		$deck = PressPrimer_Flashcards_Deck::get( absint( $request['deck'] ) );

		if ( ! $deck || ! $deck['card_count'] || ! PressPrimer_Flashcards_Capabilities::can_study_deck( $deck ) ) {
			return $this->not_found();
		}

		PressPrimer_Flashcards_Progress::add_study_day( get_current_user_id(), PressPrimer_Flashcards_Progress::today( $request['timezone'] ), $deck['id'], $deck['card_count'] );

		return rest_ensure_response( [ 'saved' => true ] );
	}

	/**
	 * The deck in a request about one of its cards
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|null Null when the visitor can't study it or the card isn't in it.
	 */
	private function get_deck_of_card( $request ) {
		$deck = PressPrimer_Flashcards_Deck::get( absint( $request['deck'] ) );

		return $deck && PressPrimer_Flashcards_Capabilities::can_study_deck( $deck ) && in_array( absint( $request['card'] ), PressPrimer_Flashcards_Card::get_ids( $deck['id'] ), true ) ? $deck : null;
	}

	/**
	 * Get the learner's streak and the decks they have started
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_summary( $request ) {
		$user_id = get_current_user_id();
		$today   = PressPrimer_Flashcards_Progress::today( $request['timezone'] );
		$decks   = [];

		foreach ( PressPrimer_Flashcards_Progress::get_deck_counts( $user_id, $today ) as $deck_id => $counts ) {
			$deck = PressPrimer_Flashcards_Deck::get( $deck_id );

			if ( $deck && PressPrimer_Flashcards_Capabilities::can_study_deck( $deck ) ) {
				$decks[] = $counts + [
					'id'    => $deck['id'],
					'title' => $deck['title'],
					'cards' => $deck['card_count'],
					'mode'  => PressPrimer_Flashcards_Deck::get_study_mode( $deck ),
				];
			}
		}

		return rest_ensure_response(
			[
				'streak' => PressPrimer_Flashcards_Progress::get_streak( $user_id, $today ),
				'decks'  => $decks,
			]
		);
	}

	/**
	 * The error for a missing deck and for one the visitor can't study
	 *
	 * @since 1.0.0
	 *
	 * @return WP_Error
	 */
	private function not_found() {
		return new WP_Error( 'pressprimer_flashcards_not_found', __( 'Deck not found.', 'pressprimer-flashcards' ), [ 'status' => 404 ] );
	}
}

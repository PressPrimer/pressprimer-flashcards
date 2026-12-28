<?php
/**
 * Admin screens REST controller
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
 * REST admin controller class
 *
 * Dashboard, reports, status, setup tour, email signup and review request.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_REST_Admin_Controller {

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
		$author   = [ 'PressPrimer_Flashcards_Capabilities', 'can_author' ];
		$settings = static function () {
			return current_user_can( PressPrimer_Flashcards_Capabilities::MANAGE_SETTINGS );
		};
		$admin    = static function () {
			return current_user_can( 'manage_options' );
		};

		$routes = [
			[ '/dashboard', 'GET', 'get_dashboard', $author ],
			[ '/reports/activity', 'GET', 'get_activity', $author ],
			[ '/reports/decks', 'GET', 'get_deck_report', $author ],
			[ '/reports/decks/(?P<deck>\\d+)/cards', 'GET', 'get_card_report', $author ],
			[ '/reports/terms', 'GET', 'get_term_report', $author ],
			[ '/reports/terms/(?P<term>\\d+)/cards', 'GET', 'get_term_card_report', $author ],
			[ '/status', 'GET', 'get_status', $settings ],
			[ '/status/repair', 'POST', 'repair', $settings ],
			[ '/onboarding', 'POST', 'save_onboarding', $author ],
			[ '/email-optin', 'POST', 'save_email_optin', $admin ],
			[ '/review-request', 'POST', 'save_review_answer', $settings ],
		];

		foreach ( $routes as list( $path, $method, $callback, $permission ) ) {
			register_rest_route(
				PressPrimer_Flashcards_REST_Decks_Controller::NAMESPACE_V1,
				$path,
				[
					'methods'             => $method,
					'callback'            => [ $this, $callback ],
					'permission_callback' => $permission,
				]
			);
		}
	}

	/**
	 * Dashboard figures
	 *
	 * @since 1.0.0
	 *
	 * @return WP_REST_Response
	 */
	public function get_dashboard() {
		$scope = PressPrimer_Flashcards_Capabilities::get_author_scope();

		return rest_ensure_response(
			[
				'totals' => PressPrimer_Flashcards_Reports::get_totals( $scope ),
				'decks'  => PressPrimer_Flashcards_Reports::get_decks(
					[
						'author_id' => $scope,
						'per_page'  => 5,
					]
				)['items'],
				'cards'  => PressPrimer_Flashcards_Reports::get_hard_cards(
					[
						'author_id' => $scope,
						'limit'     => 5,
					]
				),
			]
		);
	}

	/**
	 * Study activity by day
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request with days.
	 * @return WP_REST_Response
	 */
	public function get_activity( $request ) {
		return rest_ensure_response( PressPrimer_Flashcards_Reports::get_activity( absint( $request['days'] ?? 90 ), PressPrimer_Flashcards_Capabilities::get_author_scope() ) );
	}

	/**
	 * Save the answer to the review request
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request with an answer: review, feedback, later or dismiss.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_review_answer( $request ) {
		$answer = sanitize_key( (string) $request['answer'] );

		if ( ! in_array( $answer, [ 'review', 'feedback', 'later', 'dismiss' ], true ) ) {
			return new WP_Error( 'pressprimer_flashcards_unknown_answer', __( 'Unknown answer.', 'pressprimer-flashcards' ), [ 'status' => 400 ] );
		}

		PressPrimer_Flashcards_Prompts::answer_review( $answer );

		return rest_ensure_response( [ 'answer' => $answer ] );
	}

	/**
	 * Results for each deck
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_deck_report( $request ) {
		$scope = PressPrimer_Flashcards_Capabilities::get_author_scope();

		return rest_ensure_response(
			PressPrimer_Flashcards_Reports::get_decks(
				[
					'author_id' => $scope,
					'search'    => PressPrimer_Flashcards_Deck::plain_text( sanitize_text_field( (string) $request['search'] ) ),
					'orderby'   => sanitize_key( (string) $request['orderby'] ),
					'order'     => sanitize_key( (string) $request['order'] ),
					'page'      => absint( $request['page'] ?? 1 ),
				]
			) + [ 'totals' => PressPrimer_Flashcards_Reports::get_totals( $scope ) ]
		);
	}

	/**
	 * The cards learners forget most in one deck
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_card_report( $request ) {
		$deck = PressPrimer_Flashcards_Deck::get( absint( $request['deck'] ) );

		if ( ! $deck || ! PressPrimer_Flashcards_Capabilities::can_edit_deck( $deck ) ) {
			return new WP_Error( 'pressprimer_flashcards_not_found', __( 'This deck does not exist.', 'pressprimer-flashcards' ), [ 'status' => 404 ] );
		}

		return rest_ensure_response( PressPrimer_Flashcards_Reports::get_hard_cards( [ 'deck_id' => $deck['id'] ] ) );
	}

	/**
	 * Results for each category or tag
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_term_report( $request ) {
		return rest_ensure_response(
			PressPrimer_Flashcards_Reports::get_terms(
				[
					'taxonomy'  => sanitize_key( (string) $request['taxonomy'] ),
					'author_id' => PressPrimer_Flashcards_Capabilities::get_author_scope(),
					'search'    => PressPrimer_Flashcards_Deck::plain_text( sanitize_text_field( (string) $request['search'] ) ),
					'orderby'   => sanitize_key( (string) $request['orderby'] ),
					'order'     => sanitize_key( (string) $request['order'] ),
					'page'      => absint( $request['page'] ?? 1 ),
				]
			)
		);
	}

	/**
	 * The cards learners forget most in one category or tag
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_term_card_report( $request ) {
		return rest_ensure_response(
			PressPrimer_Flashcards_Reports::get_hard_cards(
				[
					// 0 would mean every card.
					'term_id'   => max( 1, absint( $request['term'] ) ),
					'author_id' => PressPrimer_Flashcards_Capabilities::get_author_scope(),
				]
			)
		);
	}

	/**
	 * System status
	 *
	 * @since 1.0.0
	 *
	 * @return WP_REST_Response
	 */
	public function get_status() {
		return rest_ensure_response( PressPrimer_Flashcards_Status::get() );
	}

	/**
	 * Create missing tables
	 *
	 * @since 1.0.0
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function repair() {
		if ( ! PressPrimer_Flashcards_Status::repair() ) {
			return new WP_Error( 'pressprimer_flashcards_not_repaired', __( 'The tables could not be created. Ask your host whether the database user may create tables.', 'pressprimer-flashcards' ), [ 'status' => 500 ] );
		}

		return $this->get_status();
	}

	/**
	 * Save the user's place in the setup tour
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request with a step.
	 * @return WP_REST_Response
	 */
	public function save_onboarding( $request ) {
		PressPrimer_Flashcards_Onboarding::set_step( sanitize_key( (string) $request['step'] ) );

		return rest_ensure_response( [ 'step' => PressPrimer_Flashcards_Onboarding::get_step() ] );
	}

	/**
	 * Sign up for emails, or close a form
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request with decision, source and email.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_email_optin( $request ) {
		$source = sanitize_key( (string) $request['source'] );

		if ( ! in_array( $source, PressPrimer_Flashcards_Email_Optin::SOURCES, true ) || '' === PressPrimer_Flashcards_Email_Optin::get_intake_url() ) {
			return new WP_Error( 'pressprimer_flashcards_optin_unavailable', __( 'Email signup is not available on this site.', 'pressprimer-flashcards' ), [ 'status' => 400 ] );
		}

		if ( 'dismiss' === $request['decision'] ) {
			PressPrimer_Flashcards_Email_Optin::dismiss( get_current_user_id(), $source );

			return rest_ensure_response( [ 'status' => 'dismissed' ] );
		}

		$email = sanitize_email( (string) $request['email'] );

		if ( 'opt_in' !== $request['decision'] || ! is_email( $email ) ) {
			return new WP_Error( 'pressprimer_flashcards_invalid_email', __( 'Enter a valid email address.', 'pressprimer-flashcards' ), [ 'status' => 400 ] );
		}

		PressPrimer_Flashcards_Email_Optin::sign_up( get_current_user_id(), $email, $source );

		return rest_ensure_response( [ 'status' => 'opted_in' ] );
	}
}

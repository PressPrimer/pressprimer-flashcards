<?php
/**
 * Integrations REST controller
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
 * Integrations controller class
 *
 * The deck of an LMS lesson, and PressPrimer Quiz banks to copy from.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_REST_Integrations_Controller {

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
		$lesson = [ $this, 'can_edit_lesson' ];
		$quiz   = [ 'PressPrimer_Flashcards_Quiz_Banks', 'can_use' ];
		$routes = [
			[ '/lessons/(?P<lesson>\d+)', 'GET', 'get_lesson', $lesson ],
			[ '/lessons/(?P<lesson>\d+)', 'PUT', 'save_lesson', $lesson ],
			[ '/study/lessons/(?P<lesson>\d+)/finish', 'POST', 'finish_lesson', 'is_user_logged_in' ],
			[ '/quiz-banks', 'GET', 'get_banks', $quiz ],
			[ '/quiz-banks/(?P<bank>\d+)/cards', 'GET', 'get_bank_cards', $quiz ],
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
	 * Whether the user can edit the requested lesson
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public function can_edit_lesson( $request ) {
		$id = absint( $request['lesson'] );

		return PressPrimer_Flashcards_Lessons::is_lesson( $id ) && current_user_can( 'edit_post', $id );
	}

	/**
	 * Get a lesson's setting
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_lesson( $request ) {
		return rest_ensure_response( PressPrimer_Flashcards_Lessons::get_setting( absint( $request['lesson'] ) ) );
	}

	/**
	 * Save a lesson's setting
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request with deck and completion.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_lesson( $request ) {
		$saved = PressPrimer_Flashcards_Lessons::save( absint( $request['lesson'] ), absint( $request['deck'] ), sanitize_key( (string) $request['completion'] ) );

		return is_wp_error( $saved ) ? $saved : $this->get_lesson( $request );
	}

	/**
	 * Complete a lesson after studying its deck
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request with course and timezone.
	 * @return WP_REST_Response|WP_Error
	 */
	public function finish_lesson( $request ) {
		return rest_ensure_response(
			PressPrimer_Flashcards_Lessons::finish(
				get_current_user_id(),
				absint( $request['lesson'] ),
				absint( $request['course'] ),
				PressPrimer_Flashcards_Progress::today( sanitize_text_field( (string) $request['timezone'] ) )
			)
		);
	}

	/**
	 * List the Quiz banks the user can copy from
	 *
	 * @since 1.0.0
	 *
	 * @return WP_REST_Response
	 */
	public function get_banks() {
		return rest_ensure_response( PressPrimer_Flashcards_Quiz_Banks::get_banks() );
	}

	/**
	 * Read a Quiz bank as cards; nothing is saved
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request with a page.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_bank_cards( $request ) {
		return rest_ensure_response( PressPrimer_Flashcards_Quiz_Banks::get_cards( absint( $request['bank'] ), absint( $request['page'] ) ) );
	}
}

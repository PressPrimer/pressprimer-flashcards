<?php
/**
 * Decks REST controller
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
 * Decks controller class
 *
 * Deck and card management for authors. People who can't edit a deck get
 * "not found", so ids reveal nothing.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_REST_Decks_Controller {

	const NAMESPACE_V1 = 'pressprimer-flashcards/v1';

	/**
	 * Most cards one request can add
	 *
	 * @since 1.0.0
	 * @var int
	 */
	const MAX_CARDS_PER_REQUEST = 500;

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
		$can_author = [ 'PressPrimer_Flashcards_Capabilities', 'can_author' ];

		$this->route( '/decks', 'GET', 'get_decks', $can_author );
		$this->route( '/deck-options', 'GET', 'get_deck_options', [ $this, 'can_edit_posts' ] );
		$this->route( '/decks', 'POST', 'create_deck', $can_author );
		$this->route( '/decks/(?P<id>\d+)', 'GET', 'get_deck', $can_author );
		$this->route( '/decks/(?P<id>\d+)', 'PUT', 'update_deck', $can_author );
		$this->route( '/decks/(?P<id>\d+)', 'DELETE', 'delete_deck', $can_author );
		$this->route( '/decks/(?P<id>\d+)/cards', 'POST', 'create_cards', $can_author );
		$this->route( '/decks/(?P<id>\d+)/order', 'PUT', 'reorder_cards', $can_author );
		$this->route( '/cards/(?P<id>\d+)', 'PUT', 'update_card', $can_author );
		$this->route( '/cards/(?P<id>\d+)', 'DELETE', 'delete_card', $can_author );
	}

	/**
	 * Register one route
	 *
	 * @since 1.0.0
	 *
	 * @param string   $path       Route path.
	 * @param string   $method     HTTP method.
	 * @param string   $callback   Method on this class.
	 * @param callable $permission Permission callback.
	 */
	private function route( $path, $method, $callback, $permission ) {
		register_rest_route(
			self::NAMESPACE_V1,
			$path,
			[
				'methods'             => $method,
				'callback'            => [ $this, $callback ],
				'permission_callback' => $permission,
			]
		);
	}

	/**
	 * List the decks the user can manage
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_decks( $request ) {
		$status = sanitize_key( (string) $request['status'] );

		$decks = PressPrimer_Flashcards_Deck::query(
			[
				'author_id' => current_user_can( PressPrimer_Flashcards_Capabilities::MANAGE_ALL ) ? 0 : get_current_user_id(),
				'status'    => in_array( $status, PressPrimer_Flashcards_Deck::STATUSES, true ) ? $status : '',
				'search'    => PressPrimer_Flashcards_Deck::plain_text( sanitize_text_field( (string) $request['search'] ) ),
				'page'      => absint( $request['page'] ?? 1 ),
				'per_page'  => absint( $request['per_page'] ?? 20 ),
			]
		);

		cache_users( array_column( $decks['items'], 'author_id' ) );

		foreach ( $decks['items'] as &$deck ) {
			$author          = get_userdata( $deck['author_id'] );
			$deck['author']  = $author ? $author->display_name : '';
			$deck['updated'] = wp_date( get_option( 'date_format' ), strtotime( $deck['updated_at'] . ' UTC' ) );
		}

		return rest_ensure_response( $decks );
	}

	/**
	 * Whether the user can add blocks to content
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function can_edit_posts() {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Decks to offer in the block's picker
	 *
	 * Anyone who edits content can place a published deck, not only people
	 * who write decks.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_deck_options( $request ) {
		$decks = PressPrimer_Flashcards_Deck::query(
			[
				'status'   => 'published',
				'search'   => PressPrimer_Flashcards_Deck::plain_text( sanitize_text_field( (string) $request['search'] ) ),
				'per_page' => 50,
			]
		);

		return rest_ensure_response(
			array_map(
				static function ( $deck ) {
					return [
						'id'    => $deck['id'],
						'title' => $deck['title'],
					];
				},
				$decks['items']
			)
		);
	}

	/**
	 * Create a deck
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_deck( $request ) {
		$deck = PressPrimer_Flashcards_Deck::create( $this->deck_fields( $request ), get_current_user_id() );

		return is_wp_error( $deck ) ? $deck : new WP_REST_Response( $deck, 201 );
	}

	/**
	 * Get a deck with its cards
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_deck( $request ) {
		$deck = $this->editable_deck( $request['id'] );

		if ( is_wp_error( $deck ) ) {
			return $deck;
		}

		$deck['cards'] = PressPrimer_Flashcards_Card::get_by_deck( $deck['id'] );

		return rest_ensure_response( $deck );
	}

	/**
	 * Update a deck
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_deck( $request ) {
		$deck = $this->editable_deck( $request['id'] );

		return rest_ensure_response(
			is_wp_error( $deck ) ? $deck : PressPrimer_Flashcards_Deck::update( $deck['id'], $this->deck_fields( $request ) )
		);
	}

	/**
	 * Delete a deck
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_deck( $request ) {
		$deck = $this->editable_deck( $request['id'] );

		if ( is_wp_error( $deck ) ) {
			return $deck;
		}

		PressPrimer_Flashcards_Deck::delete( $deck['id'] );

		return rest_ensure_response( [ 'deleted' => true ] );
	}

	/**
	 * Add cards to a deck
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request with a `cards` list.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_cards( $request ) {
		$deck  = $this->editable_deck( $request['id'] );
		$cards = $request['cards'];

		if ( is_wp_error( $deck ) ) {
			return $deck;
		}

		if ( ! is_array( $cards ) || ! $cards || count( $cards ) > self::MAX_CARDS_PER_REQUEST ) {
			return new WP_Error(
				'pressprimer_flashcards_invalid_cards',
				sprintf(
					/* translators: %d: most cards that can be added at once */
					__( 'Add between 1 and %d cards at a time.', 'pressprimer-flashcards' ),
					self::MAX_CARDS_PER_REQUEST
				),
				[ 'status' => 400 ]
			);
		}

		// Each field is sanitized by the card model.
		$created = PressPrimer_Flashcards_Card::create_many( $deck['id'], $cards );

		return is_wp_error( $created ) ? $created : new WP_REST_Response( $created, 201 );
	}

	/**
	 * Reorder a deck's cards
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request with an `ids` list.
	 * @return WP_REST_Response|WP_Error
	 */
	public function reorder_cards( $request ) {
		$deck = $this->editable_deck( $request['id'] );

		if ( is_wp_error( $deck ) ) {
			return $deck;
		}

		PressPrimer_Flashcards_Card::reorder( $deck['id'], wp_parse_id_list( $request['ids'] ?? [] ) );

		return rest_ensure_response( [ 'reordered' => true ] );
	}

	/**
	 * Update a card
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_card( $request ) {
		$card = $this->editable_card( $request['id'] );

		return rest_ensure_response(
			is_wp_error( $card ) ? $card : PressPrimer_Flashcards_Card::update( $card, $this->present( $request, [ 'front', 'back', 'tags' ] ) )
		);
	}

	/**
	 * Delete a card
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_card( $request ) {
		$card = $this->editable_card( $request['id'] );

		if ( is_wp_error( $card ) ) {
			return $card;
		}

		PressPrimer_Flashcards_Card::delete( $card );

		return rest_ensure_response( [ 'deleted' => true ] );
	}

	/**
	 * Get a deck the current user can edit
	 *
	 * @since 1.0.0
	 *
	 * @param int $id Deck id.
	 * @return array|WP_Error
	 */
	private function editable_deck( $id ) {
		$deck = PressPrimer_Flashcards_Deck::get( absint( $id ) );

		if ( ! $deck || ! PressPrimer_Flashcards_Capabilities::can_edit_deck( $deck ) ) {
			return new WP_Error( 'pressprimer_flashcards_not_found', __( 'Deck not found.', 'pressprimer-flashcards' ), [ 'status' => 404 ] );
		}

		return $deck;
	}

	/**
	 * Get a card in a deck the current user can edit
	 *
	 * @since 1.0.0
	 *
	 * @param int $id Card id.
	 * @return array|WP_Error
	 */
	private function editable_card( $id ) {
		$card = PressPrimer_Flashcards_Card::get( absint( $id ) );

		if ( ! $card || is_wp_error( $this->editable_deck( $card['deck_id'] ) ) ) {
			return new WP_Error( 'pressprimer_flashcards_not_found', __( 'Card not found.', 'pressprimer-flashcards' ), [ 'status' => 404 ] );
		}

		return $card;
	}

	/**
	 * Deck fields present in a request
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array Raw values; the deck model sanitizes them.
	 */
	private function deck_fields( $request ) {
		return $this->present( $request, [ 'title', 'description', 'status', 'theme', 'accent' ] );
	}

	/**
	 * Pick the expected parameters a request contains
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string[]        $keys    Expected parameters.
	 * @return array
	 */
	private function present( $request, array $keys ) {
		$fields = [];

		foreach ( $keys as $key ) {
			$value = $request->get_param( $key );

			if ( is_scalar( $value ) || ( 'tags' === $key && is_array( $value ) ) ) {
				$fields[ $key ] = $value;
			}
		}

		return $fields;
	}
}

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
	 * Fields of a card that can be changed
	 *
	 * @since 1.0.0
	 * @var string[]
	 */
	const CARD_FIELDS = [ 'front', 'back', 'explanation', 'categories', 'tags' ];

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
		$this->route( '/decks/(?P<deck>\d+)', 'GET', 'get_deck', $can_author );
		$this->route( '/decks/(?P<deck>\d+)', 'PUT', 'update_deck', $can_author );
		$this->route( '/decks/(?P<deck>\d+)', 'DELETE', 'delete_deck', $can_author );
		$this->route( '/decks/(?P<deck>\d+)/cards', 'POST', 'create_cards', $can_author );
		$this->route( '/decks/(?P<deck>\d+)/order', 'PUT', 'reorder_cards', $can_author );
		$this->route( '/decks/(?P<deck>\d+)/cards', 'DELETE', 'remove_cards', $can_author );
		$this->route( '/cards', 'GET', 'get_cards', $can_author );
		$this->route( '/cards', 'POST', 'create_card', $can_author );
		$this->route( '/cards/(?P<card>\d+)', 'GET', 'get_card', $can_author );
		$this->route( '/cards/(?P<card>\d+)', 'PUT', 'update_card', $can_author );
		$this->route( '/cards/(?P<card>\d+)', 'DELETE', 'delete_card', $can_author );
		$this->route( '/terms', 'GET', 'get_terms', $can_author );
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
				'author_id' => PressPrimer_Flashcards_Capabilities::get_author_scope(),
				'status'    => in_array( $status, PressPrimer_Flashcards_Deck::STATUSES, true ) ? $status : '',
				'search'    => PressPrimer_Flashcards_Deck::plain_text( sanitize_text_field( (string) $request['search'] ) ),
				'page'      => absint( $request['page'] ?? 1 ),
				'per_page'  => absint( $request['per_page'] ?? 20 ),
			]
		);

		return rest_ensure_response( $decks );
	}

	/**
	 * Whether the user can add decks to content
	 *
	 * Teachers in some LMS plugins can edit lessons but not posts.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function can_edit_posts() {
		return current_user_can( 'edit_posts' ) || PressPrimer_Flashcards_Capabilities::can_author();
	}

	/**
	 * Decks to offer in the block's picker
	 *
	 * Anyone who edits content can place a published deck, not only people
	 * who write decks.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request. With `include`, a list of ids,
	 *                                 those decks come back instead of a search.
	 * @return WP_REST_Response
	 */
	public function get_deck_options( $request ) {
		if ( $request['include'] ) {
			$decks = array_filter(
				array_map( [ PressPrimer_Flashcards_Deck::class, 'get' ], array_slice( wp_parse_id_list( $request['include'] ), 0, 100 ) ),
				static function ( $deck ) {
					return $deck && 'published' === $deck['status'];
				}
			);
		} else {
			$decks = PressPrimer_Flashcards_Deck::query(
				[
					'status'   => 'published',
					'search'   => PressPrimer_Flashcards_Deck::plain_text( sanitize_text_field( (string) $request['search'] ) ),
					'per_page' => 50,
				]
			)['items'];
		}

		return rest_ensure_response(
			array_map(
				static function ( $deck ) {
					return [
						'id'    => $deck['id'],
						'title' => $deck['title'],
					];
				},
				array_values( $decks )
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
		$deck = $this->editable_deck( $request['deck'] );

		if ( is_wp_error( $deck ) ) {
			return $deck;
		}

		$deck['cards'] = $this->for_editor( PressPrimer_Flashcards_Card::get_by_deck( $deck['id'] ) );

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
		$deck = $this->editable_deck( $request['deck'] );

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
		$deck = $this->editable_deck( $request['deck'] );

		if ( is_wp_error( $deck ) ) {
			return $deck;
		}

		PressPrimer_Flashcards_Deck::delete( $deck['id'] );

		return rest_ensure_response( [ 'deleted' => true ] );
	}

	/**
	 * Save cards in a deck
	 *
	 * A card without an id is new. One with an id is changed where fields are
	 * given, and added to the deck if it isn't in it yet. Nothing is saved
	 * unless every card is valid.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request with a `cards` list.
	 * @return WP_REST_Response|WP_Error The saved cards, in the order given.
	 */
	public function create_cards( $request ) {
		$deck  = $this->editable_deck( $request['deck'] );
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
		$cards    = array_map(
			function ( $card ) {
				return (array) $card;
			},
			array_values( $cards )
		);
		$existing = array_column( PressPrimer_Flashcards_Card::get_many( array_column( $cards, 'id' ) ), null, 'id' );
		$new      = [];

		foreach ( $cards as $index => $card ) {
			$id = absint( $card['id'] ?? 0 );

			if ( $id && ( ! isset( $existing[ $id ] ) || ! PressPrimer_Flashcards_Capabilities::can_edit_card( $existing[ $id ] ) ) ) {
				return $this->card_not_found();
			}

			$error = PressPrimer_Flashcards_Card::check( $card, $id ? $existing[ $id ] : [] );

			if ( $error ) {
				return $error;
			}

			if ( ! $id ) {
				$new[ $index ] = $card;
			}
		}

		$ids = PressPrimer_Flashcards_Schema::transaction(
			function () use ( $deck, $cards, $existing, $new ) {
				return $this->save_cards( $deck['id'], $cards, $existing, $new );
			}
		);

		if ( is_wp_error( $ids ) ) {
			return $ids;
		}

		return new WP_REST_Response( $this->for_editor( PressPrimer_Flashcards_Card::get_many( $ids ) ), 201 );
	}

	/**
	 * Save checked cards and add them to a deck in the order given
	 *
	 * @since 1.0.0
	 *
	 * @param int     $deck_id  Deck id.
	 * @param array[] $cards    All cards from the request.
	 * @param array[] $existing Saved cards among them, by id.
	 * @param array[] $added    New cards among them, by position.
	 * @return int[]|WP_Error Card ids in the order given.
	 */
	private function save_cards( $deck_id, array $cards, array $existing, array $added ) {
		$created = $added ? PressPrimer_Flashcards_Card::create_many( $deck_id, $added, false ) : [];

		if ( is_wp_error( $created ) ) {
			return $created;
		}

		$ids = $added ? array_combine( array_keys( $added ), array_column( $created, 'id' ) ) : [];

		foreach ( $cards as $index => $card ) {
			if ( isset( $ids[ $index ] ) ) {
				continue;
			}

			$ids[ $index ] = absint( $card['id'] );
			$fields        = array_intersect_key( $card, array_flip( self::CARD_FIELDS ) );

			if ( $fields ) {
				$updated = PressPrimer_Flashcards_Card::update( $existing[ $ids[ $index ] ], $fields );

				if ( is_wp_error( $updated ) ) {
					return $updated;
				}
			}
		}

		ksort( $ids );
		PressPrimer_Flashcards_Card::attach( $deck_id, $ids );

		return $ids;
	}

	/**
	 * Take cards out of a deck; they stay in the library
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request with an `ids` list.
	 * @return WP_REST_Response|WP_Error
	 */
	public function remove_cards( $request ) {
		$deck = $this->editable_deck( $request['deck'] );

		if ( is_wp_error( $deck ) ) {
			return $deck;
		}

		PressPrimer_Flashcards_Card::detach( $deck['id'], wp_parse_id_list( $request['ids'] ?? [] ) );

		return rest_ensure_response( [ 'removed' => true ] );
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
		$deck = $this->editable_deck( $request['deck'] );

		if ( is_wp_error( $deck ) ) {
			return $deck;
		}

		PressPrimer_Flashcards_Card::reorder( $deck['id'], wp_parse_id_list( $request['ids'] ?? [] ) );

		return rest_ensure_response( [ 'reordered' => true ] );
	}

	/**
	 * Find cards in the library
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_cards( $request ) {
		$cards = PressPrimer_Flashcards_Card::query(
			[
				'author_id' => PressPrimer_Flashcards_Capabilities::get_author_scope(),
				'search'    => PressPrimer_Flashcards_Deck::plain_text( sanitize_text_field( (string) $request['search'] ) ),
				'category'  => absint( $request['category'] ),
				'tag'       => absint( $request['tag'] ),
				'deck_id'   => (int) $request['deck'],
				'page'      => absint( $request['page'] ?? 1 ),
				'per_page'  => absint( $request['per_page'] ?? 20 ),
			]
		);

		$cards['items'] = $this->for_editor( $cards['items'] );

		return rest_ensure_response( $cards );
	}

	/**
	 * Create a card in the library
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_card( $request ) {
		$card = PressPrimer_Flashcards_Card::create( $this->present( $request, self::CARD_FIELDS ), get_current_user_id() );

		return is_wp_error( $card ) ? $card : new WP_REST_Response( $this->for_editor( [ $card ] )[0], 201 );
	}

	/**
	 * Get a card
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_card( $request ) {
		$card = $this->editable_card( $request['card'] );

		return rest_ensure_response( is_wp_error( $card ) ? $card : $this->for_editor( [ $card ] )[0] );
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
		$card = $this->editable_card( $request['card'] );
		$card = is_wp_error( $card ) ? $card : PressPrimer_Flashcards_Card::update( $card, $this->present( $request, self::CARD_FIELDS ) );

		return rest_ensure_response( is_wp_error( $card ) ? $card : $this->for_editor( [ $card ] )[0] );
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
		$card = $this->editable_card( $request['card'] );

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
	 * Categories, in tree order, and tags to choose from
	 *
	 * @since 1.0.0
	 *
	 * @return WP_REST_Response
	 */
	public function get_terms() {
		$list = static function ( $taxonomy ) {
			return array_values(
				array_map(
					static function ( $term ) {
						return array_intersect_key( $term, array_flip( [ 'id', 'name', 'path', 'depth', 'parent_id' ] ) );
					},
					PressPrimer_Flashcards_Term::get_all( $taxonomy )
				)
			);
		};

		return rest_ensure_response(
			[
				'categories' => $list( 'category' ),
				'tags'       => $list( 'tag' ),
			]
		);
	}

	/**
	 * Add what the editor needs to know: the decks a card is in, and whether
	 * the user may change it
	 *
	 * @since 1.0.0
	 *
	 * @param array[] $cards Cards.
	 * @return array[]
	 */
	private function for_editor( array $cards ) {
		$decks = PressPrimer_Flashcards_Card::get_decks( array_column( $cards, 'id' ) );

		return array_map(
			static function ( $card ) use ( $decks ) {
				$mine = array_filter( $decks[ $card['id'] ], [ 'PressPrimer_Flashcards_Capabilities', 'can_edit_deck' ] );

				return array_merge(
					$card,
					[
						'decks'    => count( $decks[ $card['id'] ] ),
						'in_decks' => array_values(
							array_map(
								static function ( $deck ) {
									return [
										'id'    => $deck['id'],
										'title' => $deck['title'],
									];
								},
								$mine
							)
						),
						'editable' => PressPrimer_Flashcards_Capabilities::can_edit_card( $card ),
					]
				);
			},
			$cards
		);
	}

	/**
	 * Get a card the current user can edit
	 *
	 * @since 1.0.0
	 *
	 * @param int $id Card id.
	 * @return array|WP_Error
	 */
	private function editable_card( $id ) {
		$card = PressPrimer_Flashcards_Card::get( absint( $id ) );

		return $card && PressPrimer_Flashcards_Capabilities::can_edit_card( $card ) ? $card : $this->card_not_found();
	}

	/**
	 * The error for a missing card and for one the user can't edit
	 *
	 * @since 1.0.0
	 *
	 * @return WP_Error
	 */
	private function card_not_found() {
		return new WP_Error( 'pressprimer_flashcards_not_found', __( 'Card not found.', 'pressprimer-flashcards' ), [ 'status' => 404 ] );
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
		return $this->present( $request, [ 'title', 'description', 'status', 'theme', 'accent', 'study_mode', 'button_labels', 'shuffle', 'swap_sides' ] );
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

			if ( is_scalar( $value ) || ( in_array( $key, [ 'categories', 'tags', 'button_labels' ], true ) && is_array( $value ) ) ) {
				$fields[ $key ] = $value;
			}
		}

		return $fields;
	}
}

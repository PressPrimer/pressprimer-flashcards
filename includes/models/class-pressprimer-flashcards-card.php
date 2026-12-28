<?php
/**
 * Card model
 *
 * @package PressPrimer_Flashcards
 * @subpackage Models
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Card class
 *
 * Cards stand on their own: one card can be in several decks, and changing
 * it changes it everywhere. Cards are returned as typed arrays. Access checks
 * belong to the caller (PressPrimer_Flashcards_Capabilities).
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Card {

	/**
	 * Fields with formatted text
	 *
	 * @since 1.0.0
	 * @var string[]
	 */
	const TEXTS = [ 'front', 'back', 'explanation' ];

	/**
	 * Get a card
	 *
	 * @since 1.0.0
	 *
	 * @param int $id Card id.
	 * @return array|null
	 */
	public static function get( $id ) {
		return self::get_many( [ $id ] )[0] ?? null;
	}

	/**
	 * Get several cards
	 *
	 * @since 1.0.0
	 *
	 * @param int[] $ids Card ids.
	 * @return array[] Cards that exist, in the order of the ids.
	 */
	public static function get_many( array $ids ) {
		global $wpdb;

		$ids   = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		$found = [];

		foreach ( array_chunk( $ids, 1000 ) as $chunk ) {
			// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- One %d for each id.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE id IN ( ' . implode( ', ', array_fill( 0, count( $chunk ), '%d' ) ) . ' )',
					array_merge( [ PressPrimer_Flashcards_Schema::table( 'cards' ) ], $chunk )
				),
				ARRAY_A
			);
			// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

			$found += array_column( (array) $rows, null, 'id' );
		}

		return self::hydrate(
			array_values(
				array_filter(
					array_map(
						static function ( $id ) use ( $found ) {
							return $found[ $id ] ?? null;
						},
						$ids
					)
				)
			)
		);
	}

	/**
	 * Get a deck's cards in order
	 *
	 * @since 1.0.0
	 *
	 * @param int  $deck_id    Deck id.
	 * @param bool $with_terms Whether to look up categories and tags.
	 * @return array[]
	 */
	public static function get_by_deck( $deck_id, $with_terms = true ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT c.* FROM %i dc INNER JOIN %i c ON c.id = dc.card_id WHERE dc.deck_id = %d ORDER BY dc.position ASC, c.id ASC',
				PressPrimer_Flashcards_Schema::table( 'deck_cards' ),
				PressPrimer_Flashcards_Schema::table( 'cards' ),
				$deck_id
			),
			ARRAY_A
		);

		return self::hydrate( (array) $rows, $with_terms );
	}

	/**
	 * Ids of a deck's cards in order
	 *
	 * @since 1.0.0
	 *
	 * @param int $deck_id Deck id.
	 * @return int[]
	 */
	public static function get_ids( $deck_id ) {
		global $wpdb;

		return array_map(
			'intval',
			(array) $wpdb->get_col(
				$wpdb->prepare( 'SELECT card_id FROM %i WHERE deck_id = %d ORDER BY position ASC, card_id ASC', PressPrimer_Flashcards_Schema::table( 'deck_cards' ), $deck_id )
			)
		);
	}

	/**
	 * Find cards in the library, most recently changed first
	 *
	 * @since 1.0.0
	 *
	 * @param array $args {
	 *     Optional filters.
	 *
	 *     @type int    $author_id Only this author's cards. Default 0 (any).
	 *     @type string $search    Text on the card. Default ''.
	 *     @type int    $category  Only this category and those below it. Default 0 (any).
	 *     @type int    $tag       Only this tag. Default 0 (any).
	 *     @type int    $deck_id   Only this deck; -1 for cards in no deck. Default 0 (any).
	 *     @type string $orderby   front, decks or updated_at (default).
	 *     @type string $order     asc or desc. Default desc.
	 *     @type int    $page      Page number. Default 1.
	 *     @type int    $per_page  Cards per page, 1 to 100. Default 20.
	 * }
	 * @return array { items: array[], total: int }
	 */
	public static function query( array $args = [] ) {
		global $wpdb;

		$cards      = PressPrimer_Flashcards_Schema::table( 'cards' );
		$deck_cards = PressPrimer_Flashcards_Schema::table( 'deck_cards' );
		$card_terms = PressPrimer_Flashcards_Schema::table( 'card_terms' );
		$author     = absint( $args['author_id'] ?? 0 );
		$deck_id    = (int) ( $args['deck_id'] ?? 0 );
		// Cards are stored as HTML, where a less-than sign is written out.
		$search   = trim( esc_html( (string) ( $args['search'] ?? '' ) ) );
		$per_page = min( 100, max( 1, absint( $args['per_page'] ?? 20 ) ) );
		$page     = max( 1, absint( $args['page'] ?? 1 ) );
		$is_asc   = 'asc' === ( $args['order'] ?? '' ) ? 1 : 0;
		$orderby  = in_array( $args['orderby'] ?? '', [ 'front', 'decks' ], true ) ? $args['orderby'] : 'updated_at';
		$like     = '%' . $wpdb->esc_like( $search ) . '%';
		$branches = [];

		foreach ( [ 'category', 'tag' ] as $taxonomy ) {
			$term_id = absint( $args[ $taxonomy ] ?? 0 );

			// '' is any term. A deleted term is 0, which matches nothing.
			$branches[] = $term_id ? implode( ',', PressPrimer_Flashcards_Term::get_branch( $term_id ) + [ 0 ] ) : '';
		}

		// A deck id of -1 finds the cards that are in no deck.
		$filters = [
			$author,
			$author,
			$search,
			$like,
			$like,
			$like,
			$deck_id,
			$deck_cards,
			$deck_id,
			$deck_id,
			$deck_cards,
			$branches[0],
			$card_terms,
			$branches[0],
			$branches[1],
			$card_terms,
			$branches[1],
		];

		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The values are in one list.
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.*, ( SELECT COUNT(*) FROM %i n WHERE n.card_id = c.id ) AS decks FROM %i c
				WHERE ( 0 = %d OR c.author_id = %d )
					AND ( '' = %s OR c.front LIKE %s OR c.back LIKE %s OR c.explanation LIKE %s )
					AND ( 0 >= %d OR EXISTS ( SELECT 1 FROM %i dc WHERE dc.card_id = c.id AND dc.deck_id = %d ) )
					AND ( 0 <= %d OR NOT EXISTS ( SELECT 1 FROM %i dc WHERE dc.card_id = c.id ) )
					AND ( '' = %s OR EXISTS ( SELECT 1 FROM %i ct WHERE ct.card_id = c.id AND FIND_IN_SET( ct.term_id, %s ) ) )
					AND ( '' = %s OR EXISTS ( SELECT 1 FROM %i ct WHERE ct.card_id = c.id AND FIND_IN_SET( ct.term_id, %s ) ) )
				ORDER BY IF( %d, %i, NULL ) ASC, IF( %d, NULL, %i ) DESC, c.id DESC LIMIT %d OFFSET %d",
				array_merge( [ $deck_cards, $cards ], $filters, [ $is_asc, $orderby, $is_asc, $orderby, $per_page, ( $page - 1 ) * $per_page ] )
			),
			ARRAY_A
		);
		$total = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i c
				WHERE ( 0 = %d OR c.author_id = %d )
					AND ( '' = %s OR c.front LIKE %s OR c.back LIKE %s OR c.explanation LIKE %s )
					AND ( 0 >= %d OR EXISTS ( SELECT 1 FROM %i dc WHERE dc.card_id = c.id AND dc.deck_id = %d ) )
					AND ( 0 <= %d OR NOT EXISTS ( SELECT 1 FROM %i dc WHERE dc.card_id = c.id ) )
					AND ( '' = %s OR EXISTS ( SELECT 1 FROM %i ct WHERE ct.card_id = c.id AND FIND_IN_SET( ct.term_id, %s ) ) )
					AND ( '' = %s OR EXISTS ( SELECT 1 FROM %i ct WHERE ct.card_id = c.id AND FIND_IN_SET( ct.term_id, %s ) ) )",
				array_merge( [ $cards ], $filters )
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		return [
			'items' => self::hydrate( (array) $rows ),
			'total' => (int) $total,
		];
	}

	/**
	 * The decks each card is in
	 *
	 * @since 1.0.0
	 *
	 * @param int[] $card_ids Card ids.
	 * @return array<int,array[]> Card id => decks as { id, title }.
	 */
	public static function get_decks( array $card_ids ) {
		global $wpdb;

		$found = array_fill_keys( $card_ids, [] );

		foreach ( array_chunk( $card_ids, 1000 ) as $chunk ) {
			// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- One %d for each id.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT dc.card_id, d.id, d.title, d.author_id FROM %i dc INNER JOIN %i d ON d.id = dc.deck_id
					WHERE dc.card_id IN ( ' . implode( ', ', array_fill( 0, count( $chunk ), '%d' ) ) . ' ) ORDER BY d.title ASC, d.id ASC',
					array_merge( [ PressPrimer_Flashcards_Schema::table( 'deck_cards' ), PressPrimer_Flashcards_Schema::table( 'decks' ) ], $chunk )
				),
				ARRAY_A
			);
			// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

			foreach ( (array) $rows as $row ) {
				$found[ (int) $row['card_id'] ][] = [
					'id'        => (int) $row['id'],
					'title'     => $row['title'],
					'author_id' => (int) $row['author_id'],
				];
			}
		}

		return $found;
	}

	/**
	 * Create a card
	 *
	 * @since 1.0.0
	 *
	 * @param array $data      Fields: front, back, explanation, categories, tags.
	 * @param int   $author_id Author's user id.
	 * @return array|WP_Error The new card.
	 */
	public static function create( array $data, $author_id ) {
		$error = self::check( $data );
		$id    = $error ? $error : self::insert( $data, $author_id );

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		self::save_terms( $id, $data );

		return self::get( $id );
	}

	/**
	 * Create cards at the end of a deck; they belong to the deck's author
	 *
	 * Nothing is saved unless every card is valid.
	 *
	 * @since 1.0.0
	 *
	 * @param int     $deck_id Deck id.
	 * @param array[] $cards   Card fields: front, back, explanation, categories, tags.
	 * @param bool    $attach  Whether to add them to the deck's end now. A caller
	 *                         that mixes in other cards does it itself.
	 * @return array[]|WP_Error The new cards.
	 */
	public static function create_many( $deck_id, array $cards, $attach = true ) {
		$deck = PressPrimer_Flashcards_Deck::get( $deck_id );
		$ids  = [];
		$rows = [];

		foreach ( $cards as $card ) {
			$error = self::check( (array) $card );

			if ( $error ) {
				return $error;
			}
		}

		foreach ( $cards as $card ) {
			$id = self::insert( (array) $card, $deck['author_id'] );

			if ( is_wp_error( $id ) ) {
				PressPrimer_Flashcards_Schema::insert_numbers( 'card_terms', $rows );
				self::attach( $deck_id, $ids );

				return $id;
			}

			$ids[] = $id;

			foreach ( self::get_term_ids( (array) $card ) as $term_ids ) {
				foreach ( $term_ids as $term_id ) {
					$rows[] = [
						'card_id' => $id,
						'term_id' => $term_id,
					];
				}
			}
		}

		PressPrimer_Flashcards_Schema::insert_numbers( 'card_terms', $rows );

		if ( $attach ) {
			self::attach( $deck_id, $ids );
		}

		return self::get_many( $ids );
	}

	/**
	 * Write a new card, without its categories and tags
	 *
	 * @since 1.0.0
	 *
	 * @param array $data      Checked fields.
	 * @param int   $author_id Author's user id.
	 * @return int|WP_Error Card id.
	 */
	private static function insert( array $data, $author_id ) {
		global $wpdb;

		$now   = current_time( 'mysql', true );
		$saved = $wpdb->insert(
			PressPrimer_Flashcards_Schema::table( 'cards' ),
			self::sanitize( $data ) + [
				'explanation' => '',
				'author_id'   => absint( $author_id ),
				'created_at'  => $now,
				'updated_at'  => $now,
			]
		);

		if ( ! $saved ) {
			return self::not_saved();
		}

		return $wpdb->insert_id;
	}

	/**
	 * Update a card, in every deck it is in
	 *
	 * Learners keep their schedule: fixing a typo should not reset it.
	 *
	 * @since 1.0.0
	 *
	 * @param array $card Current card.
	 * @param array $data Fields to change: front, back, explanation, categories, tags.
	 * @return array|WP_Error The updated card.
	 */
	public static function update( array $card, array $data ) {
		global $wpdb;

		$error = self::check( $data, $card );

		if ( $error ) {
			return $error;
		}

		$fields = self::sanitize( $data ) + [ 'updated_at' => current_time( 'mysql', true ) ];

		if ( false === $wpdb->update( PressPrimer_Flashcards_Schema::table( 'cards' ), $fields, [ 'id' => $card['id'] ] ) ) {
			return self::not_saved();
		}

		self::save_terms( $card['id'], $data );

		return self::get( $card['id'] );
	}

	/**
	 * Save the categories and tags present in the input
	 *
	 * @since 1.0.0
	 *
	 * @param int   $id   Card id.
	 * @param array $data Raw fields.
	 */
	private static function save_terms( $id, array $data ) {
		foreach ( self::get_term_ids( $data ) as $taxonomy => $term_ids ) {
			PressPrimer_Flashcards_Term::set_for_card( $id, $taxonomy, $term_ids );
		}
	}

	/**
	 * Ids of the categories and tags in the input, creating new ones
	 *
	 * @since 1.0.0
	 *
	 * @param array $data Fields, perhaps with categories and tags.
	 * @return array<string,int[]> Taxonomy => term ids; only what the input has.
	 */
	private static function get_term_ids( array $data ) {
		$ids = [];

		foreach (
			[
				'categories' => 'category',
				'tags'       => 'tag',
			] as $key => $taxonomy
		) {
			if ( isset( $data[ $key ] ) ) {
				$ids[ $taxonomy ] = PressPrimer_Flashcards_Term::resolve( $taxonomy, $data[ $key ] );
			}
		}

		return $ids;
	}

	/**
	 * Delete a card from the library, every deck and all progress
	 *
	 * @since 1.0.0
	 *
	 * @param array $card Card.
	 */
	public static function delete( array $card ) {
		global $wpdb;

		$decks = self::get_decks( [ $card['id'] ] )[ $card['id'] ];

		foreach ( [ 'progress', 'deck_cards', 'card_terms' ] as $table ) {
			$wpdb->delete( PressPrimer_Flashcards_Schema::table( $table ), [ 'card_id' => $card['id'] ] );
		}

		$wpdb->delete( PressPrimer_Flashcards_Schema::table( 'cards' ), [ 'id' => $card['id'] ] );

		foreach ( $decks as $deck ) {
			PressPrimer_Flashcards_Deck::refresh_card_count( $deck['id'] );
		}
	}

	/**
	 * Add existing cards to the end of a deck
	 *
	 * Cards that are already in it stay where they are.
	 *
	 * @since 1.0.0
	 *
	 * @param int   $deck_id Deck id.
	 * @param int[] $ids     Card ids.
	 */
	public static function attach( $deck_id, array $ids ) {
		global $wpdb;

		$table    = PressPrimer_Flashcards_Schema::table( 'deck_cards' );
		$position = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(position) FROM %i WHERE deck_id = %d', $table, $deck_id ) );

		$rows = [];

		foreach ( $ids as $id ) {
			$rows[] = [
				'deck_id'  => $deck_id,
				'card_id'  => $id,
				'position' => ++$position,
			];
		}

		PressPrimer_Flashcards_Schema::insert_numbers( 'deck_cards', $rows );

		PressPrimer_Flashcards_Deck::refresh_card_count( $deck_id );
	}

	/**
	 * Take cards out of a deck; they stay in the library
	 *
	 * @since 1.0.0
	 *
	 * @param int   $deck_id Deck id.
	 * @param int[] $ids     Card ids.
	 */
	public static function detach( $deck_id, array $ids ) {
		global $wpdb;

		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			$wpdb->query(
				$wpdb->prepare(
					'DELETE FROM %i WHERE deck_id = %d AND card_id IN ( ' . implode( ', ', array_fill( 0, count( $chunk ), '%d' ) ) . ' )',
					array_merge( [ PressPrimer_Flashcards_Schema::table( 'deck_cards' ), $deck_id ], $chunk )
				)
			);
		}

		PressPrimer_Flashcards_Deck::refresh_card_count( $deck_id );
	}

	/**
	 * Put a deck's cards in a new order
	 *
	 * Ids from other decks are ignored; cards left out keep their relative
	 * order after the listed ones.
	 *
	 * @since 1.0.0
	 *
	 * @param int   $deck_id Deck id.
	 * @param int[] $ids     Card ids in the wanted order.
	 */
	public static function reorder( $deck_id, array $ids ) {
		$current = self::get_ids( $deck_id );
		$listed  = array_values( array_intersect( array_unique( array_map( 'absint', $ids ) ), $current ) );
		$ordered = array_merge( $listed, array_diff( $current, $listed ) );

		if ( $ordered === $current ) {
			return;
		}

		$rows = [];

		foreach ( $ordered as $index => $id ) {
			$rows[] = [
				'deck_id'  => $deck_id,
				'card_id'  => $id,
				'position' => $index + 1,
			];
		}

		PressPrimer_Flashcards_Schema::transaction(
			static function () use ( $rows ) {
				PressPrimer_Flashcards_Schema::insert_numbers( 'deck_cards', $rows, 'position' );
			}
		);
	}

	/**
	 * Sanitize the formatted texts present in the input
	 *
	 * @since 1.0.0
	 *
	 * @param array $data Raw fields.
	 * @return array Clean fields; other keys are dropped.
	 */
	public static function sanitize( array $data ) {
		$clean  = [];
		$styles = static function () {
			return [ 'color', 'background-color', 'text-align', 'text-decoration' ];
		};

		// Text color and alignment, but nothing that could move or cover things.
		add_filter( 'safe_style_css', $styles, 99 );

		foreach ( self::TEXTS as $key ) {
			if ( isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ) {
				$clean[ $key ] = trim( wp_kses( (string) $data[ $key ], self::allowed_html() ) );
			}
		}

		remove_filter( 'safe_style_css', $styles, 99 );

		if ( isset( $clean['explanation'] ) && self::is_blank( $clean['explanation'] ) ) {
			$clean['explanation'] = '';
		}

		return $clean;
	}

	/**
	 * HTML allowed on a card
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public static function allowed_html() {
		$text = [
			'dir'   => true,
			'lang'  => true,
			'style' => true,
		];

		return [
			'p'          => $text,
			'br'         => [],
			'strong'     => $text,
			'b'          => $text,
			'em'         => $text,
			'i'          => $text,
			'u'          => $text,
			's'          => $text,
			'sub'        => $text,
			'sup'        => $text,
			'span'       => $text,
			'code'       => $text,
			'pre'        => $text,
			'blockquote' => $text,
			'ul'         => $text,
			'ol'         => $text,
			'li'         => $text,
			'a'          => [
				'href'   => true,
				'target' => true,
				'rel'    => true,
			],
			'img'        => [
				'src'    => true,
				'alt'    => true,
				'width'  => true,
				'height' => true,
			],
		];
	}

	/**
	 * Check that both sides have text or an image
	 *
	 * @since 1.0.0
	 *
	 * @param array $data Raw fields.
	 * @param array $card Current card, when changing one.
	 * @return WP_Error|null
	 */
	public static function check( array $data, array $card = [] ) {
		$fields = self::sanitize( $data ) + $card;

		if ( self::is_blank( $fields['front'] ?? '' ) || self::is_blank( $fields['back'] ?? '' ) ) {
			return new WP_Error( 'pressprimer_flashcards_empty_side', __( 'Each card needs a front and a back.', 'pressprimer-flashcards' ), [ 'status' => 400 ] );
		}

		return null;
	}

	/**
	 * Whether HTML has neither text nor an image
	 *
	 * @since 1.0.0
	 *
	 * @param string $html Sanitized HTML.
	 * @return bool
	 */
	private static function is_blank( $html ) {
		return '' === trim( str_replace( '&nbsp;', ' ', wp_strip_all_tags( $html ) ) ) && false === strpos( $html, '<img' );
	}

	/**
	 * A card side as one line of plain text, for lists
	 *
	 * @since 1.0.0
	 *
	 * @param string $html Card side.
	 * @return string
	 */
	public static function excerpt( $html ) {
		$text = trim( html_entity_decode( wp_strip_all_tags( str_replace( [ '<br', '</p>', '</li>' ], [ ' <br', ' </p>', ' </li>' ], $html ) ), ENT_QUOTES, 'UTF-8' ) );

		return '' === $text ? __( '(image)', 'pressprimer-flashcards' ) : wp_html_excerpt( $text, 140, '…' );
	}

	/**
	 * Give database rows their types, and their categories and tags
	 *
	 * @since 1.0.0
	 *
	 * @param array[] $rows       Database rows.
	 * @param bool    $with_terms Whether to look up categories and tags.
	 * @return array[]
	 */
	private static function hydrate( array $rows, $with_terms = true ) {
		$ids   = array_map( 'intval', array_column( $rows, 'id' ) );
		$terms = $with_terms ? PressPrimer_Flashcards_Term::get_for_cards( $ids ) : [];

		return array_map(
			static function ( $row ) use ( $terms ) {
				foreach ( [ 'id', 'author_id', 'decks' ] as $key ) {
					if ( isset( $row[ $key ] ) ) {
						$row[ $key ] = (int) $row[ $key ];
					}
				}

				return $row + ( $terms[ $row['id'] ] ?? [] );
			},
			$rows
		);
	}

	/**
	 * The error for a failed write
	 *
	 * @since 1.0.0
	 *
	 * @return WP_Error
	 */
	private static function not_saved() {
		return new WP_Error( 'pressprimer_flashcards_not_saved', __( 'The card could not be saved.', 'pressprimer-flashcards' ), [ 'status' => 500 ] );
	}
}

<?php
/**
 * Deck model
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
 * Deck class
 *
 * Reads and writes decks. Decks are returned as typed arrays. Access
 * checks belong to the caller (PressPrimer_Flashcards_Capabilities).
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Deck {

	/**
	 * Allowed deck states
	 *
	 * @since 1.0.0
	 * @var string[]
	 */
	const STATUSES = [ 'draft', 'published', 'private' ];

	/**
	 * Get a deck
	 *
	 * @since 1.0.0
	 *
	 * @param int $id Deck id.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', PressPrimer_Flashcards_Schema::table( 'decks' ), $id ),
			ARRAY_A
		);

		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * Query decks, most recently updated first
	 *
	 * @since 1.0.0
	 *
	 * @param array $args {
	 *     Optional filters.
	 *
	 *     @type int    $author_id Only this author's decks. Default 0 (any).
	 *     @type string $status    Only this state. Default '' (any).
	 *     @type string $search    Text in the title. Default ''.
	 *     @type string $orderby   title, status, card_count or updated_at (default).
	 *     @type string $order     asc or desc. Default desc.
	 *     @type int    $page      Page number. Default 1.
	 *     @type int    $per_page  Decks per page, 1 to 100. Default 20.
	 * }
	 * @return array { items: array[], total: int }
	 */
	public static function query( array $args = [] ) {
		global $wpdb;

		$author   = absint( $args['author_id'] ?? 0 );
		$status   = (string) ( $args['status'] ?? '' );
		$search   = trim( (string) ( $args['search'] ?? '' ) );
		$like     = '%' . $wpdb->esc_like( $search ) . '%';
		$per_page = min( 100, max( 1, absint( $args['per_page'] ?? 20 ) ) );
		$page     = max( 1, absint( $args['page'] ?? 1 ) );
		$orderby  = in_array( $args['orderby'] ?? '', [ 'title', 'status', 'card_count' ], true ) ? $args['orderby'] : 'updated_at';
		$order    = 'asc' === ( $args['order'] ?? '' ) ? 'ASC' : 'DESC';
		$table    = PressPrimer_Flashcards_Schema::table( 'decks' );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $order is one of two fixed words.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i
				WHERE ( 0 = %d OR author_id = %d ) AND ( '' = %s OR status = %s ) AND ( '' = %s OR title LIKE %s )
				ORDER BY %i {$order}, id DESC LIMIT %d OFFSET %d",
				$table,
				$author,
				$author,
				$status,
				$status,
				$search,
				$like,
				$orderby,
				$per_page,
				( $page - 1 ) * $per_page
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$total = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i
				WHERE ( 0 = %d OR author_id = %d ) AND ( '' = %s OR status = %s ) AND ( '' = %s OR title LIKE %s )",
				$table,
				$author,
				$author,
				$status,
				$status,
				$search,
				$like
			)
		);

		return [
			'items' => array_map( [ __CLASS__, 'hydrate' ], (array) $rows ),
			'total' => (int) $total,
		];
	}

	/**
	 * Create a deck
	 *
	 * @since 1.0.0
	 *
	 * @param array $data      Deck fields: title, description, status, theme, accent.
	 * @param int   $author_id Author's user id.
	 * @return array|WP_Error The new deck.
	 */
	public static function create( array $data, $author_id ) {
		global $wpdb;

		$fields = self::sanitize( $data );

		if ( '' === ( $fields['title'] ?? '' ) ) {
			return self::missing_title();
		}

		$now    = current_time( 'mysql', true );
		$fields = array_merge(
			[
				'description' => '',
				'status'      => 'draft',
				'theme'       => '',
				'accent'      => '',
			],
			$fields,
			[
				'author_id'  => absint( $author_id ),
				'created_at' => $now,
				'updated_at' => $now,
			]
		);

		if ( ! $wpdb->insert( PressPrimer_Flashcards_Schema::table( 'decks' ), $fields ) ) {
			return new WP_Error( 'pressprimer_flashcards_not_saved', __( 'The deck could not be saved.', 'pressprimer-flashcards' ), [ 'status' => 500 ] );
		}

		return self::get( $wpdb->insert_id );
	}

	/**
	 * Update a deck
	 *
	 * @since 1.0.0
	 *
	 * @param int   $id   Deck id.
	 * @param array $data Fields to change.
	 * @return array|WP_Error The updated deck.
	 */
	public static function update( $id, array $data ) {
		global $wpdb;

		$fields = self::sanitize( $data );

		if ( isset( $fields['title'] ) && '' === $fields['title'] ) {
			return self::missing_title();
		}

		$fields['updated_at'] = current_time( 'mysql', true );

		if ( false === $wpdb->update( PressPrimer_Flashcards_Schema::table( 'decks' ), $fields, [ 'id' => absint( $id ) ] ) ) {
			return new WP_Error( 'pressprimer_flashcards_not_saved', __( 'The deck could not be saved.', 'pressprimer-flashcards' ), [ 'status' => 500 ] );
		}

		return self::get( $id );
	}

	/**
	 * Delete a deck with its cards and all progress on it
	 *
	 * @since 1.0.0
	 *
	 * @param int $id Deck id.
	 */
	public static function delete( $id ) {
		global $wpdb;

		$id = absint( $id );

		$wpdb->delete( PressPrimer_Flashcards_Schema::table( 'progress' ), [ 'deck_id' => $id ] );
		$wpdb->delete( PressPrimer_Flashcards_Schema::table( 'cards' ), [ 'deck_id' => $id ] );
		$wpdb->delete( PressPrimer_Flashcards_Schema::table( 'decks' ), [ 'id' => $id ] );
	}

	/**
	 * Recount a deck's cards and mark it as changed
	 *
	 * @since 1.0.0
	 *
	 * @param int $id Deck id.
	 */
	public static function refresh_card_count( $id ) {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET card_count = ( SELECT COUNT(*) FROM %i WHERE deck_id = %d ), updated_at = %s WHERE id = %d',
				PressPrimer_Flashcards_Schema::table( 'decks' ),
				PressPrimer_Flashcards_Schema::table( 'cards' ),
				$id,
				current_time( 'mysql', true ),
				$id
			)
		);
	}

	/**
	 * Sanitize the deck fields present in the input
	 *
	 * @since 1.0.0
	 *
	 * @param array $data Raw fields.
	 * @return array Clean fields; unknown keys are dropped.
	 */
	public static function sanitize( array $data ) {
		$clean = [];

		if ( isset( $data['title'] ) ) {
			$clean['title'] = trim( mb_substr( self::plain_text( sanitize_text_field( (string) $data['title'] ) ), 0, 200 ) );
		}

		if ( isset( $data['description'] ) ) {
			$clean['description'] = self::plain_text( sanitize_textarea_field( (string) $data['description'] ) );
		}

		if ( isset( $data['status'] ) && in_array( $data['status'], self::STATUSES, true ) ) {
			$clean['status'] = $data['status'];
		}

		if ( isset( $data['theme'] ) ) {
			$clean['theme'] = substr( sanitize_key( (string) $data['theme'] ), 0, 32 );
		}

		if ( isset( $data['accent'] ) ) {
			$clean['accent'] = (string) sanitize_hex_color( (string) $data['accent'] );
		}

		return $clean;
	}

	/**
	 * Copy a deck and its cards as a draft
	 *
	 * @since 1.0.0
	 *
	 * @param array $deck      Deck to copy.
	 * @param int   $author_id Author of the copy.
	 * @return array|WP_Error The new deck.
	 */
	public static function duplicate( array $deck, $author_id ) {
		/* translators: %s: deck title */
		$title = sprintf( __( '%s (Copy)', 'pressprimer-flashcards' ), mb_substr( $deck['title'], 0, 180 ) );
		$copy  = self::create(
			array_merge(
				$deck,
				[
					'title'  => $title,
					'status' => 'draft',
				]
			),
			$author_id
		);
		$cards = PressPrimer_Flashcards_Card::get_by_deck( $deck['id'] );

		if ( is_wp_error( $copy ) || ! $cards ) {
			return $copy;
		}

		$created = PressPrimer_Flashcards_Card::create_many( $copy['id'], $cards );

		if ( is_wp_error( $created ) ) {
			self::delete( $copy['id'] );
			return $created;
		}

		return self::get( $copy['id'] );
	}

	/**
	 * Undo the entities WordPress adds while sanitizing plain text
	 *
	 * After a less-than sign, sanitize_text_field() also escapes what follows it.
	 * These fields are always escaped as text on output, so learners would see
	 * "pH &lt; 7".
	 *
	 * @since 1.0.0
	 *
	 * @param string $text Sanitized text.
	 * @return string
	 */
	public static function plain_text( $text ) {
		return wp_specialchars_decode( $text, ENT_QUOTES );
	}

	/**
	 * Give a database row its types
	 *
	 * @since 1.0.0
	 *
	 * @param array $row Database row.
	 * @return array
	 */
	private static function hydrate( array $row ) {
		foreach ( [ 'id', 'author_id', 'card_count' ] as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}

		return $row;
	}

	/**
	 * The error for a deck without a title
	 *
	 * @since 1.0.0
	 *
	 * @return WP_Error
	 */
	private static function missing_title() {
		return new WP_Error( 'pressprimer_flashcards_missing_title', __( 'Give the deck a title.', 'pressprimer-flashcards' ), [ 'status' => 400 ] );
	}
}

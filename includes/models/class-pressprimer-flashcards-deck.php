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
	 * Ways to study a deck: only cards, marking each one right or wrong, or
	 * rating how well it was known for spaced practice
	 *
	 * @since 1.0.0
	 * @var string[]
	 */
	const STUDY_MODES = [ 'cards', 'check', 'spaced' ];

	/**
	 * Answer buttons whose text can be changed: two for right or wrong, four
	 * for spaced practice
	 *
	 * @since 1.0.0
	 * @var string[]
	 */
	const BUTTONS = [ 'missed', 'got', 'again', 'hard', 'good', 'easy' ];

	/**
	 * Longest text for a button; four have to fit next to each other
	 *
	 * @since 1.0.0
	 * @var int
	 */
	const BUTTON_LENGTH = 20;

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
		$is_asc   = 'asc' === ( $args['order'] ?? '' ) ? 1 : 0;
		$table    = PressPrimer_Flashcards_Schema::table( 'decks' );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i
				WHERE ( 0 = %d OR author_id = %d ) AND ( '' = %s OR status = %s ) AND ( '' = %s OR title LIKE %s )
				ORDER BY IF( %d, %i, NULL ) ASC, IF( %d, NULL, %i ) DESC, id DESC LIMIT %d OFFSET %d",
				$table,
				$author,
				$author,
				$status,
				$status,
				$search,
				$like,
				$is_asc,
				$orderby,
				$is_asc,
				$orderby,
				$per_page,
				( $page - 1 ) * $per_page
			),
			ARRAY_A
		);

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
	 * @param array $data      Deck fields: title, description, status, theme, accent, study_mode,
	 *                         button_labels, shuffle, swap_sides.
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
				'description'   => '',
				'status'        => 'draft',
				'theme'         => '',
				'accent'        => '',
				'study_mode'    => '',
				'button_labels' => '',
				'shuffle'       => 0,
				'swap_sides'    => 0,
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
	 * Delete a deck
	 *
	 * Its cards stay in the library, and learners keep their progress on them.
	 *
	 * @since 1.0.0
	 *
	 * @param int $id Deck id.
	 */
	public static function delete( $id ) {
		global $wpdb;

		$id = absint( $id );

		$wpdb->delete( PressPrimer_Flashcards_Schema::table( 'deck_cards' ), [ 'deck_id' => $id ] );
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
				PressPrimer_Flashcards_Schema::table( 'deck_cards' ),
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

		if ( isset( $data['study_mode'] ) ) {
			$clean['study_mode'] = in_array( $data['study_mode'], self::STUDY_MODES, true ) ? $data['study_mode'] : '';
		}

		if ( isset( $data['button_labels'] ) ) {
			$labels                 = array_filter( self::sanitize_labels( $data['button_labels'] ), 'strlen' );
			$clean['button_labels'] = $labels ? wp_json_encode( $labels, JSON_UNESCAPED_UNICODE ) : '';
		}

		foreach ( [ 'shuffle', 'swap_sides' ] as $key ) {
			if ( isset( $data[ $key ] ) ) {
				$clean[ $key ] = rest_sanitize_boolean( $data[ $key ] ) ? 1 : 0;
			}
		}

		return $clean;
	}

	/**
	 * Clean the texts for the answer buttons
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $labels Texts by button.
	 * @return array<string,string> A text for each of BUTTONS; empty for the usual one.
	 */
	public static function sanitize_labels( $labels ) {
		$clean = [];

		foreach ( self::BUTTONS as $button ) {
			$label            = is_array( $labels ) && is_string( $labels[ $button ] ?? null ) ? $labels[ $button ] : '';
			$clean[ $button ] = trim( mb_substr( self::plain_text( sanitize_text_field( $label ) ), 0, self::BUTTON_LENGTH ) );
		}

		return $clean;
	}

	/**
	 * Texts for a deck's answer buttons: its own, or else the site's
	 *
	 * @since 1.0.0
	 *
	 * @param array $deck Deck.
	 * @return array<string,string> Empty for the usual, translated text.
	 */
	public static function get_button_labels( array $deck ) {
		return array_merge( PressPrimer_Flashcards_Settings::get( 'button_labels' ), array_filter( $deck['button_labels'], 'strlen' ) );
	}

	/**
	 * How a deck is studied: its own choice, or else the site's
	 *
	 * @since 1.0.0
	 *
	 * @param array $deck Deck.
	 * @return string One of STUDY_MODES.
	 */
	public static function get_study_mode( array $deck ) {
		return $deck['study_mode'] ? $deck['study_mode'] : PressPrimer_Flashcards_Settings::get( 'study_mode' );
	}

	/**
	 * Copy a deck as a draft that holds the same cards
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

		if ( is_wp_error( $copy ) ) {
			return $copy;
		}

		PressPrimer_Flashcards_Card::attach( $copy['id'], PressPrimer_Flashcards_Card::get_ids( $deck['id'] ) );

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

		$row['shuffle']       = (bool) $row['shuffle'];
		$row['swap_sides']    = (bool) $row['swap_sides'];
		$row['button_labels'] = self::sanitize_labels( json_decode( $row['button_labels'], true ) );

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

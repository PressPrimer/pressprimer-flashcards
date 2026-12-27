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
 * Reads and writes the cards of a deck. Cards are returned as typed arrays.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Card {

	/**
	 * Get a card
	 *
	 * @since 1.0.0
	 *
	 * @param int $id Card id.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', PressPrimer_Flashcards_Schema::table( 'cards' ), $id ),
			ARRAY_A
		);

		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * Get a deck's cards in order
	 *
	 * @since 1.0.0
	 *
	 * @param int $deck_id Deck id.
	 * @return array[]
	 */
	public static function get_by_deck( $deck_id ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE deck_id = %d ORDER BY position ASC, id ASC',
				PressPrimer_Flashcards_Schema::table( 'cards' ),
				$deck_id
			),
			ARRAY_A
		);

		return array_map( [ __CLASS__, 'hydrate' ], (array) $rows );
	}

	/**
	 * Add cards to the end of a deck
	 *
	 * Nothing is saved unless every card is valid.
	 *
	 * @since 1.0.0
	 *
	 * @param int     $deck_id Deck id.
	 * @param array[] $cards   Card fields: front, back, tags.
	 * @return array[]|WP_Error The new cards.
	 */
	public static function create_many( $deck_id, array $cards ) {
		global $wpdb;

		$table = PressPrimer_Flashcards_Schema::table( 'cards' );
		$clean = [];

		foreach ( $cards as $card ) {
			$fields = self::sanitize( (array) $card );
			$error  = self::validate(
				$fields + [
					'front' => '',
					'back'  => '',
				]
			);

			if ( $error ) {
				return $error;
			}

			$clean[] = $fields + [ 'tags' => '' ];
		}

		$position = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(position) FROM %i WHERE deck_id = %d', $table, $deck_id ) );
		$now      = current_time( 'mysql', true );
		$created  = [];

		foreach ( $clean as $fields ) {
			$fields['deck_id']    = absint( $deck_id );
			$fields['position']   = ++$position;
			$fields['created_at'] = $now;
			$fields['updated_at'] = $now;

			if ( ! $wpdb->insert( $table, $fields ) ) {
				PressPrimer_Flashcards_Deck::refresh_card_count( $deck_id );

				return self::not_saved();
			}

			$fields['id'] = $wpdb->insert_id;
			$created[]    = self::hydrate( $fields );
		}

		PressPrimer_Flashcards_Deck::refresh_card_count( $deck_id );

		return $created;
	}

	/**
	 * Update a card
	 *
	 * Learners keep their schedule: fixing a typo should not reset it.
	 *
	 * @since 1.0.0
	 *
	 * @param array $card Current card.
	 * @param array $data Fields to change: front, back, tags.
	 * @return array|WP_Error The updated card.
	 */
	public static function update( array $card, array $data ) {
		global $wpdb;

		$fields = self::sanitize( $data );
		$error  = self::validate( $fields + $card );

		if ( $error ) {
			return $error;
		}

		$fields['updated_at'] = current_time( 'mysql', true );

		if ( false === $wpdb->update( PressPrimer_Flashcards_Schema::table( 'cards' ), $fields, [ 'id' => $card['id'] ] ) ) {
			return self::not_saved();
		}

		PressPrimer_Flashcards_Deck::refresh_card_count( $card['deck_id'] );

		return self::get( $card['id'] );
	}

	/**
	 * Delete a card and all progress on it
	 *
	 * @since 1.0.0
	 *
	 * @param array $card Card.
	 */
	public static function delete( array $card ) {
		global $wpdb;

		$wpdb->delete( PressPrimer_Flashcards_Schema::table( 'progress' ), [ 'card_id' => $card['id'] ] );
		$wpdb->delete( PressPrimer_Flashcards_Schema::table( 'cards' ), [ 'id' => $card['id'] ] );

		PressPrimer_Flashcards_Deck::refresh_card_count( $card['deck_id'] );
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
		global $wpdb;

		$current = array_column( self::get_by_deck( $deck_id ), 'position', 'id' );
		$listed  = array_values( array_intersect( array_unique( array_map( 'absint', $ids ) ), array_keys( $current ) ) );
		$ordered = array_merge( $listed, array_diff( array_keys( $current ), $listed ) );

		foreach ( $ordered as $index => $id ) {
			if ( $index + 1 !== $current[ $id ] ) {
				$wpdb->update( PressPrimer_Flashcards_Schema::table( 'cards' ), [ 'position' => $index + 1 ], [ 'id' => $id ] );
			}
		}
	}

	/**
	 * Sanitize the card fields present in the input
	 *
	 * Tags are stored as one comma-separated string.
	 *
	 * @since 1.0.0
	 *
	 * @param array $data Raw fields.
	 * @return array Clean fields; unknown keys are dropped.
	 */
	public static function sanitize( array $data ) {
		$clean = [];

		foreach ( [ 'front', 'back' ] as $side ) {
			if ( isset( $data[ $side ] ) && is_scalar( $data[ $side ] ) ) {
				$clean[ $side ] = trim( wp_kses( (string) $data[ $side ], self::allowed_html() ) );
			}
		}

		if ( isset( $data['tags'] ) ) {
			$tags = is_array( $data['tags'] ) ? $data['tags'] : explode( ',', (string) $data['tags'] );
			$tags = array_map(
				static function ( $tag ) {
					return is_scalar( $tag ) ? trim( str_replace( ',', ' ', PressPrimer_Flashcards_Deck::plain_text( sanitize_text_field( (string) $tag ) ) ) ) : '';
				},
				$tags
			);

			$clean['tags'] = implode( ',', array_unique( array_filter( $tags, 'strlen' ) ) );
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
			'dir'  => true,
			'lang' => true,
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
	 * @param array $fields Sanitized fields.
	 * @return WP_Error|null
	 */
	private static function validate( array $fields ) {
		foreach ( [ 'front', 'back' ] as $side ) {
			if ( '' === trim( wp_strip_all_tags( $fields[ $side ] ) ) && false === strpos( $fields[ $side ], '<img' ) ) {
				return new WP_Error( 'pressprimer_flashcards_empty_side', __( 'Each card needs a front and a back.', 'pressprimer-flashcards' ), [ 'status' => 400 ] );
			}
		}

		return null;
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
		foreach ( [ 'id', 'deck_id', 'position' ] as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}

		$row['tags'] = '' === $row['tags'] ? [] : explode( ',', $row['tags'] );

		return $row;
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

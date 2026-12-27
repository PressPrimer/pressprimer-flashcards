<?php
/**
 * Reports
 *
 * @package PressPrimer_Flashcards
 * @subpackage Services
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reports class
 *
 * Study activity by day, and learning results per deck, category, tag and
 * card, added up across learners. Guests are left out: their progress stays
 * in their browser. A card in several decks has one schedule per learner; a
 * deck only counts learners who have studied that deck.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Reports {

	/**
	 * Columns the deck report can be sorted by
	 *
	 * @since 1.0.0
	 * @var string[]
	 */
	const SORTS = [ 'title', 'cards', 'learners', 'mastery', 'forgotten' ];

	/**
	 * Columns the category and tag reports can be sorted by
	 *
	 * @since 1.0.0
	 * @var string[]
	 */
	const TERM_SORTS = [ 'name', 'cards', 'learners', 'mastery', 'forgotten' ];

	/**
	 * Site totals
	 *
	 * @since 1.0.0
	 *
	 * @param int $author_id Only this author's decks; 0 for all.
	 * @return array{decks:int,cards:int,learners:int,mastery:int}
	 */
	public static function get_totals( $author_id = 0 ) {
		global $wpdb;

		$decks = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE status = 'published' AND ( 0 = %d OR author_id = %d )",
				PressPrimer_Flashcards_Schema::table( 'decks' ),
				$author_id,
				$author_id
			)
		);

		$cards = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE ( 0 = %d OR author_id = %d )',
				PressPrimer_Flashcards_Schema::table( 'cards' ),
				$author_id,
				$author_id
			)
		);

		$learners = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT( DISTINCT s.user_id ) FROM %i s INNER JOIN %i d ON d.id = s.deck_id
				WHERE ( 0 = %d OR d.author_id = %d )',
				PressPrimer_Flashcards_Schema::table( 'study_days' ),
				PressPrimer_Flashcards_Schema::table( 'decks' ),
				$author_id,
				$author_id
			)
		);

		$mastered = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM ( SELECT DISTINCT deck_id, user_id FROM %i ) s INNER JOIN %i d ON d.id = s.deck_id
				INNER JOIN %i dc ON dc.deck_id = s.deck_id INNER JOIN %i p ON p.user_id = s.user_id AND p.card_id = dc.card_id
				WHERE p.interval_days >= %d AND ( 0 = %d OR d.author_id = %d )',
				PressPrimer_Flashcards_Schema::table( 'study_days' ),
				PressPrimer_Flashcards_Schema::table( 'decks' ),
				PressPrimer_Flashcards_Schema::table( 'deck_cards' ),
				PressPrimer_Flashcards_Schema::table( 'progress' ),
				PressPrimer_Flashcards_Scheduler::MASTERED_DAYS,
				$author_id,
				$author_id
			)
		);
		$possible = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT SUM( d.card_count ) FROM ( SELECT DISTINCT deck_id, user_id FROM %i ) s INNER JOIN %i d ON d.id = s.deck_id
				WHERE ( 0 = %d OR d.author_id = %d )',
				PressPrimer_Flashcards_Schema::table( 'study_days' ),
				PressPrimer_Flashcards_Schema::table( 'decks' ),
				$author_id,
				$author_id
			)
		);

		return [
			'decks'    => (int) $decks,
			'cards'    => (int) $cards,
			'learners' => (int) $learners,
			'mastery'  => self::percent( $mastered, $possible ),
		];
	}

	/**
	 * Cards reviewed and people studying, day by day
	 *
	 * Every day in the range is there, also the quiet ones. A learner's day
	 * is their own calendar date.
	 *
	 * @since 1.0.0
	 *
	 * @param int $days      Days to go back, 7 to 730.
	 * @param int $author_id Only this author's decks; 0 for all.
	 * @return array[] { date, cards, learners }, oldest first.
	 */
	public static function get_activity( $days = 90, $author_id = 0 ) {
		global $wpdb;

		$days  = min( 730, max( 7, absint( $days ) ) );
		$today = PressPrimer_Flashcards_Progress::today();
		$first = PressPrimer_Flashcards_Scheduler::add_days( $today, 1 - $days );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT s.studied_on, SUM( s.cards_reviewed ) AS cards, COUNT( DISTINCT s.user_id ) AS learners
				FROM %i s LEFT JOIN %i d ON d.id = s.deck_id
				WHERE s.studied_on BETWEEN %s AND %s AND ( 0 = %d OR d.author_id = %d ) GROUP BY s.studied_on',
				PressPrimer_Flashcards_Schema::table( 'study_days' ),
				PressPrimer_Flashcards_Schema::table( 'decks' ),
				$first,
				$today,
				$author_id,
				$author_id
			),
			OBJECT_K
		);

		$activity = [];

		for ( $i = 0; $i < $days; $i++ ) {
			$date       = PressPrimer_Flashcards_Scheduler::add_days( $first, $i );
			$activity[] = [
				'date'     => $date,
				'cards'    => (int) ( $rows[ $date ]->cards ?? 0 ),
				'learners' => (int) ( $rows[ $date ]->learners ?? 0 ),
			];
		}

		return $activity;
	}

	/**
	 * Results for each deck
	 *
	 * @since 1.0.0
	 *
	 * @param array $args {
	 *     Optional.
	 *
	 *     @type int    $author_id Only this author's decks. Default 0 (any).
	 *     @type string $search    Text in the title. Default ''.
	 *     @type string $orderby   One of SORTS. Default learners.
	 *     @type string $order     asc or desc. Default desc.
	 *     @type int    $page      Page number. Default 1.
	 *     @type int    $per_page  Decks per page, 1 to 100. Default 20.
	 * }
	 * @return array { items: array[], total: int }
	 */
	public static function get_decks( array $args = [] ) {
		global $wpdb;

		$author   = absint( $args['author_id'] ?? 0 );
		$search   = trim( (string) ( $args['search'] ?? '' ) );
		$like     = '%' . $wpdb->esc_like( $search ) . '%';
		$orderby  = in_array( $args['orderby'] ?? '', self::SORTS, true ) ? $args['orderby'] : 'learners';
		$order    = 'asc' === ( $args['order'] ?? '' ) ? 'ASC' : 'DESC';
		$per_page = min( 100, max( 1, absint( $args['per_page'] ?? 20 ) ) );
		$page     = max( 1, absint( $args['page'] ?? 1 ) );
		$decks    = PressPrimer_Flashcards_Schema::table( 'decks' );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $order is one of two fixed words.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT d.id, d.title, d.status, d.card_count AS cards, COALESCE( l.learners, 0 ) AS learners,
					COALESCE( r.mastered / NULLIF( l.learners * d.card_count, 0 ), 0 ) AS mastery, COALESCE( r.forgotten, 0 ) AS forgotten
				FROM %i d LEFT JOIN (
					SELECT deck_id, COUNT( DISTINCT user_id ) AS learners FROM %i GROUP BY deck_id
				) l ON l.deck_id = d.id LEFT JOIN (
					SELECT s.deck_id, SUM( p.interval_days >= %d ) AS mastered, SUM( p.lapses ) AS forgotten
					FROM ( SELECT DISTINCT deck_id, user_id FROM %i ) s
					INNER JOIN %i dc ON dc.deck_id = s.deck_id INNER JOIN %i p ON p.user_id = s.user_id AND p.card_id = dc.card_id
					GROUP BY s.deck_id
				) r ON r.deck_id = d.id
				WHERE ( 0 = %d OR d.author_id = %d ) AND ( '' = %s OR d.title LIKE %s )
				ORDER BY %i {$order}, d.id DESC LIMIT %d OFFSET %d",
				$decks,
				PressPrimer_Flashcards_Schema::table( 'study_days' ),
				PressPrimer_Flashcards_Scheduler::MASTERED_DAYS,
				PressPrimer_Flashcards_Schema::table( 'study_days' ),
				PressPrimer_Flashcards_Schema::table( 'deck_cards' ),
				PressPrimer_Flashcards_Schema::table( 'progress' ),
				$author,
				$author,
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
				"SELECT COUNT(*) FROM %i WHERE ( 0 = %d OR author_id = %d ) AND ( '' = %s OR title LIKE %s )",
				$decks,
				$author,
				$author,
				$search,
				$like
			)
		);

		return [
			'items' => array_map(
				static function ( $row ) {
					return [
						'id'        => (int) $row['id'],
						'title'     => $row['title'],
						'status'    => $row['status'],
						'cards'     => (int) $row['cards'],
						'learners'  => (int) $row['learners'],
						'mastery'   => self::percent( $row['mastery'], 1 ),
						'forgotten' => (int) $row['forgotten'],
					];
				},
				(array) $rows
			),
			'total' => (int) $total,
		];
	}

	/**
	 * Results for each category or tag that has cards
	 *
	 * A card counts in the category it is in, not in the ones above. Mastery
	 * is the share of started cards that are mastered, because no learner is
	 * expected to study a whole category.
	 *
	 * @since 1.0.0
	 *
	 * @param array $args {
	 *     Optional.
	 *
	 *     @type string $taxonomy  category (default) or tag.
	 *     @type int    $author_id Only this author's cards. Default 0 (any).
	 *     @type string $search    Text in the name. Default ''.
	 *     @type string $orderby   One of TERM_SORTS. Default learners.
	 *     @type string $order     asc or desc. Default desc.
	 *     @type int    $page      Page number. Default 1.
	 *     @type int    $per_page  Terms per page, 1 to 100. Default 20.
	 * }
	 * @return array { items: array[], total: int }
	 */
	public static function get_terms( array $args = [] ) {
		global $wpdb;

		$taxonomy = 'tag' === ( $args['taxonomy'] ?? '' ) ? 'tag' : 'category';
		$author   = absint( $args['author_id'] ?? 0 );
		$search   = trim( (string) ( $args['search'] ?? '' ) );
		$like     = '%' . $wpdb->esc_like( $search ) . '%';
		$orderby  = in_array( $args['orderby'] ?? '', self::TERM_SORTS, true ) ? $args['orderby'] : 'learners';
		$order    = 'asc' === ( $args['order'] ?? '' ) ? 'ASC' : 'DESC';
		$per_page = min( 100, max( 1, absint( $args['per_page'] ?? 20 ) ) );
		$page     = max( 1, absint( $args['page'] ?? 1 ) );
		$tables   = [
			PressPrimer_Flashcards_Schema::table( 'terms' ),
			PressPrimer_Flashcards_Schema::table( 'card_terms' ),
			PressPrimer_Flashcards_Schema::table( 'cards' ),
		];
		$filters  = [ $taxonomy, $author, $author, $search, $like ];

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $order is one of two fixed words; the values are in one list.
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.id, t.name, COUNT( DISTINCT c.id ) AS cards, COUNT( DISTINCT p.user_id ) AS learners,
					COALESCE( SUM( p.interval_days >= %d ) / NULLIF( COUNT( p.id ), 0 ), 0 ) AS mastery, COALESCE( SUM( p.lapses ), 0 ) AS forgotten
				FROM %i t INNER JOIN %i ct ON ct.term_id = t.id INNER JOIN %i c ON c.id = ct.card_id LEFT JOIN %i p ON p.card_id = c.id
				WHERE t.taxonomy = %s AND ( 0 = %d OR c.author_id = %d ) AND ( '' = %s OR t.name LIKE %s )
				GROUP BY t.id, t.name ORDER BY %i {$order}, t.id DESC LIMIT %d OFFSET %d",
				array_merge(
					[ PressPrimer_Flashcards_Scheduler::MASTERED_DAYS ],
					$tables,
					[ PressPrimer_Flashcards_Schema::table( 'progress' ) ],
					$filters,
					[ $orderby, $per_page, ( $page - 1 ) * $per_page ]
				)
			),
			ARRAY_A
		);
		$total = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT( DISTINCT t.id ) FROM %i t INNER JOIN %i ct ON ct.term_id = t.id INNER JOIN %i c ON c.id = ct.card_id
				WHERE t.taxonomy = %s AND ( 0 = %d OR c.author_id = %d ) AND ( '' = %s OR t.name LIKE %s )",
				array_merge( $tables, $filters )
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		return [
			'items' => array_map(
				static function ( $row ) {
					$term = PressPrimer_Flashcards_Term::get( (int) $row['id'] );

					return [
						'id'        => (int) $row['id'],
						'name'      => $term ? $term['path'] : $row['name'],
						'cards'     => (int) $row['cards'],
						'learners'  => (int) $row['learners'],
						'mastery'   => self::percent( $row['mastery'], 1 ),
						'forgotten' => (int) $row['forgotten'],
					];
				},
				(array) $rows
			),
			'total' => (int) $total,
		];
	}

	/**
	 * The cards learners forget most
	 *
	 * @since 1.0.0
	 *
	 * @param array $args {
	 *     Optional.
	 *
	 *     @type int $deck_id   Only cards in this deck, and learners who studied it. Default 0 (any).
	 *     @type int $term_id   Only cards with this category or tag. Default 0 (any).
	 *     @type int $author_id Only this author's cards. Default 0 (any).
	 *     @type int $limit     Most cards to return. Default 10.
	 * }
	 * @return array[]
	 */
	public static function get_hard_cards( array $args = [] ) {
		global $wpdb;

		$deck_id   = absint( $args['deck_id'] ?? 0 );
		$term_id   = absint( $args['term_id'] ?? 0 );
		$author_id = absint( $args['author_id'] ?? 0 );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT c.id, c.front, r.learners, r.forgotten FROM (
					SELECT p.card_id, COUNT(*) AS learners, SUM( p.lapses ) AS forgotten FROM %i p INNER JOIN %i a ON a.id = p.card_id
					WHERE p.lapses > 0 AND ( 0 = %d OR a.author_id = %d )
						AND ( 0 = %d OR ( EXISTS ( SELECT 1 FROM %i dc WHERE dc.deck_id = %d AND dc.card_id = p.card_id )
							AND EXISTS ( SELECT 1 FROM %i s WHERE s.deck_id = %d AND s.user_id = p.user_id ) ) )
						AND ( 0 = %d OR EXISTS ( SELECT 1 FROM %i ct WHERE ct.term_id = %d AND ct.card_id = p.card_id ) )
					GROUP BY p.card_id ORDER BY forgotten DESC, p.card_id ASC LIMIT %d
				) r INNER JOIN %i c ON c.id = r.card_id ORDER BY r.forgotten DESC, c.id ASC',
				PressPrimer_Flashcards_Schema::table( 'progress' ),
				PressPrimer_Flashcards_Schema::table( 'cards' ),
				$author_id,
				$author_id,
				$deck_id,
				PressPrimer_Flashcards_Schema::table( 'deck_cards' ),
				$deck_id,
				PressPrimer_Flashcards_Schema::table( 'study_days' ),
				$deck_id,
				$term_id,
				PressPrimer_Flashcards_Schema::table( 'card_terms' ),
				$term_id,
				max( 1, absint( $args['limit'] ?? 10 ) ),
				PressPrimer_Flashcards_Schema::table( 'cards' )
			),
			ARRAY_A
		);

		$decks = PressPrimer_Flashcards_Card::get_decks( array_map( 'intval', array_column( (array) $rows, 'id' ) ) );

		return array_map(
			static function ( $row ) use ( $decks, $author_id ) {
				$titles = [];

				foreach ( $decks[ (int) $row['id'] ] as $deck ) {
					// An author learns nothing about other people's decks.
					if ( ! $author_id || $author_id === $deck['author_id'] ) {
						$titles[] = $deck['title'];
					}
				}

				return [
					'id'        => (int) $row['id'],
					'front'     => PressPrimer_Flashcards_Card::excerpt( $row['front'] ),
					'decks'     => $titles,
					'learners'  => (int) $row['learners'],
					'forgotten' => (int) $row['forgotten'],
				];
			},
			(array) $rows
		);
	}

	/**
	 * A share as a whole percentage
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $part  Part.
	 * @param mixed $whole Whole.
	 * @return int 0 to 100.
	 */
	private static function percent( $part, $whole ) {
		return (float) $whole > 0 ? min( 100, (int) round( 100 * (float) $part / (float) $whole ) ) : 0;
	}
}

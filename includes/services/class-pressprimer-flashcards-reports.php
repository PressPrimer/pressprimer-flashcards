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
 * Study activity by day, and learning results per deck and card, added up
 * across learners. Guests are left out: their progress stays in their
 * browser.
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
	 * Site totals
	 *
	 * @since 1.0.0
	 *
	 * @param int $author_id Only this author's decks; 0 for all.
	 * @return array{decks:int,cards:int,learners:int,mastery:int}
	 */
	public static function get_totals( $author_id = 0 ) {
		global $wpdb;

		$decks = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COALESCE( SUM( status = 'published' ), 0 ) AS decks, COALESCE( SUM( card_count ), 0 ) AS cards
				FROM %i WHERE ( 0 = %d OR author_id = %d )",
				PressPrimer_Flashcards_Schema::table( 'decks' ),
				$author_id,
				$author_id
			),
			ARRAY_A
		);

		$learners = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT( DISTINCT p.user_id ) FROM %i p INNER JOIN %i d ON d.id = p.deck_id
				WHERE ( 0 = %d OR d.author_id = %d )',
				PressPrimer_Flashcards_Schema::table( 'progress' ),
				PressPrimer_Flashcards_Schema::table( 'decks' ),
				$author_id,
				$author_id
			)
		);

		$mastery = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT SUM( r.mastered ) AS mastered, SUM( r.learners * d.card_count ) AS possible FROM (
					SELECT deck_id, COUNT( DISTINCT user_id ) AS learners, SUM( interval_days >= %d ) AS mastered FROM %i GROUP BY deck_id
				) r INNER JOIN %i d ON d.id = r.deck_id WHERE ( 0 = %d OR d.author_id = %d )',
				PressPrimer_Flashcards_Scheduler::MASTERED_DAYS,
				PressPrimer_Flashcards_Schema::table( 'progress' ),
				PressPrimer_Flashcards_Schema::table( 'decks' ),
				$author_id,
				$author_id
			),
			ARRAY_A
		);

		return [
			'decks'    => (int) $decks['decks'],
			'cards'    => (int) $decks['cards'],
			'learners' => (int) $learners,
			'mastery'  => self::percent( $mastery['mastered'], $mastery['possible'] ),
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
				"SELECT d.id, d.title, d.status, d.card_count AS cards, COALESCE( r.learners, 0 ) AS learners,
					COALESCE( r.mastered / NULLIF( r.learners * d.card_count, 0 ), 0 ) AS mastery,
					COALESCE( r.started, 0 ) AS started, COALESCE( r.forgotten, 0 ) AS forgotten
				FROM %i d LEFT JOIN (
					SELECT deck_id, COUNT( DISTINCT user_id ) AS learners, COUNT(*) AS started,
						SUM( interval_days >= %d ) AS mastered, SUM( lapses ) AS forgotten
					FROM %i GROUP BY deck_id
				) r ON r.deck_id = d.id
				WHERE ( 0 = %d OR d.author_id = %d ) AND ( '' = %s OR d.title LIKE %s )
				ORDER BY %i {$order}, d.id DESC LIMIT %d OFFSET %d",
				$decks,
				PressPrimer_Flashcards_Scheduler::MASTERED_DAYS,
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
	 * The cards learners forget most
	 *
	 * @since 1.0.0
	 *
	 * @param array $args {
	 *     Optional.
	 *
	 *     @type int $deck_id   Only this deck. Default 0 (any).
	 *     @type int $author_id Only this author's decks. Default 0 (any).
	 *     @type int $limit     Most cards to return. Default 10.
	 * }
	 * @return array[]
	 */
	public static function get_hard_cards( array $args = [] ) {
		global $wpdb;

		$deck_id   = absint( $args['deck_id'] ?? 0 );
		$author_id = absint( $args['author_id'] ?? 0 );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT c.id, c.front, d.id AS deck_id, d.title AS deck, COUNT(*) AS learners,
					SUM( p.lapses ) AS forgotten, SUM( p.interval_days >= %d ) AS mastered
				FROM %i p INNER JOIN %i c ON c.id = p.card_id INNER JOIN %i d ON d.id = p.deck_id
				WHERE p.lapses > 0 AND ( 0 = %d OR p.deck_id = %d ) AND ( 0 = %d OR d.author_id = %d )
				GROUP BY c.id, c.front, d.id, d.title ORDER BY forgotten DESC, c.id ASC LIMIT %d',
				PressPrimer_Flashcards_Scheduler::MASTERED_DAYS,
				PressPrimer_Flashcards_Schema::table( 'progress' ),
				PressPrimer_Flashcards_Schema::table( 'cards' ),
				PressPrimer_Flashcards_Schema::table( 'decks' ),
				$deck_id,
				$deck_id,
				$author_id,
				$author_id,
				max( 1, absint( $args['limit'] ?? 10 ) )
			),
			ARRAY_A
		);

		return array_map(
			static function ( $row ) {
				$text = trim( html_entity_decode( wp_strip_all_tags( str_replace( [ '<br', '</p>', '</li>' ], [ ' <br', ' </p>', ' </li>' ], $row['front'] ) ), ENT_QUOTES, 'UTF-8' ) );

				return [
					'id'        => (int) $row['id'],
					'front'     => '' === $text ? __( '(image)', 'pressprimer-flashcards' ) : wp_html_excerpt( $text, 140, '…' ),
					'deck_id'   => (int) $row['deck_id'],
					'deck'      => $row['deck'],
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

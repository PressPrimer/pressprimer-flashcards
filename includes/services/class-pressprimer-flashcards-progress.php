<?php
/**
 * Learner progress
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
 * Progress class
 *
 * Saves a logged-in learner's schedule and works out what is due, their
 * streak and how much of a deck they have mastered. "Today" is always the
 * learner's own calendar date.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Progress {

	/**
	 * Today's date for a learner
	 *
	 * @since 1.0.0
	 *
	 * @param string   $timezone  Timezone name sent by the browser. The site's
	 *                            timezone is used when it is not a real one.
	 * @param int|null $timestamp Another moment than now.
	 * @return string Date as Y-m-d.
	 */
	public static function today( $timezone = '', $timestamp = null ) {
		$zone = wp_timezone();

		if ( '' !== $timezone && in_array( $timezone, timezone_identifiers_list( DateTimeZone::ALL_WITH_BC ), true ) ) {
			$zone = new DateTimeZone( $timezone );
		}

		return wp_date( 'Y-m-d', $timestamp, $zone );
	}

	/**
	 * Record a rating
	 *
	 * A card that is not due yet is left alone, so a repeated or late
	 * request cannot push it further out.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id Learner.
	 * @param int    $deck_id Deck being studied.
	 * @param int    $card_id Card id.
	 * @param int    $rating  1 Again, 2 Hard, 3 Good, 4 Easy.
	 * @param string $today   Learner's date as Y-m-d.
	 * @return array|WP_Error The card's saved progress.
	 */
	public static function rate( $user_id, $deck_id, $card_id, $rating, $today ) {
		$current = self::get_for_card( $user_id, $card_id );

		if ( $current && $current['due_on'] > $today ) {
			return $current;
		}

		$state             = PressPrimer_Flashcards_Scheduler::rate( $current ? $current : PressPrimer_Flashcards_Scheduler::initial_state(), $rating );
		$state['mastered'] = $state['interval_days'] >= PressPrimer_Flashcards_Scheduler::MASTERED_DAYS;

		return self::save_answer( $user_id, $deck_id, $card_id, $state, PressPrimer_Flashcards_Scheduler::add_days( $today, $state['interval_days'] ), $today );
	}

	/**
	 * Record whether a learner knew a card, in a deck without ratings
	 *
	 * Every answer counts, however often they go through the deck. A card
	 * counts as mastered while the last answer was right. The schedule is
	 * kept up too, for when the deck changes to spaced practice, but a right
	 * answer only moves a card that is due.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id Learner.
	 * @param int    $deck_id Deck being studied.
	 * @param int    $card_id Card id.
	 * @param bool   $right   Whether they knew it.
	 * @param string $today   Learner's date as Y-m-d.
	 * @return array|WP_Error The card's saved progress.
	 */
	public static function check( $user_id, $deck_id, $card_id, $right, $today ) {
		$current = self::get_for_card( $user_id, $card_id );
		$state   = $current ? $current : PressPrimer_Flashcards_Scheduler::initial_state();
		$due_on  = $current ? $current['due_on'] : $today;

		if ( ! $right ) {
			$misses          = $state['lapses'] + 1;
			$state           = PressPrimer_Flashcards_Scheduler::rate( $state, PressPrimer_Flashcards_Scheduler::AGAIN );
			$state['lapses'] = $misses;
			$due_on          = $today;
		} elseif ( $due_on <= $today ) {
			$state  = PressPrimer_Flashcards_Scheduler::rate( $state, PressPrimer_Flashcards_Scheduler::GOOD );
			$due_on = PressPrimer_Flashcards_Scheduler::add_days( $today, $state['interval_days'] );
		}

		$state['mastered'] = $right;

		return self::save_answer( $user_id, $deck_id, $card_id, $state, $due_on, $today );
	}

	/**
	 * Save an answer and count it
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id Learner.
	 * @param int    $deck_id Deck being studied.
	 * @param int    $card_id Card id.
	 * @param array  $state   Scheduler state, and mastered.
	 * @param string $due_on  Date as Y-m-d.
	 * @param string $today   Learner's date as Y-m-d.
	 * @return array|WP_Error The card's saved progress.
	 */
	private static function save_answer( $user_id, $deck_id, $card_id, array $state, $due_on, $today ) {
		if ( ! self::save( $user_id, $card_id, $state, $due_on, current_time( 'mysql', true ) ) ) {
			return new WP_Error( 'pressprimer_flashcards_not_saved', __( 'Your answer could not be saved.', 'pressprimer-flashcards' ), [ 'status' => 500 ] );
		}

		self::add_study_day( $user_id, $today, $deck_id, 1 );

		return self::get_for_card( $user_id, $card_id );
	}

	/**
	 * Cards of a deck that a learner went through on a day
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id Learner.
	 * @param int    $deck_id Deck id.
	 * @param string $date    Learner's date as Y-m-d.
	 * @return int
	 */
	public static function get_reviewed( $user_id, $deck_id, $date ) {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT cards_reviewed FROM %i WHERE user_id = %d AND studied_on = %s AND deck_id = %d',
				PressPrimer_Flashcards_Schema::table( 'study_days' ),
				$user_id,
				$date,
				$deck_id
			)
		);
	}

	/**
	 * Count cards reviewed on a day
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id Learner.
	 * @param string $date    Learner's date as Y-m-d.
	 * @param int    $deck_id Deck studied.
	 * @param int    $cards   Cards reviewed.
	 */
	public static function add_study_day( $user_id, $date, $deck_id, $cards ) {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i ( user_id, studied_on, deck_id, cards_reviewed ) VALUES ( %d, %s, %d, %d )
				ON DUPLICATE KEY UPDATE cards_reviewed = cards_reviewed + VALUES( cards_reviewed )',
				PressPrimer_Flashcards_Schema::table( 'study_days' ),
				$user_id,
				$date,
				$deck_id,
				$cards
			)
		);
	}

	/**
	 * Add progress saved in a browser to a learner's account
	 *
	 * The browser is not trusted: cards from other decks are ignored and
	 * every number is kept within what the scheduler could have produced.
	 * Where the account already has a card, the later review wins. Each card
	 * counts once, on the day of its last review.
	 *
	 * @since 1.0.0
	 *
	 * @param int     $user_id  Learner.
	 * @param int     $deck_id  Deck id.
	 * @param array[] $items    Progress entries from the browser.
	 * @param string  $timezone Learner's timezone name.
	 */
	public static function import( $user_id, $deck_id, array $items, $timezone = '' ) {
		global $wpdb;

		$today    = self::today( $timezone );
		$days     = [];
		$card_ids = PressPrimer_Flashcards_Card::get_ids( $deck_id );
		$reviewed = array_column(
			(array) $wpdb->get_results(
				$wpdb->prepare(
					'SELECT card_id, reviewed_at FROM %i WHERE user_id = %d',
					PressPrimer_Flashcards_Schema::table( 'progress' ),
					$user_id
				),
				ARRAY_A
			),
			'reviewed_at',
			'card_id'
		);

		foreach ( array_slice( $items, 0, count( $card_ids ) ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$card_id = absint( $item['card_id'] ?? 0 );
			$time    = is_string( $item['reviewed_at'] ?? null ) ? strtotime( $item['reviewed_at'] ) : false;

			if ( ! $time || ! in_array( $card_id, $card_ids, true ) ) {
				continue;
			}

			$reviewed_at = gmdate( 'Y-m-d H:i:s', min( $time, time() ) );

			if ( isset( $reviewed[ $card_id ] ) && $reviewed[ $card_id ] >= $reviewed_at ) {
				continue;
			}

			$interval = min( PressPrimer_Flashcards_Scheduler::MAX_INTERVAL, absint( $item['interval_days'] ?? 0 ) );
			$latest   = PressPrimer_Flashcards_Scheduler::add_days( $today, $interval );
			$due_on   = is_string( $item['due_on'] ?? null ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $item['due_on'] ) && strtotime( $item['due_on'] )
				? gmdate( 'Y-m-d', strtotime( $item['due_on'] . ' UTC' ) )
				: $today;

			$saved = self::save(
				$user_id,
				$card_id,
				[
					'ease'          => min( PressPrimer_Flashcards_Scheduler::MAX_EASE, max( PressPrimer_Flashcards_Scheduler::MIN_EASE, (float) ( $item['ease'] ?? 0 ) ) ),
					'interval_days' => $interval,
					'repetitions'   => min( 1000, absint( $item['repetitions'] ?? 0 ) ),
					'lapses'        => min( 1000, absint( $item['lapses'] ?? 0 ) ),
					'mastered'      => ! empty( $item['mastered'] ),
				],
				min( $due_on, $latest ),
				$reviewed_at
			);

			if ( $saved ) {
				$day          = self::today( $timezone, min( $time, time() ) );
				$days[ $day ] = ( $days[ $day ] ?? 0 ) + 1;
			}
		}

		foreach ( $days as $day => $count ) {
			self::add_study_day( $user_id, $day, $deck_id, $count );
		}
	}

	/**
	 * Write a card's progress
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id     Learner.
	 * @param int    $card_id     Card id.
	 * @param array  $state       Scheduler state, and mastered.
	 * @param string $due_on      Date as Y-m-d.
	 * @param string $reviewed_at UTC datetime.
	 * @return bool Whether it was saved.
	 */
	private static function save( $user_id, $card_id, array $state, $due_on, $reviewed_at ) {
		global $wpdb;

		return false !== $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i ( user_id, card_id, ease, interval_days, repetitions, lapses, mastered, due_on, reviewed_at )
				VALUES ( %d, %d, %f, %d, %d, %d, %d, %s, %s )
				ON DUPLICATE KEY UPDATE ease = VALUES( ease ), interval_days = VALUES( interval_days ), repetitions = VALUES( repetitions ),
				lapses = VALUES( lapses ), mastered = VALUES( mastered ), due_on = VALUES( due_on ), reviewed_at = VALUES( reviewed_at )',
				PressPrimer_Flashcards_Schema::table( 'progress' ),
				$user_id,
				$card_id,
				$state['ease'],
				$state['interval_days'],
				$state['repetitions'],
				$state['lapses'],
				$state['mastered'] ? 1 : 0,
				$due_on,
				$reviewed_at
			)
		);
	}

	/**
	 * Get a learner's progress on one card
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id Learner.
	 * @param int $card_id Card id.
	 * @return array|null
	 */
	public static function get_for_card( $user_id, $card_id ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT card_id, ease, interval_days, repetitions, lapses, mastered, due_on FROM %i WHERE user_id = %d AND card_id = %d',
				PressPrimer_Flashcards_Schema::table( 'progress' ),
				$user_id,
				$card_id
			),
			ARRAY_A
		);

		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * Get a learner's progress on every card in a deck that they have rated
	 *
	 * Also in another deck: a card has one schedule.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id Learner.
	 * @param int $deck_id Deck id.
	 * @return array[]
	 */
	public static function get_for_deck( $user_id, $deck_id ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT p.card_id, p.ease, p.interval_days, p.repetitions, p.lapses, p.mastered, p.due_on
				FROM %i dc INNER JOIN %i p ON p.card_id = dc.card_id AND p.user_id = %d WHERE dc.deck_id = %d',
				PressPrimer_Flashcards_Schema::table( 'deck_cards' ),
				PressPrimer_Flashcards_Schema::table( 'progress' ),
				$user_id,
				$deck_id
			),
			ARRAY_A
		);

		return array_map( [ __CLASS__, 'hydrate' ], (array) $rows );
	}

	/**
	 * Counts for every deck the learner has studied
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id Learner.
	 * @param string $today   Learner's date as Y-m-d.
	 * @return array<int,array> Deck id => { seen, due, mastered }.
	 */
	public static function get_deck_counts( $user_id, $today ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT s.deck_id, COUNT( p.id ) AS seen, SUM( p.due_on <= %s ) AS due, SUM( p.mastered ) AS mastered
				FROM ( SELECT DISTINCT deck_id FROM %i WHERE user_id = %d ) s
				INNER JOIN %i dc ON dc.deck_id = s.deck_id LEFT JOIN %i p ON p.card_id = dc.card_id AND p.user_id = %d
				GROUP BY s.deck_id',
				$today,
				PressPrimer_Flashcards_Schema::table( 'study_days' ),
				$user_id,
				PressPrimer_Flashcards_Schema::table( 'deck_cards' ),
				PressPrimer_Flashcards_Schema::table( 'progress' ),
				$user_id
			),
			ARRAY_A
		);

		$counts = [];

		foreach ( (array) $rows as $row ) {
			$counts[ (int) $row['deck_id'] ] = [
				'seen'     => (int) $row['seen'],
				'due'      => (int) $row['due'],
				'mastered' => (int) $row['mastered'],
			];
		}

		return $counts;
	}

	/**
	 * Days in a row the learner has studied
	 *
	 * A streak stays alive until a whole day is missed, so it still counts
	 * before today's session.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id Learner.
	 * @param string $today   Learner's date as Y-m-d.
	 * @return int
	 */
	public static function get_streak( $user_id, $today ) {
		global $wpdb;

		$days = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT DISTINCT studied_on FROM %i WHERE user_id = %d AND studied_on <= %s ORDER BY studied_on DESC',
				PressPrimer_Flashcards_Schema::table( 'study_days' ),
				$user_id,
				$today
			)
		);

		if ( ! $days ) {
			return 0;
		}

		$expected = $days[0] === $today ? $today : PressPrimer_Flashcards_Scheduler::add_days( $today, -1 );
		$streak   = 0;

		foreach ( $days as $day ) {
			if ( $day !== $expected ) {
				break;
			}

			++$streak;
			$expected = PressPrimer_Flashcards_Scheduler::add_days( $expected, -1 );
		}

		return $streak;
	}

	/**
	 * Delete everything saved about a learner's studying
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id Learner.
	 * @return int Rows deleted.
	 */
	public static function delete_for_user( $user_id ) {
		global $wpdb;

		return (int) $wpdb->delete( PressPrimer_Flashcards_Schema::table( 'progress' ), [ 'user_id' => $user_id ] )
			+ (int) $wpdb->delete( PressPrimer_Flashcards_Schema::table( 'study_days' ), [ 'user_id' => $user_id ] );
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
		foreach ( [ 'card_id', 'interval_days', 'repetitions', 'lapses' ] as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}

		$row['ease']     = (float) $row['ease'];
		$row['mastered'] = (bool) $row['mastered'];

		return $row;
	}
}

<?php
/**
 * Spaced practice scheduler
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
 * Scheduler class
 *
 * SM-2, adapted for four learner ratings. The first two successful reviews
 * use fixed steps and later ones multiply the interval, with Hard and Easy
 * set apart so each button leads to a different wait.
 *
 * src/shared/scheduler.js is the same algorithm for guests. Both run
 * against tests/fixtures/scheduler.json; change them together.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Scheduler {

	const AGAIN = 1;
	const HARD  = 2;
	const GOOD  = 3;
	const EASY  = 4;

	const DEFAULT_EASE  = 2.5;
	const MIN_EASE      = 1.3;
	const MAX_EASE      = 3.5;
	const MAX_INTERVAL  = 365;
	const MASTERED_DAYS = 21;

	/**
	 * State of a card that has never been rated
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public static function initial_state() {
		return [
			'ease'          => self::DEFAULT_EASE,
			'interval_days' => 0,
			'repetitions'   => 0,
			'lapses'        => 0,
		];
	}

	/**
	 * Apply a rating
	 *
	 * An interval of 0 means the card comes back in the same session.
	 *
	 * @since 1.0.0
	 *
	 * @param array $state  Current state (see initial_state()).
	 * @param int   $rating 1 Again, 2 Hard, 3 Good, 4 Easy.
	 * @return array New state.
	 */
	public static function rate( array $state, $rating ) {
		$ease_change = [
			self::AGAIN => -0.32,
			self::HARD  => -0.14,
			self::GOOD  => 0,
			self::EASY  => 0.1,
		];

		$ease = (float) $state['ease'] + $ease_change[ $rating ];
		$ease = floor( $ease * 100 + 0.5 ) / 100;
		$ease = min( self::MAX_EASE, max( self::MIN_EASE, $ease ) );

		if ( self::AGAIN === $rating ) {
			return [
				'ease'          => $ease,
				'interval_days' => 0,
				'repetitions'   => 0,
				'lapses'        => (int) $state['lapses'] + ( $state['repetitions'] > 0 ? 1 : 0 ),
			];
		}

		$last = (int) $state['interval_days'];

		if ( 0 === (int) $state['repetitions'] ) {
			$steps = [ 1, 2, 4 ];
		} elseif ( 1 === (int) $state['repetitions'] ) {
			$steps = [ 3, 6, 8 ];
		} else {
			$steps = [ $last * 1.2, $last * $ease, $last * $ease * 1.3 ];
		}

		// Each button waits at least a day longer than the one before it.
		$hard = max( $last + 1, (int) floor( $steps[0] + 0.5 ) );
		$good = max( $hard + 1, (int) floor( $steps[1] + 0.5 ) );
		$easy = max( $good + 1, (int) floor( $steps[2] + 0.5 ) );

		$intervals = [
			self::HARD => $hard,
			self::GOOD => $good,
			self::EASY => $easy,
		];

		return [
			'ease'          => $ease,
			'interval_days' => min( self::MAX_INTERVAL, $intervals[ $rating ] ),
			'repetitions'   => (int) $state['repetitions'] + 1,
			'lapses'        => (int) $state['lapses'],
		];
	}

	/**
	 * Add days to a calendar date
	 *
	 * @since 1.0.0
	 *
	 * @param string $date Date as Y-m-d.
	 * @param int    $days Days to add.
	 * @return string Date as Y-m-d.
	 */
	public static function add_days( $date, $days ) {
		return gmdate( 'Y-m-d', strtotime( $date . ' 00:00:00 UTC' ) + (int) $days * DAY_IN_SECONDS );
	}
}

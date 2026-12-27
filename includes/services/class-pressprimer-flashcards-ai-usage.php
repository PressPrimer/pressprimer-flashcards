<?php
/**
 * AI limits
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
 * AI usage class
 *
 * Two limits, as in PressPrimer Quiz: requests per hour for the whole site,
 * and an optional number of cards per month for each author. People who
 * manage the settings or everyone's decks have no monthly limit.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_AI_Usage {

	/**
	 * User meta with a month and the cards drafted in it
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const META = 'pressprimer_flashcards_ai_usage';

	/**
	 * Requests per hour for the whole site
	 *
	 * @since 1.0.0
	 * @var int
	 */
	const PER_HOUR = 100;

	/**
	 * Requests this hour
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	public static function get_hour() {
		return (int) get_transient( self::hour_key() );
	}

	/**
	 * Cards a user drafted this month
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User id.
	 * @return int
	 */
	public static function get_month( $user_id ) {
		$record = get_user_meta( $user_id, self::META, true );

		return is_array( $record ) && wp_date( 'Y-m' ) === ( $record['month'] ?? '' ) ? absint( $record['cards'] ?? 0 ) : 0;
	}

	/**
	 * A user's monthly limit and what is left of it
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User id.
	 * @return array|null limit, left and resets_on; null without a limit.
	 */
	public static function get_allowance( $user_id ) {
		if ( ! PressPrimer_Flashcards_Settings::get( 'ai_user_limit_enabled' )
			|| user_can( $user_id, PressPrimer_Flashcards_Capabilities::MANAGE_SETTINGS )
			|| user_can( $user_id, PressPrimer_Flashcards_Capabilities::MANAGE_ALL ) ) {
			return null;
		}

		$limit = PressPrimer_Flashcards_Settings::get( 'ai_user_limit' );
		$next  = new DateTimeImmutable( 'first day of next month midnight', wp_timezone() );

		return [
			'limit'     => $limit,
			'left'      => max( 0, $limit - self::get_month( $user_id ) ),
			'resets_on' => wp_date( get_option( 'date_format' ), $next->getTimestamp() ),
		];
	}

	/**
	 * Count a request and its cards before it is sent
	 *
	 * Counting first means that two open tabs can't both use the last cards.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User id.
	 * @param int $cards   Cards asked for.
	 * @return true|WP_Error
	 */
	public static function reserve( $user_id, $cards ) {
		$allowance = self::get_allowance( $user_id );
		$hour      = self::get_hour();

		if ( $allowance && $cards > $allowance['left'] ) {
			$message = $allowance['left']
				/* translators: 1: number of cards, 2: date */
				? sprintf( _n( 'You can draft %1$d more card this month. Your limit resets on %2$s.', 'You can draft %1$d more cards this month. Your limit resets on %2$s.', $allowance['left'], 'pressprimer-flashcards' ), $allowance['left'], $allowance['resets_on'] )
				/* translators: %s: date */
				: sprintf( __( 'You have used all your AI cards for this month. Your limit resets on %s.', 'pressprimer-flashcards' ), $allowance['resets_on'] );

			return new WP_Error( 'pressprimer_flashcards_ai_limit', $message, [ 'status' => 429 ] );
		}

		if ( $hour >= self::PER_HOUR ) {
			return new WP_Error( 'pressprimer_flashcards_ai_limit', __( 'This site has reached its AI limit for this hour. Try again later.', 'pressprimer-flashcards' ), [ 'status' => 429 ] );
		}

		// Kept longer than the hour it counts.
		set_transient( self::hour_key(), $hour + 1, 2 * HOUR_IN_SECONDS );
		self::add( $user_id, $cards );

		return true;
	}

	/**
	 * Give back cards that were counted but not written
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User id.
	 * @param int $cards   Cards.
	 */
	public static function give_back( $user_id, $cards ) {
		self::add( $user_id, -$cards );
	}

	/**
	 * Everyone who drafted cards this month, most first
	 *
	 * @since 1.0.0
	 *
	 * @return array[] Rows of id, name and cards.
	 */
	public static function get_report() {
		$users = get_users(
			[
				'meta_key' => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only authors who used AI have it.
				'fields'   => [ 'ID', 'display_name' ],
			]
		);
		$rows  = [];

		foreach ( $users as $user ) {
			$cards = self::get_month( $user->ID );

			if ( $cards ) {
				$rows[] = [
					'id'    => (int) $user->ID,
					'name'  => $user->display_name,
					'cards' => $cards,
				];
			}
		}

		usort(
			$rows,
			static function ( $a, $b ) {
				return $b['cards'] <=> $a['cards'];
			}
		);

		return $rows;
	}

	/**
	 * Change a user's count for this month
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User id.
	 * @param int $cards   Cards to add; negative to take away.
	 */
	private static function add( $user_id, $cards ) {
		// A long request in between may have left an old value in memory.
		wp_cache_delete( $user_id, 'user_meta' );
		update_user_meta(
			$user_id,
			self::META,
			[
				'month' => wp_date( 'Y-m' ),
				'cards' => max( 0, self::get_month( $user_id ) + $cards ),
			]
		);
	}

	/**
	 * Name of this hour's counter
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private static function hour_key() {
		return 'pressprimer_flashcards_ai_hour_' . gmdate( 'YmdH' );
	}
}

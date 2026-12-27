<?php
/**
 * Milestone email offer and review request
 *
 * @package PressPrimer_Flashcards
 * @subpackage Admin
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prompts class
 *
 * Works as in PressPrimer Certificate. Once learners have reviewed 100
 * cards, administrators who haven't answered the email offer see it once
 * more. At 1,000 cards, people who manage settings are asked for a review.
 * Only one shows at a time, only on this plugin's own screens, and the
 * review request waits a week after the email offer.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Prompts {

	const MILESTONE_CARDS = 100;
	const REVIEW_CARDS    = 1000;
	const SPACING_DAYS    = 7;
	const SNOOZE_DAYS     = 30;

	/**
	 * Option: when the review request may show again (unix time), or
	 * "answered". It is one answer for the whole site.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const REVIEW_OPTION = 'pressprimer_flashcards_review_request';

	/**
	 * User meta: when the milestone offer was first shown (unix time)
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const META_SEEN = 'pressprimer_flashcards_milestone_seen';

	/**
	 * Transient: cards reviewed on the site
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const COUNT_TRANSIENT = 'pressprimer_flashcards_reviewed_count';

	/**
	 * What to show a user now
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id User.
	 * @param string $screen  Screen: dashboard, decks, editor, cards, card, reports or settings.
	 * @return array{type:string,count:int} Type is milestone, review or empty.
	 */
	public static function get( $user_id, $screen ) {
		$type = self::get_type( $user_id, $screen );

		if ( 'milestone' === $type && ! get_user_meta( $user_id, self::META_SEEN, true ) ) {
			update_user_meta( $user_id, self::META_SEEN, time() );
		}

		return [
			'type'  => $type,
			'count' => 'milestone' === $type ? self::threshold( 'milestone' ) : self::threshold( 'review' ),
		];
	}

	/**
	 * Which prompt is due
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id User.
	 * @param string $screen  Screen.
	 * @return string milestone, review or empty.
	 */
	private static function get_type( $user_id, $screen ) {
		/**
		 * Filters whether the milestone email offer and the review request
		 * may show.
		 *
		 * @since 1.0.0
		 *
		 * @param bool $allowed Default true.
		 */
		$allowed = apply_filters( 'pressprimer_flashcards_show_engagement_prompts', true );

		// Never in the way of the setup tour or of someone writing cards.
		if ( ! $allowed || in_array( $screen, [ 'editor', 'card' ], true ) || 'done' !== PressPrimer_Flashcards_Onboarding::get_step() ) {
			return '';
		}

		$count     = self::get_count();
		$milestone = PressPrimer_Flashcards_Email_Optin::is_eligible( $user_id, 'milestone' ) && $count >= self::threshold( 'milestone' ) && ! self::just_closed_card( $user_id );
		$last      = self::get_last_offer( $user_id );
		$review    = user_can( $user_id, PressPrimer_Flashcards_Capabilities::MANAGE_SETTINGS )
			&& $count >= self::threshold( 'review' )
			&& self::is_review_open()
			&& ( $last ? time() >= $last + self::SPACING_DAYS * DAY_IN_SECONDS : ! $milestone );

		if ( $review ) {
			return 'review';
		}

		// The dashboard may already show the same form.
		if ( $milestone && ! ( 'dashboard' === $screen && PressPrimer_Flashcards_Email_Optin::is_eligible( $user_id, 'dashboard-card' ) ) ) {
			return 'milestone';
		}

		return '';
	}

	/**
	 * Record the answer to the review request
	 *
	 * @since 1.0.0
	 *
	 * @param string $answer "later" asks again in 30 days; anything else is final.
	 */
	public static function answer_review( $answer ) {
		update_option( self::REVIEW_OPTION, 'later' === $answer ? time() + self::SNOOZE_DAYS * DAY_IN_SECONDS : 'answered', false );
	}

	/**
	 * Whether the review request is still unanswered and not put off
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	private static function is_review_open() {
		$state = get_option( self::REVIEW_OPTION, 0 );

		return 'answered' !== $state && time() >= (int) $state;
	}

	/**
	 * Cards learners have reviewed on this site
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	private static function get_count() {
		global $wpdb;

		$count = get_transient( self::COUNT_TRANSIENT );

		if ( false === $count ) {
			$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM( cards_reviewed ) FROM %i', PressPrimer_Flashcards_Schema::table( 'study_days' ) ) );
			set_transient( self::COUNT_TRANSIENT, $count, 12 * HOUR_IN_SECONDS );
		}

		return (int) $count;
	}

	/**
	 * Cards reviewed before a prompt shows
	 *
	 * @since 1.0.0
	 *
	 * @param string $type milestone or review.
	 * @return int
	 */
	private static function threshold( $type ) {
		/**
		 * Filters how many cards learners review before a prompt shows.
		 *
		 * @since 1.0.0
		 *
		 * @param int    $cards Default 100 for milestone and 1000 for review.
		 * @param string $type  milestone or review.
		 */
		return max( 1, absint( apply_filters( 'pressprimer_flashcards_prompt_threshold', 'milestone' === $type ? self::MILESTONE_CARDS : self::REVIEW_CARDS, $type ) ) );
	}

	/**
	 * Whether a user closed the same offer on the dashboard this week
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User.
	 * @return bool
	 */
	private static function just_closed_card( $user_id ) {
		$dismissals = (array) get_user_meta( $user_id, PressPrimer_Flashcards_Email_Optin::META_DISMISSALS, true );

		return time() < absint( $dismissals['dashboard-card'] ?? 0 ) + self::SPACING_DAYS * DAY_IN_SECONDS;
	}

	/**
	 * When a user last saw, closed or answered the email offer
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User.
	 * @return int Unix time; 0 for never.
	 */
	private static function get_last_offer( $user_id ) {
		$consent    = (array) get_user_meta( $user_id, PressPrimer_Flashcards_Email_Optin::META_CONSENT, true );
		$dismissals = (array) get_user_meta( $user_id, PressPrimer_Flashcards_Email_Optin::META_DISMISSALS, true );

		return max(
			absint( get_user_meta( $user_id, self::META_SEEN, true ) ),
			absint( $consent['timestamp'] ?? 0 ),
			absint( $dismissals['milestone'] ?? 0 )
		);
	}
}

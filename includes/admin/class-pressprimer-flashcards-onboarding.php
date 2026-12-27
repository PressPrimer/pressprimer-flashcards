<?php
/**
 * Setup tour state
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
 * Onboarding class
 *
 * Remembers how far each user is in the setup tour, which runs across
 * several screens. React draws it.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Onboarding {

	/**
	 * User meta: the step the user is on, or "done"
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const META_STEP = 'pressprimer_flashcards_onboarding';

	/**
	 * Steps in order
	 *
	 * @since 1.0.0
	 * @var string[]
	 */
	const STEPS = [ 'welcome', 'create', 'cards', 'theme', 'publish', 'page', 'complete', 'done' ];

	/**
	 * The current user's step
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function get_step() {
		$step = get_user_meta( get_current_user_id(), self::META_STEP, true );

		return in_array( $step, self::STEPS, true ) ? $step : 'welcome';
	}

	/**
	 * Save the current user's step
	 *
	 * @since 1.0.0
	 *
	 * @param string $step One of STEPS.
	 */
	public static function set_step( $step ) {
		if ( ! in_array( $step, self::STEPS, true ) ) {
			return;
		}

		update_user_meta( get_current_user_id(), self::META_STEP, $step );

		if ( 'done' === $step ) {
			/**
			 * Fires when a user finishes or skips the setup tour.
			 *
			 * @since 1.0.0
			 *
			 * @param int $user_id User.
			 */
			do_action( 'pressprimer_flashcards_onboarding_completed', get_current_user_id() );
		}
	}
}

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
	 * Transient with the user to send to the tour, just after activation
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const REDIRECT = 'pressprimer_flashcards_setup_redirect';

	/**
	 * Send the user who just installed the plugin to the tour
	 *
	 * Only for the first activation from the Plugins screen. The next admin
	 * page they open does it.
	 *
	 * @since 1.0.0
	 */
	public static function plan_redirect() {
		if ( wp_doing_ajax() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || ! get_current_user_id() ) {
			return;
		}

		set_transient( self::REDIRECT, get_current_user_id(), 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * Go to the dashboard once after the first activation
	 *
	 * @since 1.0.0
	 */
	public static function maybe_redirect() {
		$url = self::take_redirect();

		if ( $url ) {
			wp_safe_redirect( $url );
			exit;
		}
	}

	/**
	 * Where to send the current user after the first activation
	 *
	 * Asking uses it up, so it can never happen twice.
	 *
	 * @since 1.0.0
	 *
	 * @return string Address of the dashboard, where the tour opens, or empty.
	 */
	public static function take_redirect() {
		if ( wp_doing_ajax() || wp_doing_cron() || is_network_admin() ) {
			return '';
		}

		$user_id = (int) get_transient( self::REDIRECT );

		if ( ! $user_id || get_current_user_id() !== $user_id ) {
			return '';
		}

		delete_transient( self::REDIRECT );

		// Several plugins at once: leave the user on the Plugins screen.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which screen this is.
		if ( isset( $_GET['activate-multi'] ) || ! PressPrimer_Flashcards_Capabilities::can_author() ) {
			return '';
		}

		return admin_url( 'admin.php?page=' . PressPrimer_Flashcards_Admin::MAIN_PAGE );
	}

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

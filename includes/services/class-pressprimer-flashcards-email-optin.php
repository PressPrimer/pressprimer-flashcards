<?php
/**
 * Email signup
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
 * Email signup class
 *
 * One optional offer: a short email course, then tips and product news.
 * Nothing leaves the site until an administrator types an address and
 * submits it, and then only that address and the name of the form are
 * sent. An answer is remembered for good, and so is closing a form.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Email_Optin {

	/**
	 * User meta: the answer, [ status, source, timestamp ]
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const META_CONSENT = 'pressprimer_flashcards_email_optin';

	/**
	 * User meta: when each form was closed, by form
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const META_DISMISSALS = 'pressprimer_flashcards_email_optin_dismissals';

	/**
	 * The forms
	 *
	 * @since 1.0.0
	 * @var string[]
	 */
	const SOURCES = [ 'wizard', 'dashboard-card', 'milestone' ];

	/**
	 * Signup address on pressprimer.com
	 *
	 * A FluentCRM webhook; the list and tag are set there, not here.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const DEFAULT_INTAKE_URL = 'https://pressprimer.com/?fluentcrm=1&route=contact&hash=21d3590e-51c5-4da0-b628-3c31571e3ddf';

	/**
	 * The signup address
	 *
	 * @since 1.0.0
	 *
	 * @return string Empty when signup is off.
	 */
	public static function get_intake_url() {
		$url = defined( 'PRESSPRIMER_FLASHCARDS_EMAIL_INTAKE_URL' ) ? PRESSPRIMER_FLASHCARDS_EMAIL_INTAKE_URL : self::DEFAULT_INTAKE_URL;

		/**
		 * Filters the email signup address. An empty value turns signup off.
		 *
		 * @since 1.0.0
		 *
		 * @param string $url Signup address.
		 */
		$url = apply_filters( 'pressprimer_flashcards_email_intake_url', $url );

		return is_string( $url ) ? esc_url_raw( $url ) : '';
	}

	/**
	 * Whether to show a form to a user
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id User.
	 * @param string $source  Form.
	 * @return bool
	 */
	public static function is_eligible( $user_id, $source ) {
		$dismissals = (array) get_user_meta( $user_id, self::META_DISMISSALS, true );

		return in_array( $source, self::SOURCES, true )
			&& user_can( $user_id, 'manage_options' )
			&& '' !== self::get_intake_url()
			&& ! get_user_meta( $user_id, self::META_CONSENT, true )
			&& ! isset( $dismissals[ $source ] );
	}

	/**
	 * Remember that a user closed a form
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id User.
	 * @param string $source  Form.
	 */
	public static function dismiss( $user_id, $source ) {
		$dismissals            = array_filter( (array) get_user_meta( $user_id, self::META_DISMISSALS, true ) );
		$dismissals[ $source ] = time();

		update_user_meta( $user_id, self::META_DISMISSALS, $dismissals );
	}

	/**
	 * Record a signup and send it
	 *
	 * The answer is saved first. If pressprimer.com can't be reached, the
	 * person's screen behaves the same.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id User.
	 * @param string $email   Address the user typed, already checked.
	 * @param string $source  Form.
	 */
	public static function sign_up( $user_id, $email, $source ) {
		if ( get_user_meta( $user_id, self::META_CONSENT, true ) ) {
			return;
		}

		update_user_meta(
			$user_id,
			self::META_CONSENT,
			[
				'status'    => 'opted_in',
				'source'    => $source,
				'timestamp' => time(),
			]
		);

		wp_remote_post(
			self::get_intake_url(),
			[
				'timeout'  => 2,
				'blocking' => false,
				'body'     => [
					'email'  => $email,
					'source' => $source,
				],
			]
		);

		/**
		 * Fires after an email signup.
		 *
		 * @since 1.0.0
		 *
		 * @param int    $user_id User.
		 * @param string $source  Form: wizard, dashboard-card or milestone.
		 */
		do_action( 'pressprimer_flashcards_email_optin_submitted', $user_id, $source );
	}
}

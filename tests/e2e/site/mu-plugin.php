<?php
/**
 * Keeps test sites from sending anything, and records what they tried
 *
 * @package PressPrimer_Flashcards
 * @subpackage Tests
 * @since 1.0.0
 */

add_filter( 'pre_wp_mail', '__return_false' );
add_filter(
	'pre_http_request',
	static function ( $response, $args, $url ) {
		if ( false !== strpos( $url, 'signup.invalid' ) ) {
			$sent   = get_option( 'tests_signups', [] );
			$sent[] = [ $url, $args['body'], $args['blocking'] ];
			update_option( 'tests_signups', $sent );
		}

		return new WP_Error( 'blocked', 'Tests send nothing.' );
	},
	10,
	3
);

// The milestone offer and review request would show up all over the browser
// tests, so only one user gets them, both at 100 cards.
add_filter(
	'pressprimer_flashcards_show_engagement_prompts',
	static function () {
		return 'veteran' === wp_get_current_user()->user_login;
	}
);
add_filter(
	'pressprimer_flashcards_prompt_threshold',
	static function () {
		return 100;
	}
);

// ?tests_reset=welcome or done: forget what the user did, so a test can be
// tried again. Users who are not administrators lose their decks too.
add_action(
	'admin_init',
	static function () {
		$step = isset( $_GET['tests_reset'] ) ? sanitize_key( wp_unslash( $_GET['tests_reset'] ) ) : '';
		$user = get_current_user_id();

		if ( ! $step ) {
			return;
		}

		update_user_meta( $user, PressPrimer_Flashcards_Onboarding::META_STEP, $step );
		delete_user_meta( $user, PressPrimer_Flashcards_Email_Optin::META_CONSENT );
		delete_user_meta( $user, PressPrimer_Flashcards_Email_Optin::META_DISMISSALS );
		delete_user_meta( $user, PressPrimer_Flashcards_Prompts::META_SEEN );

		// One answer for the whole site, so other tests must leave it alone.
		if ( 'veteran' === wp_get_current_user()->user_login ) {
			delete_option( PressPrimer_Flashcards_Prompts::REVIEW_OPTION );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			foreach ( PressPrimer_Flashcards_Deck::query( [ 'author_id' => $user ] )['items'] as $deck ) {
				PressPrimer_Flashcards_Deck::delete( $deck['id'] );
			}
			foreach ( PressPrimer_Flashcards_Card::query( [ 'author_id' => $user, 'per_page' => 100 ] )['items'] as $card ) {
				PressPrimer_Flashcards_Card::delete( $card );
			}
		}
	}
);

// ?tests_later=1: the user closed the email offer eight days ago.
add_action(
	'admin_init',
	static function () {
		if ( isset( $_GET['tests_later'] ) ) {
			$then = time() - 8 * DAY_IN_SECONDS;
			update_user_meta( get_current_user_id(), PressPrimer_Flashcards_Prompts::META_SEEN, $then );
			update_user_meta( get_current_user_id(), PressPrimer_Flashcards_Email_Optin::META_DISMISSALS, [ 'milestone' => $then ] );
		}
	}
);

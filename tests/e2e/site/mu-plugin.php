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

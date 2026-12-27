<?php
/**
 * REST cache guard
 *
 * @package PressPrimer_Flashcards
 * @subpackage API
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST cache guard class
 *
 * LiteSpeed can cache REST responses, which would show learners old
 * progress and editors old decks. Ported from PressPrimer Certificate.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_REST_Cache_Guard {

	/**
	 * Register the filter
	 *
	 * @since 1.0.0
	 */
	public static function init() {
		add_filter( 'rest_post_dispatch', [ __CLASS__, 'mark_uncacheable' ], 10, 3 );
	}

	/**
	 * Mark the plugin's responses as not cacheable
	 *
	 * @since 1.0.0
	 *
	 * @param WP_HTTP_Response $response Response.
	 * @param WP_REST_Server   $server   Server.
	 * @param WP_REST_Request  $request  Request.
	 * @return WP_HTTP_Response
	 */
	public static function mark_uncacheable( $response, $server, $request ) {
		if ( $response instanceof WP_HTTP_Response && 0 === strpos( $request->get_route(), '/pressprimer-flashcards/' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own documented action.
			do_action( 'litespeed_control_set_nocache', 'PressPrimer Flashcards REST response' );
			$response->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
			$response->header( 'Cache-Control', 'no-store, private' );
		}

		return $response;
	}
}

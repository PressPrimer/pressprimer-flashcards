<?php
/**
 * Settings REST controller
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
 * REST settings controller class
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_REST_Settings_Controller {

	/**
	 * Initialize the controller
	 *
	 * @since 1.0.0
	 */
	public function init() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Register routes
	 *
	 * @since 1.0.0
	 */
	public function register_routes() {
		register_rest_route(
			PressPrimer_Flashcards_REST_Decks_Controller::NAMESPACE_V1,
			'/settings',
			[
				[
					'methods'             => 'GET',
					'callback'            => [ $this, 'get_settings' ],
					'permission_callback' => [ $this, 'can_manage' ],
				],
				[
					'methods'             => 'POST',
					'callback'            => [ $this, 'update_settings' ],
					'permission_callback' => [ $this, 'can_manage' ],
				],
			]
		);
	}

	/**
	 * Whether the user can manage settings
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( PressPrimer_Flashcards_Capabilities::MANAGE_SETTINGS );
	}

	/**
	 * Get the settings
	 *
	 * @since 1.0.0
	 *
	 * @return WP_REST_Response
	 */
	public function get_settings() {
		return rest_ensure_response( PressPrimer_Flashcards_Settings::all() );
	}

	/**
	 * Save settings
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request with setting keys and values.
	 * @return WP_REST_Response
	 */
	public function update_settings( $request ) {
		// Each value is sanitized by the settings class.
		PressPrimer_Flashcards_Settings::update( $request->get_params() );

		return $this->get_settings();
	}
}

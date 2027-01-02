<?php
/**
 * AI REST controller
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
 * REST AI controller class
 *
 * Authors draft cards; only people who manage settings see or change keys.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_REST_AI_Controller {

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
		$author   = [ 'PressPrimer_Flashcards_Capabilities', 'can_author' ];
		$settings = [ $this, 'can_manage' ];
		$routes   = [
			[ '/ai/draft', 'POST', 'draft', $author ],
			[ '/ai', 'GET', 'get_state', $settings ],
			[ '/ai/models', 'GET', 'get_models', $settings ],
			[ '/ai/key', 'POST', 'save_key', $settings ],
			[ '/ai/key', 'DELETE', 'delete_key', $settings ],
		];

		foreach ( $routes as list( $path, $method, $callback, $permission ) ) {
			register_rest_route(
				PressPrimer_Flashcards_REST_Decks_Controller::NAMESPACE_V1,
				$path,
				[
					'methods'             => $method,
					'callback'            => [ $this, $callback ],
					'permission_callback' => $permission,
				]
			);
		}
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
	 * Draft cards; nothing is saved
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request with source, content, notes, count, explanations and known.
	 * @return WP_REST_Response|WP_Error
	 */
	public function draft( $request ) {
		$source  = 'topic' === $request['source'] ? 'topic' : 'text';
		$content = self::clean_text( $request['content'] );
		$most    = 'topic' === $source ? PressPrimer_Flashcards_AI::MAX_TOPIC : PressPrimer_Flashcards_AI::MAX_TEXT;
		$known   = is_array( $request['known'] ) ? array_slice( $request['known'], 0, PressPrimer_Flashcards_AI::MAX_KNOWN ) : [];
		$user_id = get_current_user_id();

		if ( '' === $content ) {
			return new WP_Error( 'pressprimer_flashcards_ai_empty', __( 'Enter a text or topic first.', 'pressprimer-flashcards' ), [ 'status' => 400 ] );
		}

		if ( mb_strlen( $content ) > $most ) {
			/* translators: %s: number of characters */
			return new WP_Error( 'pressprimer_flashcards_ai_long', sprintf( __( 'Use at most %s characters.', 'pressprimer-flashcards' ), number_format_i18n( $most ) ), [ 'status' => 400 ] );
		}

		$cards = PressPrimer_Flashcards_AI::draft(
			[
				'source'       => $source,
				'content'      => $content,
				'notes'        => mb_substr( self::clean_text( $request['notes'] ), 0, PressPrimer_Flashcards_AI::MAX_TOPIC ),
				'count'        => min( PressPrimer_Flashcards_AI::MAX_CARDS, max( 1, absint( $request['count'] ) ) ),
				'explanations' => rest_sanitize_boolean( $request['explanations'] ),
				'known'        => array_filter(
					array_map(
						static function ( $front ) {
							return mb_substr( self::clean_text( $front ), 0, 200 );
						},
						$known
					)
				),
			],
			$user_id
		);

		if ( is_wp_error( $cards ) ) {
			return $this->hide_setup( $cards );
		}

		return rest_ensure_response(
			[
				'cards'     => $cards,
				'allowance' => PressPrimer_Flashcards_AI_Usage::get_allowance( $user_id ),
			]
		);
	}

	/**
	 * Providers, keys and usage, for the Settings screen
	 *
	 * @since 1.0.0
	 *
	 * @return WP_REST_Response
	 */
	public function get_state() {
		$providers = [];
		$in_use    = PressPrimer_Flashcards_Settings::get( 'ai_provider' );

		foreach ( PressPrimer_Flashcards_AI::get_providers() as $id => $provider ) {
			if ( ! $provider->uses_key() ) {
				// WordPress before 7.0 doesn't have it.
				if ( $provider->is_available() || $id === $in_use ) {
					$providers[] = [
						'id'        => $id,
						'label'     => $provider->get_label(),
						'uses_key'  => false,
						'connected' => $provider->is_connected(),
						// Only administrators can open that screen.
						'url'       => $provider->is_available() && current_user_can( 'manage_options' ) ? admin_url( 'options-connectors.php' ) : '',
					];
				}

				continue;
			}

			$providers[] = [
				'id'       => $id,
				'label'    => $provider->get_label(),
				'uses_key' => true,
				'key'      => PressPrimer_Flashcards_AI::get_masked_key( $id ),
				// There is one, but it can't be read any more.
				'lost'     => '' === PressPrimer_Flashcards_AI::get_key( $id ) && '' !== get_option( PressPrimer_Flashcards_AI::KEY_OPTION . $id, '' ),
				'default'  => $provider->get_default_model(),
			];
		}

		return rest_ensure_response(
			[
				'in_use'    => $in_use,
				'providers' => $providers,
				'hour'      => PressPrimer_Flashcards_AI_Usage::get_hour(),
				'per_hour'  => PressPrimer_Flashcards_AI_Usage::PER_HOUR,
				'users'     => PressPrimer_Flashcards_AI_Usage::get_report(),
			]
		);
	}

	/**
	 * Models the site's account can use
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request with a provider.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_models( $request ) {
		$provider = $this->find_provider( $request );

		if ( is_wp_error( $provider ) ) {
			return $provider;
		}

		$key = PressPrimer_Flashcards_AI::get_key( $request['provider'] );

		return '' === $key
			? new WP_Error( 'pressprimer_flashcards_ai_key', __( 'Add an API key first.', 'pressprimer-flashcards' ), [ 'status' => 400 ] )
			: rest_ensure_response( $provider->get_models( $key ) );
	}

	/**
	 * Check a key with its provider, then save it and use that provider
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request with a provider and key.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_key( $request ) {
		$provider = $this->find_provider( $request );
		$key      = is_string( $request['key'] ) ? trim( $request['key'] ) : '';

		if ( is_wp_error( $provider ) ) {
			return $provider;
		}

		// It is sent as a header, so nothing but visible characters.
		if ( ! preg_match( '/^[\x21-\x7e]{8,500}$/', $key ) ) {
			return new WP_Error( 'pressprimer_flashcards_ai_key', __( 'Enter the whole API key.', 'pressprimer-flashcards' ), [ 'status' => 400 ] );
		}

		$models  = $provider->get_models( $key );
		$problem = is_wp_error( $models ) ? $models->get_error_message() : '';

		if ( is_wp_error( $models ) && 'pressprimer_flashcards_ai_key' === $models->get_error_code() ) {
			return new WP_Error( 'pressprimer_flashcards_ai_key', $problem, [ 'status' => 400 ] );
		}

		if ( ! PressPrimer_Flashcards_AI::set_key( $request['provider'], $key ) ) {
			return new WP_Error( 'pressprimer_flashcards_ai_no_encryption', __( 'The key can’t be stored safely, because PHP’s OpenSSL extension is missing. Ask your host to turn it on.', 'pressprimer-flashcards' ), [ 'status' => 500 ] );
		}

		PressPrimer_Flashcards_Settings::update( [ 'ai_provider' => $request['provider'] ] );

		// The provider may only be busy, so a key it didn't refuse is kept.
		return rest_ensure_response( $this->get_state()->get_data() + [ 'problem' => $problem ] );
	}

	/**
	 * Remove a key
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request with a provider.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_key( $request ) {
		$provider = $this->find_provider( $request );

		if ( is_wp_error( $provider ) ) {
			return $provider;
		}

		PressPrimer_Flashcards_AI::set_key( $request['provider'], '' );

		return $this->get_state();
	}

	/**
	 * The provider whose key a request is about
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return PressPrimer_Flashcards_AI_Provider|WP_Error
	 */
	private function find_provider( $request ) {
		$providers = PressPrimer_Flashcards_AI::get_providers();

		return is_string( $request['provider'] ) && isset( $providers[ $request['provider'] ] ) && $providers[ $request['provider'] ]->uses_key()
			? $providers[ $request['provider'] ]
			: new WP_Error( 'pressprimer_flashcards_ai_provider', __( 'Unknown AI provider.', 'pressprimer-flashcards' ), [ 'status' => 400 ] );
	}

	/**
	 * Keep keys, accounts and models out of messages to other people
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Error $error Error from drafting.
	 * @return WP_Error
	 */
	private function hide_setup( WP_Error $error ) {
		$kind = str_replace( 'pressprimer_flashcards_ai_', '', $error->get_error_code() );

		if ( $this->can_manage() || ! in_array( $kind, PressPrimer_Flashcards_AI::SETUP_KINDS, true ) ) {
			return $error;
		}

		return new WP_Error( 'pressprimer_flashcards_ai_unavailable', __( 'AI isn’t available right now. Ask your site administrator.', 'pressprimer-flashcards' ), [ 'status' => 503 ] );
	}

	/**
	 * Text to send to a provider
	 *
	 * It is never printed or stored, so markup stays: someone may be writing
	 * cards about HTML.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $text Text from the request.
	 * @return string
	 */
	private static function clean_text( $text ) {
		return is_string( $text ) ? trim( (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', wp_check_invalid_utf8( $text ) ) ) : '';
	}
}

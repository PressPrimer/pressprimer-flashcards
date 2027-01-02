<?php
/**
 * WordPress's own AI client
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
 * WordPress provider class, for the AI client in WordPress 7.0 and later
 *
 * The site's owner chooses the company and adds the key under Settings >
 * Connectors, so this class never sees either. Older versions of WordPress
 * don't have the client; there the other providers do the same work.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_AI_WordPress extends PressPrimer_Flashcards_AI_Provider {

	/**
	 * The name to show
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'WordPress Connectors', 'pressprimer-flashcards' );
	}

	/**
	 * WordPress chooses the model
	 *
	 * @since 1.0.0
	 *
	 * @return array{id:string,label:string}
	 */
	public function get_default_model() {
		return [
			'id'    => '',
			'label' => '',
		];
	}

	/**
	 * Whether the plugin keeps a key for it
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function uses_key() {
		return false;
	}

	/**
	 * Whether this site has the client and allows AI
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function is_available() {
		return function_exists( 'wp_ai_client_prompt' ) && function_exists( 'wp_get_connectors' ) && function_exists( 'wp_supports_ai' ) && wp_supports_ai();
	}

	/**
	 * Whether an AI company is connected
	 *
	 * Looks only at what is set up on the site. Asking the client whether it
	 * supports a prompt can send a request, and this runs when the deck
	 * editor opens.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function is_connected() {
		if ( ! $this->is_available() ) {
			return false;
		}

		try {
			$registry = \WordPress\AiClient\AiClient::defaultRegistry();

			foreach ( wp_get_connectors() as $id => $connector ) {
				if ( 'ai_provider' === ( $connector['type'] ?? '' ) && $registry->hasProvider( $id )
					&& ( 'none' === ( $connector['authentication']['method'] ?? '' ) || null !== $registry->getProviderRequestAuthentication( $id ) )
				) {
					return true;
				}
			}
		} catch ( Throwable $problem ) {
			return false;
		}

		return false;
	}

	/**
	 * There is no list to choose from
	 *
	 * @since 1.0.0
	 *
	 * @param string $key Not used.
	 * @return array[]
	 */
	public function get_models( $key ) {
		return [];
	}

	/**
	 * WordPress identifies the site's account itself
	 *
	 * @since 1.0.0
	 *
	 * @param string $key Not used.
	 * @return array<string,string>
	 */
	protected function get_headers( $key ) {
		return [];
	}

	/**
	 * Ask for an answer that follows a JSON schema
	 *
	 * @since 1.0.0
	 *
	 * @param string $key    Not used.
	 * @param string $model  Not used.
	 * @param string $system Instructions.
	 * @param string $prompt What to do.
	 * @param array  $schema JSON schema of the answer.
	 * @return string|WP_Error JSON text.
	 */
	public function ask( $key, $model, $system, $prompt, array $schema ) {
		if ( ! $this->is_available() ) {
			return self::error( 'missing', __( 'WordPress’s AI client isn’t available on this site. Choose another AI provider in Settings, under Integrations.', 'pressprimer-flashcards' ) );
		}

		$result = $this->try_again(
			function () use ( $system, $prompt, $schema ) {
				return $this->generate( $system, $prompt, $schema );
			}
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		try {
			$reason = $result->getCandidates()[0]->getFinishReason()->value;

			if ( 'length' === $reason ) {
				return self::error( 'too_long' );
			}

			return 'content_filter' === $reason ? self::error( 'refused' ) : $result->toText();
		} catch ( Throwable $problem ) {
			return self::error( 'unreadable' );
		}
	}

	/**
	 * Send the prompt once
	 *
	 * @since 1.0.0
	 *
	 * @param string $system Instructions.
	 * @param string $prompt What to do.
	 * @param array  $schema JSON schema of the answer.
	 * @return \WordPress\AiClient\Results\DTO\GenerativeAiResult|WP_Error
	 */
	private function generate( $system, $prompt, array $schema ) {
		$preferred = [];

		// The models we recommend, when the site has one of these companies
		// connected. WordPress picks another suitable one otherwise.
		foreach ( PressPrimer_Flashcards_AI::get_providers() as $id => $provider ) {
			if ( $provider->uses_key() ) {
				$preferred[] = [ $id, $provider->get_default_model()['id'] ];
			}
		}

		$result = wp_ai_client_prompt( $prompt )
			->using_system_instruction( $system )
			->using_model_preference( ...$preferred )
			->using_max_tokens( self::MAX_TOKENS )
			->using_request_options(
				\WordPress\AiClient\Providers\Http\DTO\RequestOptions::fromArray(
					[
						'timeout'      => (float) self::DRAFT_TIMEOUT,
						'maxRedirects' => 0,
					]
				)
			)
			->as_json_response( $schema )
			->generate_text_result();

		return is_wp_error( $result ) ? $this->translate( $result ) : $result;
	}

	/**
	 * Turn the client's error into one of ours
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Error $error Error from the client.
	 * @return WP_Error
	 */
	private function translate( WP_Error $error ) {
		$code    = (string) $error->get_error_code();
		$data    = $error->get_error_data();
		$status  = is_array( $data ) ? (int) ( $data['status'] ?? 0 ) : 0;
		$message = sanitize_text_field( $error->get_error_message() );

		if ( 'prompt_token_limit_reached' === $code || 413 === $status ) {
			return self::error( 'too_long' );
		}

		if ( 'prompt_network_error' === $code ) {
			return $this->is_timeout( $error )
				? self::error( 'timeout' )
				/* translators: %s: technical reason */
				: self::error( 'connection', sprintf( __( 'Your site could not reach the AI service. %s', 'pressprimer-flashcards' ), $message ) );
		}

		if ( 'prompt_client_error' === $code && 429 === $status ) {
			return self::error( 'busy' );
		}

		if ( 'prompt_upstream_server_error' === $code ) {
			return self::error( 504 === $status ? 'timeout' : 'down' );
		}

		/* translators: %s: reason */
		return self::error( 'failed', sprintf( __( 'WordPress could not get an answer from the AI provider: %s Check it under Settings > Connectors.', 'pressprimer-flashcards' ), rtrim( $message, '.' ) . '.' ) );
	}
}

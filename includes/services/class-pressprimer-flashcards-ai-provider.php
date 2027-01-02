<?php
/**
 * AI provider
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
 * AI provider base class
 *
 * A provider knows one company's API: addresses, headers, the shape of a
 * request and what its errors mean. Everything else is in
 * PressPrimer_Flashcards_AI. Requests are only made when someone saves a key,
 * opens the AI settings, or asks for cards; readme.txt describes them under
 * "External Services".
 *
 * @since 1.0.0
 */
abstract class PressPrimer_Flashcards_AI_Provider {

	/**
	 * Seconds to wait for cards, as in PressPrimer Quiz
	 *
	 * @since 1.0.0
	 * @var int
	 */
	const DRAFT_TIMEOUT = 300;

	/**
	 * How often to try again after a short failure, as in PressPrimer Quiz
	 *
	 * @since 1.0.0
	 * @var int
	 */
	const MAX_RETRIES = 2;

	/**
	 * Seconds to wait before trying again
	 *
	 * @since 1.0.0
	 * @var int
	 */
	const RETRY_DELAY = 5;

	/**
	 * Seconds to wait for the list of models
	 *
	 * @since 1.0.0
	 * @var int
	 */
	const LIST_TIMEOUT = 15;

	/**
	 * Most tokens in an answer
	 *
	 * The largest request needs about half of this. Older models refuse more.
	 *
	 * @since 1.0.0
	 * @var int
	 */
	const MAX_TOKENS = 16000;

	/**
	 * The company's name
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	abstract public function get_label();

	/**
	 * The model to use unless the site chose one
	 *
	 * @since 1.0.0
	 *
	 * @return array{id:string,label:string}
	 */
	abstract public function get_default_model();

	/**
	 * Whether the plugin keeps a key for it
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function uses_key() {
		return true;
	}

	/**
	 * Models that can draft cards, newest first
	 *
	 * @since 1.0.0
	 *
	 * @param string $key API key.
	 * @return array[]|WP_Error Rows of id and label.
	 */
	abstract public function get_models( $key );

	/**
	 * Ask for an answer that follows a JSON schema
	 *
	 * @since 1.0.0
	 *
	 * @param string $key    API key.
	 * @param string $model  Model id.
	 * @param string $system Instructions.
	 * @param string $prompt What to do.
	 * @param array  $schema JSON schema of the answer.
	 * @return string|WP_Error JSON text.
	 */
	abstract public function ask( $key, $model, $system, $prompt, array $schema );

	/**
	 * Headers that identify the site's account
	 *
	 * @since 1.0.0
	 *
	 * @param string $key API key.
	 * @return array<string,string>
	 */
	abstract protected function get_headers( $key );

	/**
	 * Send a request, and for drafts try again when the provider fails briefly
	 *
	 * @since 1.0.0
	 *
	 * @param string     $url  Address.
	 * @param string     $key  API key.
	 * @param array|null $body Body to post; null to only read.
	 * @param array      $headers More headers.
	 * @return array|WP_Error Decoded answer.
	 */
	protected function request( $url, $key, $body = null, array $headers = [] ) {
		$send = function () use ( $url, $key, $body, $headers ) {
			return $this->send( $url, $key, $body, $headers );
		};

		return null === $body ? $send() : $this->try_again( $send );
	}

	/**
	 * Do something, and try again when it fails briefly
	 *
	 * A timeout isn't tried again: the author has waited five minutes, and the
	 * provider may bill for the lost answer.
	 *
	 * @since 1.0.0
	 *
	 * @param callable $send What to do; returns a WP_Error when it fails.
	 * @return mixed What it returned last.
	 */
	protected function try_again( callable $send ) {
		$answer = $send();

		for ( $retry = 0; $retry < self::MAX_RETRIES; $retry++ ) {
			if ( ! $this->is_brief( $answer ) ) {
				break;
			}

			/**
			 * Filters the seconds to wait before an AI request is tried again.
			 *
			 * @since 1.0.0
			 *
			 * @param int $seconds Seconds.
			 */
			sleep( absint( apply_filters( 'pressprimer_flashcards_ai_retry_delay', self::RETRY_DELAY ) ) );
			$answer = $send();
		}

		return $answer;
	}

	/**
	 * Whether a failure may be over in a few seconds
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $answer Answer to a request.
	 * @return bool
	 */
	private function is_brief( $answer ) {
		return is_wp_error( $answer ) && in_array( $answer->get_error_code(), [ 'pressprimer_flashcards_ai_down', 'pressprimer_flashcards_ai_connection' ], true );
	}

	/**
	 * Send a request once
	 *
	 * @since 1.0.0
	 *
	 * @param string     $url     Address.
	 * @param string     $key     API key.
	 * @param array|null $body    Body to post; null to only read.
	 * @param array      $headers More headers.
	 * @return array|WP_Error Decoded answer.
	 */
	private function send( $url, $key, $body, array $headers ) {
		$response = wp_remote_request(
			$url,
			[
				'method'      => null === $body ? 'GET' : 'POST',
				'timeout'     => null === $body ? self::LIST_TIMEOUT : self::DRAFT_TIMEOUT,
				// The key must never follow a redirect to another address.
				'redirection' => 0,
				'headers'     => $this->get_headers( $key ) + $headers + [ 'Content-Type' => 'application/json' ],
				'body'        => null === $body ? null : wp_json_encode( $body ),
			]
		);

		if ( is_wp_error( $response ) ) {
			return $this->is_timeout( $response )
				? self::error( 'timeout' )
				/* translators: 1: company name, 2: technical reason */
				: self::error( 'connection', sprintf( __( 'Your site could not reach %1$s. %2$s', 'pressprimer-flashcards' ), $this->get_label(), $response->get_error_message() ) );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$answer = json_decode( wp_remote_retrieve_body( $response ), true );
		$answer = is_array( $answer ) ? $answer : [];

		return 200 === $status ? $answer : $this->explain( $status, isset( $answer['error'] ) && is_array( $answer['error'] ) ? $answer['error'] : [] );
	}

	/**
	 * What a refused request means
	 *
	 * @since 1.0.0
	 *
	 * @param int   $status HTTP status.
	 * @param array $error  The provider's error: type, code and message.
	 * @return WP_Error
	 */
	private function explain( $status, array $error ) {
		$kinds = array_filter( [ $error['type'] ?? '', $error['code'] ?? '' ], 'is_string' );

		if ( 401 === $status ) {
			/* translators: %s: company name */
			return self::error( 'key', sprintf( __( '%s does not accept this API key.', 'pressprimer-flashcards' ), $this->get_label() ) );
		}

		// Checked before the status, because OpenAI sends it as "too many requests".
		if ( 402 === $status || array_intersect( [ 'insufficient_quota', 'billing_error' ], $kinds ) ) {
			/* translators: %s: company name */
			return self::error( 'billing', sprintf( __( 'Your %s account is out of credit or has a billing problem.', 'pressprimer-flashcards' ), $this->get_label() ) );
		}

		if ( 404 === $status || in_array( 'model_not_found', $kinds, true ) ) {
			/* translators: %s: company name */
			return self::error( 'model', sprintf( __( '%s no longer offers the chosen model to your account. Choose another one in Settings.', 'pressprimer-flashcards' ), $this->get_label() ) );
		}

		if ( 413 === $status || in_array( 'context_length_exceeded', $kinds, true ) ) {
			return self::error( 'too_long' );
		}

		if ( 504 === $status ) {
			return self::error( 'timeout' );
		}

		if ( 429 === $status ) {
			return self::error( 'busy' );
		}

		if ( $status >= 500 ) {
			return self::error( 'down' );
		}

		$message = isset( $error['message'] ) && is_string( $error['message'] ) ? sanitize_text_field( $error['message'] ) : '';

		return self::error(
			'failed',
			/* translators: 1: company name, 2: the company's own message or an HTTP status */
			sprintf( __( '%1$s refused the request: %2$s', 'pressprimer-flashcards' ), $this->get_label(), '' === $message ? "HTTP $status" : $message )
		);
	}

	/**
	 * Whether a request took too long
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Error $error Error from the HTTP API.
	 * @return bool
	 */
	protected function is_timeout( WP_Error $error ) {
		return (bool) preg_match( '/cURL error 28|timed? ?out/i', $error->get_error_message() );
	}

	/**
	 * Build an error
	 *
	 * @since 1.0.0
	 *
	 * @param string $kind    Kind, which ends up in the error code.
	 * @param string $message Message, for kinds without one of their own.
	 * @return WP_Error
	 */
	public static function error( $kind, $message = '' ) {
		$messages = [
			'busy'       => __( 'The AI service is busy. Wait a moment and try again.', 'pressprimer-flashcards' ),
			'down'       => __( 'The AI service has a problem right now. Try again in a few minutes.', 'pressprimer-flashcards' ),
			'timeout'    => __( 'The AI took too long to answer. Try fewer cards or a shorter text.', 'pressprimer-flashcards' ),
			'too_long'   => __( 'That is too much for one request. Try fewer cards or a shorter text.', 'pressprimer-flashcards' ),
			'refused'    => __( 'The AI declined to write cards about this. Try other text or another topic.', 'pressprimer-flashcards' ),
			'unreadable' => __( 'The AI’s answer had no usable cards. Try again.', 'pressprimer-flashcards' ),
		];

		return new WP_Error( 'pressprimer_flashcards_ai_' . $kind, $messages[ $kind ] ?? $message, [ 'status' => 502 ] );
	}
}

<?php
/**
 * Anthropic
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
 * Anthropic provider class, for the Messages API
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_AI_Anthropic extends PressPrimer_Flashcards_AI_Provider {

	const API         = 'https://api.anthropic.com/v1/';
	const API_VERSION = '2026-10-21';

	/**
	 * The company's name
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function get_label() {
		return 'Anthropic';
	}

	/**
	 * The model to use unless the site chose one
	 *
	 * @since 1.0.0
	 *
	 * @return array{id:string,label:string}
	 */
	public function get_default_model() {
		return [
			'id'    => 'claude-sonnet-5-6',
			'label' => 'Claude Sonnet 5.6',
		];
	}

	/**
	 * Headers that identify the site's account
	 *
	 * @since 1.0.0
	 *
	 * @param string $key API key.
	 * @return array<string,string>
	 */
	protected function get_headers( $key ) {
		return [
			'x-api-key'         => $key,
			'anthropic-version' => self::API_VERSION,
		];
	}

	/**
	 * Models that can draft cards, newest first
	 *
	 * @since 1.0.0
	 *
	 * @param string $key API key.
	 * @return array[]|WP_Error Rows of id and label.
	 */
	public function get_models( $key ) {
		$answer = $this->request( self::API . 'models?limit=1000', $key );

		if ( is_wp_error( $answer ) ) {
			return $answer;
		}

		$models = [];

		foreach ( (array) ( $answer['data'] ?? [] ) as $model ) {
			// Older models can't promise an answer in the shape we ask for.
			if ( empty( $model['id'] ) || false === ( $model['capabilities']['structured_outputs']['supported'] ?? null ) ) {
				continue;
			}

			$models[] = [
				'id'    => (string) $model['id'],
				'label' => (string) ( $model['display_name'] ?? $model['id'] ),
			];
		}

		return $models;
	}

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
	public function ask( $key, $model, $system, $prompt, array $schema ) {
		$output = [
			'format' => [
				'type'   => 'json_schema',
				'schema' => $schema,
			],
		];

		// Little thinking is enough, and many hosts stop waiting after a
		// minute. Models before Claude 5 don't all know this setting.
		if ( preg_match( '/^claude-[a-z]+-([5-9]|\d{2})(-|$)/', $model ) ) {
			$output['effort'] = 'low';
		}

		$body    = [
			'model'         => $model,
			'max_tokens'    => self::MAX_TOKENS,
			'system'        => $system,
			'messages'      => [
				[
					'role'    => 'user',
					'content' => $prompt,
				],
			],
			'output_config' => $output,
		];
		$headers = [];

		// Safety checks sometimes stop harmless topics, such as in biology.
		// Anthropic then tries another of its models, if it has one for that.
		if ( preg_match( '/^claude-(fable-5|opus-5|sonnet-5-[56])(-|$)/', $model ) ) {
			$body['fallbacks']         = 'default';
			$headers['anthropic-beta'] = 'server-side-fallback-2026-07-01';
		}

		$answer = $this->request( self::API . 'messages', $key, $body, $headers );

		if ( is_wp_error( $answer ) ) {
			return $answer;
		}

		switch ( $answer['stop_reason'] ?? '' ) {
			case 'end_turn':
				break;
			case 'refusal':
				return self::error( 'refused' );
			case 'max_tokens':
			case 'model_context_window_exceeded':
				return self::error( 'too_long' );
			default:
				return self::error( 'unreadable' );
		}

		// Other kinds of blocks, such as thinking, come before the text.
		$text = '';

		foreach ( (array) ( $answer['content'] ?? [] ) as $block ) {
			if ( 'text' === ( $block['type'] ?? '' ) ) {
				$text = (string) ( $block['text'] ?? '' );
			}
		}

		return $text;
	}
}

<?php
/**
 * OpenAI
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
 * OpenAI provider class, for the Responses API
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_AI_OpenAI extends PressPrimer_Flashcards_AI_Provider {

	const API = 'https://api.openai.com/v1/';

	/**
	 * The company's name
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function get_label() {
		return 'OpenAI';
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
			'id'    => 'gpt-6.2-sol',
			'label' => 'GPT-6.2 Sol',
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
		return [ 'Authorization' => 'Bearer ' . $key ];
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
		$answer = $this->request( self::API . 'models', $key );

		if ( is_wp_error( $answer ) ) {
			return $answer;
		}

		$models = [];

		foreach ( (array) ( $answer['data'] ?? [] ) as $model ) {
			$id = (string) ( $model['id'] ?? '' );

			// The list has every kind of model and doesn't say what each is
			// for. Dated copies of a model are left out too.
			if ( preg_match( '/^gpt-(4o|4\.1|[5-9]|\d{2})/', $id ) && ! preg_match( '/audio|realtime|live|image|transcribe|tts|search|codex|chat|instruct|-pro\b|-\d{4}-\d{2}-\d{2}$/', $id ) ) {
				$models[ $id ] = (int) ( $model['created'] ?? 0 );
			}
		}

		arsort( $models );

		return array_map(
			static function ( $id ) {
				return [
					'id'    => $id,
					'label' => $id,
				];
			},
			array_keys( $models )
		);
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
		$body = [
			'model'             => $model,
			'instructions'      => $system,
			'input'             => $prompt,
			'max_output_tokens' => self::MAX_TOKENS,
			// Don't keep the text for later requests.
			'store'             => false,
			'text'              => [
				'format' => [
					'type'   => 'json_schema',
					'name'   => 'flashcards',
					'strict' => true,
					'schema' => $schema,
				],
			],
		];

		// Little thinking is enough, and many hosts stop waiting after a
		// minute. Models before GPT-5 don't know this setting.
		if ( preg_match( '/^gpt-([5-9]|\d{2})/', $model ) ) {
			$body['reasoning'] = [ 'effort' => 'low' ];
		}

		$answer = $this->request( self::API . 'responses', $key, $body );

		if ( is_wp_error( $answer ) ) {
			return $answer;
		}

		if ( 'incomplete' === ( $answer['status'] ?? '' ) ) {
			return self::error( 'content_filter' === ( $answer['incomplete_details']['reason'] ?? '' ) ? 'refused' : 'too_long' );
		}

		$text = '';

		foreach ( (array) ( $answer['output'] ?? [] ) as $item ) {
			// Reasoning comes in items of its own.
			if ( 'message' !== ( $item['type'] ?? '' ) ) {
				continue;
			}

			foreach ( (array) ( $item['content'] ?? [] ) as $part ) {
				if ( 'refusal' === ( $part['type'] ?? '' ) ) {
					return self::error( 'refused' );
				}

				if ( 'output_text' === ( $part['type'] ?? '' ) ) {
					$text .= (string) ( $part['text'] ?? '' );
				}
			}
		}

		return $text;
	}
}

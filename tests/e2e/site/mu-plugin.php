<?php
/**
 * Keeps test sites from sending anything, and records what they tried
 *
 * @package PressPrimer_Flashcards
 * @subpackage Tests
 * @since 1.0.0
 */

add_filter( 'pre_wp_mail', '__return_false' );

// Right to left, for browsers with this cookie.
if ( isset( $_COOKIE['tests_rtl'] ) ) {
	add_action(
		'init',
		static function () {
			$GLOBALS['wp_locale']->text_direction = 'rtl';
			wp_styles()->text_direction           = 'rtl';
		},
		0
	);
}

add_filter( 'pressprimer_flashcards_ai_retry_delay', '__return_zero' );
add_filter(
	'pre_http_request',
	static function ( $response, $args, $url ) {
		if ( false !== strpos( $url, 'signup.invalid' ) ) {
			$sent   = get_option( 'tests_signups', [] );
			$sent[] = [ $url, $args['body'], $args['blocking'] ];
			update_option( 'tests_signups', $sent );
		}

		if ( preg_match( '#^https://(?:api\.(openai|anthropic)\.com|ai\.tests\.invalid)/v1/#', $url, $match ) ) {
			return tests_ai_answer( $match[1] ?? 'connector', $args, $url );
		}

		return new WP_Error( 'blocked', 'Tests send nothing.' );
	},
	10,
	3
);

// An AI provider for WordPress's own client, where it has one. It is only
// connected while the option is set.
add_action(
	'init',
	static function () {
		if ( class_exists( 'WordPress\AiClient\AiClient' ) && get_option( 'tests_connector' ) ) {
			require_once __DIR__ . '/tests/connector.php';
			tests_connect_ai();
		}
	},
	5
);

/**
 * Stands in for OpenAI, Anthropic and the connected provider. $GLOBALS['tests_ai'] can hold a status
 * and body, or a WP_Error, to answer with; tests_ai_sent has what was sent.
 */
function tests_ai_answer( $provider, $args, $url ) {
	$GLOBALS['tests_ai_sent'][] = [ $url, $args ];

	$answer = static function ( $status, $body ) {
		return [
			'headers'  => [],
			'body'     => is_string( $body ) ? $body : wp_json_encode( $body ),
			'response' => [
				'code'    => $status,
				'message' => '',
			],
			'cookies'  => [],
			'filename' => null,
		];
	};

	// Fail this many times first.
	if ( ! empty( $GLOBALS['tests_ai_down'] ) ) {
		--$GLOBALS['tests_ai_down'];
		return $answer( 503, '' );
	}

	if ( isset( $GLOBALS['tests_ai'] ) ) {
		return is_wp_error( $GLOBALS['tests_ai'] ) ? $GLOBALS['tests_ai'] : $answer( ...$GLOBALS['tests_ai'] );
	}

	if ( false !== strpos( wp_json_encode( $args['headers'] ), 'wrong' ) ) {
		return $answer( 401, [ 'error' => [ 'type' => 'authentication_error', 'message' => 'Incorrect API key provided: sk-secret' ] ] );
	}

	if ( 'GET' === $args['method'] ) {
		$models = 'openai' === $provider
			? [ [ 'id' => 'gpt-6-luna', 'created' => 2 ], [ 'id' => 'gpt-6.2-sol', 'created' => 3 ], [ 'id' => 'gpt-6.2-sol-2026-09-01', 'created' => 3 ], [ 'id' => 'gpt-image-3', 'created' => 4 ], [ 'id' => 'text-embedding-3-small', 'created' => 1 ] ]
			: [ [ 'id' => 'claude-sonnet-5-6', 'display_name' => 'Claude Sonnet 5.6', 'capabilities' => [ 'structured_outputs' => [ 'supported' => true ] ] ], [ 'id' => 'claude-old', 'display_name' => 'Old', 'capabilities' => [ 'structured_outputs' => [ 'supported' => false ] ] ] ];

		return $answer( 200, [ 'data' => 'connector' === $provider ? [ [ 'id' => 'tests-model' ] ] : $models ] );
	}

	$body   = json_decode( $args['body'], true );
	$prompt = 'openai' === $provider ? $body['input'] : wp_json_encode( $body['messages'] );
	$some   = [
		[ 'What gas do plants take in for photosynthesis?', 'Carbon dioxide', 'Plants give off oxygen, which is easy to mix up with what they take in.' ],
		[ 'What is the equation for photosynthesis?', '\\(6CO_2 + 6H_2O \\rightarrow C_6H_{12}O_6 + 6O_2\\)', 'The atoms on both sides are the same.' ],
		[ 'Where in a plant cell does photosynthesis happen?', 'In the chloroplasts', 'They hold chlorophyll, the green pigment that absorbs light.' ],
		[ 'Which HTML tag makes text bold & strong?', '<strong>', 'Tags stay readable text.' ],
	];
	$count  = preg_match( '/Write (\d+) flashcards/', $prompt, $match ) ? (int) $match[1] : 0;
	$cards  = [];

	for ( $i = 0; $i < $count; $i++ ) {
		list( $front, $back, $explanation ) = $some[ $i ] ?? [ "Question $i?", "Answer $i", '' ];
		$cards[] = compact( 'front', 'back', 'explanation' );
	}

	$text = wp_json_encode( [ 'cards' => $cards ] );

	if ( 'connector' === $provider ) {
		return $answer( 200, [ 'choices' => [ [ 'finish_reason' => 'stop', 'message' => [ 'role' => 'assistant', 'content' => $text ] ] ] ] );
	}

	return $answer(
		200,
		'openai' === $provider
			? [ 'status' => 'completed', 'output' => [ [ 'type' => 'reasoning', 'summary' => [] ], [ 'type' => 'message', 'content' => [ [ 'type' => 'output_text', 'text' => $text ] ] ] ] ]
			: [ 'stop_reason' => 'end_turn', 'content' => [ [ 'type' => 'thinking', 'thinking' => '' ], [ 'type' => 'text', 'text' => $text ] ] ]
	);
}

// Only the user "drafter" has an API key and a monthly limit, because the
// browser tests share one site.
foreach ( [ 'ai_user_limit_enabled' => 1, 'ai_user_limit' => 12, 'ai_key_openai' => '' ] as $tests_name => $tests_value ) {
	add_filter(
		'pre_option_pressprimer_flashcards_' . $tests_name,
		static function ( $value ) use ( $tests_value ) {
			if ( ! did_action( 'init' ) || 'drafter' !== wp_get_current_user()->user_login ) {
				return $value;
			}

			if ( '' === $tests_value ) {
				get_option( 'pressprimer_flashcards_ai_key_tests' ) || PressPrimer_Flashcards_AI::set_key( 'tests', 'sk-tests-0123456789abcdef' );
				return get_option( 'pressprimer_flashcards_ai_key_tests' );
			}

			return $tests_value;
		}
	);
}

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
		delete_user_meta( $user, PressPrimer_Flashcards_AI_Usage::META );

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

<?php
/**
 * Personal data export and erase
 *
 * @package PressPrimer_Flashcards
 * @subpackage Utilities
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Privacy class
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Privacy {

	/**
	 * Rows per export page
	 *
	 * @since 1.0.0
	 * @var int
	 */
	const BATCH_SIZE = 100;

	/**
	 * Register the handlers
	 *
	 * @since 1.0.0
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', [ __CLASS__, 'register_exporter' ] );
		add_filter( 'wp_privacy_personal_data_erasers', [ __CLASS__, 'register_eraser' ] );
		add_action( 'admin_init', [ __CLASS__, 'register_policy_content' ] );
		add_action( 'deleted_user', [ 'PressPrimer_Flashcards_Progress', 'delete_for_user' ] );
	}

	/**
	 * Register the exporter
	 *
	 * @since 1.0.0
	 *
	 * @param array $exporters Registered exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['pressprimer-flashcards'] = [
			'exporter_friendly_name' => __( 'Flashcard progress', 'pressprimer-flashcards' ),
			'callback'               => [ __CLASS__, 'export' ],
		];

		return $exporters;
	}

	/**
	 * Register the eraser
	 *
	 * @since 1.0.0
	 *
	 * @param array $erasers Registered erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['pressprimer-flashcards'] = [
			'eraser_friendly_name' => __( 'Flashcard progress', 'pressprimer-flashcards' ),
			'callback'             => [ __CLASS__, 'erase' ],
		];

		return $erasers;
	}

	/**
	 * Suggest text for the site's privacy policy
	 *
	 * @since 1.0.0
	 */
	public static function register_policy_content() {
		wp_add_privacy_policy_content(
			'PressPrimer Flashcards',
			wp_kses_post(
				'<p>' . __( 'When you study flashcards while logged in, we save when you last reviewed each card, when it is due again, and the days you studied. We use this to show you the right cards at the right time. If you study without logging in, this information stays in your browser.', 'pressprimer-flashcards' ) . '</p><p>' . __( 'If this site uses AI to draft flashcards, the text an author enters for that is sent to OpenAI or Anthropic. Information about learners is never sent.', 'pressprimer-flashcards' ) . '</p>'
			)
		);
	}

	/**
	 * Export a learner's progress
	 *
	 * @since 1.0.0
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page number.
	 * @return array
	 */
	public static function export( $email, $page = 1 ) {
		global $wpdb;

		$user = get_user_by( 'email', $email );

		if ( ! $user ) {
			return [
				'data' => [],
				'done' => true,
			];
		}

		$data   = [];
		$offset = ( max( 1, absint( $page ) ) - 1 ) * self::BATCH_SIZE;

		$cards = (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT p.id, p.due_on, p.reviewed_at, c.front FROM %i p LEFT JOIN %i c ON c.id = p.card_id
				WHERE p.user_id = %d ORDER BY p.id ASC LIMIT %d OFFSET %d',
				PressPrimer_Flashcards_Schema::table( 'progress' ),
				PressPrimer_Flashcards_Schema::table( 'cards' ),
				$user->ID,
				self::BATCH_SIZE,
				$offset
			)
		);

		foreach ( $cards as $card ) {
			$data[] = self::export_item(
				'pressprimer-flashcards-progress',
				__( 'Flashcard progress', 'pressprimer-flashcards' ),
				'card-' . $card->id,
				[
					__( 'Card', 'pressprimer-flashcards' ) => wp_strip_all_tags( (string) $card->front ),
					__( 'Last reviewed (UTC)', 'pressprimer-flashcards' ) => $card->reviewed_at,
					__( 'Due again', 'pressprimer-flashcards' ) => $card->due_on,
				]
			);
		}

		$days = (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT studied_on, SUM( cards_reviewed ) AS cards_reviewed FROM %i WHERE user_id = %d GROUP BY studied_on ORDER BY studied_on ASC LIMIT %d OFFSET %d',
				PressPrimer_Flashcards_Schema::table( 'study_days' ),
				$user->ID,
				self::BATCH_SIZE,
				$offset
			)
		);

		foreach ( $days as $day ) {
			$data[] = self::export_item(
				'pressprimer-flashcards-days',
				__( 'Flashcard study days', 'pressprimer-flashcards' ),
				'day-' . $day->studied_on,
				[
					__( 'Date', 'pressprimer-flashcards' ) => $day->studied_on,
					__( 'Cards reviewed', 'pressprimer-flashcards' ) => $day->cards_reviewed,
				]
			);
		}

		$signup = 1 === absint( $page ) ? get_user_meta( $user->ID, PressPrimer_Flashcards_Email_Optin::META_CONSENT, true ) : '';

		if ( is_array( $signup ) ) {
			$data[] = self::export_item(
				'pressprimer-flashcards-signup',
				__( 'PressPrimer email signup', 'pressprimer-flashcards' ),
				'signup',
				[ __( 'Signed up (UTC)', 'pressprimer-flashcards' ) => gmdate( 'Y-m-d H:i:s', absint( $signup['timestamp'] ?? 0 ) ) ]
			);
		}

		$drafted = 1 === absint( $page ) ? PressPrimer_Flashcards_AI_Usage::get_month( $user->ID ) : 0;

		if ( $drafted ) {
			$data[] = self::export_item(
				'pressprimer-flashcards-ai',
				__( 'Flashcards drafted with AI', 'pressprimer-flashcards' ),
				'ai',
				[ __( 'Cards this month', 'pressprimer-flashcards' ) => $drafted ]
			);
		}

		foreach ( 1 === absint( $page ) ? PressPrimer_Flashcards_Lessons::get_finished( $user->ID ) : [] as $lesson_id ) {
			$data[] = self::export_item(
				'pressprimer-flashcards-lessons',
				__( 'Lessons with finished flashcards', 'pressprimer-flashcards' ),
				'lesson-' . $lesson_id,
				[ __( 'Lesson', 'pressprimer-flashcards' ) => get_the_title( $lesson_id ) ]
			);
		}

		return [
			'data' => $data,
			'done' => count( $cards ) < self::BATCH_SIZE && count( $days ) < self::BATCH_SIZE,
		];
	}

	/**
	 * Erase a learner's progress
	 *
	 * Decks and cards the person wrote are site content and stay.
	 *
	 * @since 1.0.0
	 *
	 * @param string $email Email address.
	 * @return array
	 */
	public static function erase( $email ) {
		$user    = get_user_by( 'email', $email );
		$removed = false;

		if ( $user ) {
			$removed = PressPrimer_Flashcards_Progress::delete_for_user( $user->ID ) > 0;
			$removed = delete_user_meta( $user->ID, PressPrimer_Flashcards_Email_Optin::META_CONSENT ) || $removed;
			$removed = delete_user_meta( $user->ID, PressPrimer_Flashcards_AI_Usage::META ) || $removed;
			$removed = PressPrimer_Flashcards_Lessons::delete_for_user( $user->ID ) || $removed;
		}

		return [
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => [],
			'done'           => true,
		];
	}

	/**
	 * Build one export item
	 *
	 * @since 1.0.0
	 *
	 * @param string $group  Group id.
	 * @param string $label  Group label.
	 * @param string $id     Item id.
	 * @param array  $values Name => value.
	 * @return array
	 */
	private static function export_item( $group, $label, $id, array $values ) {
		$data = [];

		foreach ( $values as $name => $value ) {
			$data[] = [
				'name'  => $name,
				'value' => $value,
			];
		}

		return [
			'group_id'    => $group,
			'group_label' => $label,
			'item_id'     => $id,
			'data'        => $data,
		];
	}
}

<?php
/**
 * LearnPress integration
 *
 * @package PressPrimer_Flashcards
 * @subpackage Integrations
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * LearnPress class
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_LearnPress extends PressPrimer_Flashcards_LMS {

	const AFTER_LESSON = 'learn-press/after-content-item-summary/lp_lesson';

	/**
	 * Whether LearnPress is running
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function is_active() {
		return defined( 'LEARNPRESS_VERSION' ) && function_exists( 'learn_press_get_user' );
	}

	/**
	 * Post types that can have a deck
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	public function get_post_types() {
		return [ 'lp_lesson' ];
	}

	/**
	 * Add hooks
	 *
	 * @since 1.0.0
	 */
	public function add_hooks() {
		// PressPrimer Quiz and Assignment follow at 9, LearnPress's button at 11.
		add_action( self::AFTER_LESSON, [ $this, 'show_in_lesson' ], 8 );
		add_action( self::AFTER_LESSON, [ $this, 'hide_button' ], 10 );

		// LearnPress has no filter for this. It handles the request at 11.
		add_action( 'init', [ $this, 'refuse_early_completion' ], 10 );
	}

	/**
	 * The lesson being shown
	 *
	 * The global post is the course here.
	 *
	 * @since 1.0.0
	 *
	 * @return int Lesson id, or 0.
	 */
	private static function get_current_lesson() {
		$item = class_exists( 'LP_Global' ) ? LP_Global::course_item() : null;

		return $item instanceof LP_Lesson ? (int) $item->get_id() : 0;
	}

	/**
	 * Show the deck after a lesson's content
	 *
	 * @since 1.0.0
	 */
	public function show_in_lesson() {
		$lesson_id = self::get_current_lesson();
		$course    = learn_press_get_course();
		$course_id = $course ? (int) $course->get_id() : 0;

		if ( ! $lesson_id || ! $course_id ) {
			return;
		}

		$user    = learn_press_get_current_user();
		$may_see = 'yes' === get_post_meta( $lesson_id, '_lp_preview', true )
			|| 'yes' === get_post_meta( $course_id, '_lp_no_required_enroll', true )
			|| current_user_can( 'edit_post', $lesson_id )
			|| ( $user && $user->has_enrolled_or_finished( $course_id ) );

		if ( $may_see ) {
			echo wp_kses( PressPrimer_Flashcards_Lessons::render( $lesson_id, $course_id ), PressPrimer_Flashcards_Frontend::ALLOWED_HTML );
		}
	}

	/**
	 * Hide the Complete button until the deck is done
	 *
	 * @since 1.0.0
	 */
	public function hide_button() {
		$template = LearnPress::instance()->template( 'course' );

		if ( $template && PressPrimer_Flashcards_Lessons::is_blocked( $this, self::get_current_lesson(), get_current_user_id() ) ) {
			remove_action( self::AFTER_LESSON, $template->func( 'item_lesson_complete_button' ), 11 );
		}
	}

	/**
	 * Refuse a request to complete a lesson before the deck is done
	 *
	 * @since 1.0.0
	 */
	public function refuse_early_completion() {
		// The nonce LearnPress sends with the request. Without a valid one
		// LearnPress refuses it, so there is nothing to do here.
		if ( ! isset( $_REQUEST['nonce'] ) || ! is_user_logged_in() || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) ), 'wp_rest' ) ) {
			return;
		}

		$action    = isset( $_REQUEST['lp-load-ajax'] ) ? sanitize_key( wp_unslash( $_REQUEST['lp-load-ajax'] ) ) : '';
		$lesson_id = isset( $_POST['lesson_id'] ) ? absint( wp_unslash( $_POST['lesson_id'] ) ) : 0;

		if ( 'user_complete_lesson' === $action && $lesson_id && PressPrimer_Flashcards_Lessons::is_blocked( $this, $lesson_id, get_current_user_id() ) ) {
			wp_die(
				esc_html__( 'Finish the flashcards to complete this lesson.', 'pressprimer-flashcards' ),
				'',
				[
					'response'  => 403,
					'back_link' => true,
				]
			);
		}
	}

	/**
	 * Courses a lesson is in
	 *
	 * @since 1.0.0
	 *
	 * @param int $lesson_id Lesson id.
	 * @return int[]
	 */
	public function get_course_ids( $lesson_id ) {
		global $wpdb;

		return array_map(
			'intval',
			$wpdb->get_col(
				$wpdb->prepare(
					'SELECT DISTINCT s.section_course_id FROM %i si INNER JOIN %i s ON s.section_id = si.section_id WHERE si.item_id = %d',
					$wpdb->prefix . 'learnpress_section_items',
					$wpdb->prefix . 'learnpress_sections',
					$lesson_id
				)
			)
		);
	}

	/**
	 * Whether the learner is taking a course
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id   Learner.
	 * @param int $course_id Course id.
	 * @return bool
	 */
	public function is_enrolled( $user_id, $course_id ) {
		$user = learn_press_get_user( $user_id );

		return $user && $user->is_course_in_progress( $course_id );
	}

	/**
	 * Whether the learner completed a lesson
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id   Learner.
	 * @param int $lesson_id Lesson id.
	 * @param int $course_id Course id.
	 * @return bool
	 */
	public function is_complete( $user_id, $lesson_id, $course_id ) {
		$user = learn_press_get_user( $user_id );

		return $user && $user->has_completed_item( $lesson_id, $course_id );
	}

	/**
	 * Ask LearnPress to complete a lesson
	 *
	 * The learner finishes the course with LearnPress's own button.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id   Learner.
	 * @param int $lesson_id Lesson id.
	 * @param int $course_id Course id.
	 */
	public function complete( $user_id, $lesson_id, $course_id ) {
		$user = learn_press_get_user( $user_id );

		if ( $user ) {
			$user->complete_lesson( $lesson_id, $course_id );
		}
	}
}

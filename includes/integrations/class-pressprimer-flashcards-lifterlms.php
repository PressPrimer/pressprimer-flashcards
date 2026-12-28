<?php
/**
 * LifterLMS integration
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
 * LifterLMS class
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_LifterLMS extends PressPrimer_Flashcards_LMS {

	/**
	 * Whether LifterLMS is running
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function is_active() {
		return defined( 'LLMS_PLUGIN_FILE' ) && function_exists( 'llms_get_post' );
	}

	/**
	 * Post types that can have a deck
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	public function get_post_types() {
		return [ 'lesson' ];
	}

	/**
	 * Add hooks
	 *
	 * The deck comes before the buttons, which PressPrimer Quiz and Assignment
	 * add theirs to. It is too wide to go in that row itself.
	 *
	 * @since 1.0.0
	 */
	public function add_hooks() {
		add_action( 'lifterlms_single_lesson_after_summary', [ $this, 'show_before_buttons' ], 9 );
		add_filter( 'render_block_llms/lesson-progression', [ $this, 'add_before_block' ] );
		add_filter( 'render_block_llms/lesson-navigation', [ $this, 'add_before_block' ] );
		add_filter( 'the_content', [ $this, 'add_to_content' ], 19 );

		add_filter( 'llms_show_mark_complete_button', [ $this, 'show_button' ], 10, 2 );
		add_filter( 'llms_allow_lesson_completion', [ $this, 'can_complete' ], 10, 4 );
	}

	/**
	 * Show the deck above the Mark Complete button
	 *
	 * @since 1.0.0
	 */
	public function show_before_buttons() {
		if ( ! self::is_not_page_body() ) {
			// Escaped in PressPrimer_Flashcards_Frontend::container().
			echo $this->render( get_the_ID() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Show the deck above LifterLMS's blocks, in lessons that use those
	 *
	 * @since 1.0.0
	 *
	 * @param string $html Block.
	 * @return string
	 */
	public function add_before_block( $html ) {
		return is_singular( 'lesson' ) && ! self::is_not_page_body() ? $this->render( get_the_ID() ) . $html : $html;
	}

	/**
	 * Add the deck to lessons that have neither
	 *
	 * @since 1.0.0
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function add_to_content( $content ) {
		if ( ! is_singular( 'lesson' ) || ! in_the_loop() || ! is_main_query() || self::is_not_page_body() ) {
			return $content;
		}

		return $content . $this->render( get_the_ID() );
	}

	/**
	 * Render a lesson's deck for people who may see the lesson
	 *
	 * @since 1.0.0
	 *
	 * @param int $lesson_id Lesson id.
	 * @return string
	 */
	private function render( $lesson_id ) {
		$lesson = llms_get_post( $lesson_id );

		if ( ! $lesson instanceof LLMS_Lesson ) {
			return '';
		}

		$may_see = $lesson->is_free() || current_user_can( 'edit_post', $lesson_id ) || $this->find_course( get_current_user_id(), $lesson_id );

		return $may_see ? PressPrimer_Flashcards_Lessons::render( $lesson_id ) : '';
	}

	/**
	 * Hide the Mark Complete button until the deck is done
	 *
	 * @since 1.0.0
	 *
	 * @param bool        $show   Whether LifterLMS shows it.
	 * @param LLMS_Lesson $lesson Lesson.
	 * @return bool
	 */
	public function show_button( $show, $lesson ) {
		return $show && ! PressPrimer_Flashcards_Lessons::is_blocked( $this, (int) $lesson->get( 'id' ), get_current_user_id() );
	}

	/**
	 * Refuse to complete a lesson until the deck is done
	 *
	 * @since 1.0.0
	 *
	 * @param bool   $allow     Whether LifterLMS allows it.
	 * @param int    $user_id   Learner.
	 * @param int    $lesson_id Lesson id.
	 * @param string $trigger   What asked for it.
	 * @return bool
	 */
	public function can_complete( $allow, $user_id, $lesson_id, $trigger = '' ) {
		// Staff can complete a lesson for a learner on the reporting screens.
		if ( ! $allow || 0 === strpos( (string) $trigger, 'admin_' ) ) {
			return $allow;
		}

		return ! PressPrimer_Flashcards_Lessons::is_blocked( $this, (int) $lesson_id, (int) $user_id );
	}

	/**
	 * The course a lesson is in
	 *
	 * @since 1.0.0
	 *
	 * @param int $lesson_id Lesson id.
	 * @return int[]
	 */
	public function get_course_ids( $lesson_id ) {
		$lesson = llms_get_post( $lesson_id );

		// Without a section, LifterLMS can't complete the lesson.
		return $lesson instanceof LLMS_Lesson && $lesson->get( 'parent_section' )
			? array_filter( [ (int) $lesson->get( 'parent_course' ) ] )
			: [];
	}

	/**
	 * Whether the learner is enrolled in a course
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id   Learner.
	 * @param int $course_id Course id.
	 * @return bool
	 */
	public function is_enrolled( $user_id, $course_id ) {
		return (bool) llms_is_user_enrolled( $user_id, $course_id );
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
		return (bool) llms_is_complete( $user_id, $lesson_id, 'lesson' );
	}

	/**
	 * Ask LifterLMS to complete a lesson, as its own button does
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id   Learner.
	 * @param int $lesson_id Lesson id.
	 * @param int $course_id Course id.
	 */
	public function complete( $user_id, $lesson_id, $course_id ) {
		// Drip schedules, prerequisites and course dates. Since LifterLMS 10.0.7.
		if ( function_exists( 'llms_can_user_complete_lesson' ) && ! llms_can_user_complete_lesson( $user_id, $lesson_id ) ) {
			return;
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LifterLMS's own action for this.
		do_action( 'llms_trigger_lesson_completion', $user_id, $lesson_id, 'pressprimer_flashcards_' . $lesson_id );
	}
}

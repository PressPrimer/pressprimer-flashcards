<?php
/**
 * Tutor LMS integration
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
 * Tutor LMS class
 *
 * Lessons are written in Tutor's course builder, which has a place for
 * other plugins' fields; src/lesson puts the setting there.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_TutorLMS extends PressPrimer_Flashcards_LMS {

	/**
	 * Whether Tutor LMS is running
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function is_active() {
		return defined( 'TUTOR_VERSION' ) && function_exists( 'tutor_utils' ) && class_exists( '\Tutor\Models\LessonModel' );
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
	 * @since 1.0.0
	 */
	public function add_hooks() {
		add_filter( 'the_content', [ $this, 'add_to_content' ], 19 );
		add_filter( 'tutor_has_lesson_content', [ $this, 'has_content' ], 10, 2 );

		add_filter( 'tutor_lesson/single/complete_form', [ $this, 'hide_button' ] );
		add_filter( 'tutor_learning_area_lesson_mark_as_complete', [ $this, 'hide_button' ] );
		add_filter( 'tutor_validate_lesson_complete', [ $this, 'can_complete' ], 10, 3 );

		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_course_builder' ] );
	}

	/**
	 * Add the deck after a lesson's content
	 *
	 * Tutor loads some lessons outside the main query, so this looks at the
	 * post and not at is_singular().
	 *
	 * @since 1.0.0
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function add_to_content( $content ) {
		$post = get_post();

		if ( ! $post || 'lesson' !== $post->post_type || is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || self::is_not_page_body() ) {
			return $content;
		}

		return $this->may_see( $post->ID ) ? $content . PressPrimer_Flashcards_Lessons::render( $post->ID ) : $content;
	}

	/**
	 * Whether the visitor may see a lesson
	 *
	 * @since 1.0.0
	 *
	 * @param int $lesson_id Lesson id.
	 * @return bool
	 */
	private function may_see( $lesson_id ) {
		$user_id    = get_current_user_id();
		$course_ids = $this->get_course_ids( $lesson_id );

		if ( ! $course_ids ) {
			return false;
		}

		return get_post_meta( $lesson_id, '_is_preview', true )
			|| 'yes' === get_post_meta( $course_ids[0], '_tutor_is_public_course', true )
			|| current_user_can( 'manage_options' )
			|| ( $user_id && tutor_utils()->is_instructor_of_this_course( $user_id, $course_ids[0] ) )
			|| $this->find_course( $user_id, $lesson_id );
	}

	/**
	 * Keep the lesson tab of a lesson that only has a deck
	 *
	 * @since 1.0.0
	 *
	 * @param bool $has_content Whether Tutor found content.
	 * @param int  $lesson_id   Lesson id.
	 * @return bool
	 */
	public function has_content( $has_content, $lesson_id ) {
		return $has_content || PressPrimer_Flashcards_Lessons::get_deck( (int) $lesson_id );
	}

	/**
	 * Hide the complete button until the deck is done
	 *
	 * @since 1.0.0
	 *
	 * @param string $form Button form.
	 * @return string
	 */
	public function hide_button( $form ) {
		return PressPrimer_Flashcards_Lessons::is_blocked( $this, (int) get_the_ID(), get_current_user_id() ) ? '' : $form;
	}

	/**
	 * Refuse to complete a lesson until the deck is done
	 *
	 * @since 1.0.0
	 *
	 * @param bool $valid     Whether Tutor allows it.
	 * @param int  $user_id   Learner.
	 * @param int  $lesson_id Lesson id.
	 * @return bool
	 */
	public function can_complete( $valid, $user_id, $lesson_id ) {
		return $valid && ! PressPrimer_Flashcards_Lessons::is_blocked( $this, (int) $lesson_id, (int) $user_id );
	}

	/**
	 * Load the lesson setting in the course builder
	 *
	 * @since 1.0.0
	 */
	public function enqueue_course_builder() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only which screen this is.
		if ( isset( $_GET['page'] ) && 'create-course' === $_GET['page'] ) {
			PressPrimer_Flashcards_Lessons::enqueue_editor( [ 'builder' => 'tutor' ] );
		}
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
		return array_filter( [ (int) tutor_utils()->get_course_id_by_lesson( $lesson_id ) ] );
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
		return (bool) tutor_utils()->is_enrolled( $course_id, $user_id );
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
		return (bool) tutor_utils()->is_completed_lesson( $lesson_id, $user_id );
	}

	/**
	 * Ask Tutor to complete a lesson, as its own button does
	 *
	 * Without tutor_lesson_completed_after: Tutor answers that with a
	 * redirect to the next lesson.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id   Learner.
	 * @param int $lesson_id Lesson id.
	 * @param int $course_id Course id.
	 */
	public function complete( $user_id, $lesson_id, $course_id ) {
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Tutor's own hooks.
		// PressPrimer Quiz and Assignment also answer this one.
		if ( ! apply_filters( 'tutor_validate_lesson_complete', true, $user_id, $lesson_id ) ) {
			return;
		}

		\Tutor\Models\LessonModel::mark_lesson_complete( $lesson_id, $user_id );
		do_action( 'tutor_lesson_completed_email_after', $lesson_id, $user_id );
		// phpcs:enable

		// Tutor only looks at this when someone opens the course's page.
		if ( class_exists( '\Tutor\Models\CourseModel' ) && \Tutor\Models\CourseModel::can_autocomplete_course( $course_id, $user_id ) ) {
			\Tutor\Models\CourseModel::mark_course_as_completed( $course_id, $user_id );
		}
	}
}

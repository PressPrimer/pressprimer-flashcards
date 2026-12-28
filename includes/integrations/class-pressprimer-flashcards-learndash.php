<?php
/**
 * LearnDash integration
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
 * LearnDash class
 *
 * Decks in lessons and topics.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_LearnDash extends PressPrimer_Flashcards_LMS {

	const POST_TYPES = [ 'sfwd-lessons', 'sfwd-topic' ];

	/**
	 * Whether LearnDash is running
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function is_active() {
		return defined( 'LEARNDASH_VERSION' ) && function_exists( 'learndash_process_mark_complete' );
	}

	/**
	 * Post types that can have a deck
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	public function get_post_types() {
		return self::POST_TYPES;
	}

	/**
	 * Add hooks
	 *
	 * @since 1.0.0
	 */
	public function add_hooks() {
		// Before PressPrimer Quiz and Assignment (20), and before LearnDash puts
		// its own template and access checks around the content (30).
		add_filter( 'the_content', [ $this, 'add_to_content' ], 19 );
		add_filter( 'learndash_template_after_include_html', [ $this, 'add_to_modern_tabs' ], 9, 3 );

		add_filter( 'learndash_mark_complete', [ $this, 'hide_button' ], 10, 2 );
		add_filter( 'learndash-lesson-can-complete', [ $this, 'can_complete' ], 10, 4 );
		add_filter( 'learndash_process_mark_complete', [ $this, 'can_process' ], 10, 3 );
	}

	/**
	 * Add the deck after a lesson's or topic's content
	 *
	 * @since 1.0.0
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function add_to_content( $content ) {
		if ( ! is_singular( self::POST_TYPES ) || self::is_not_page_body() || self::is_modern_view() ) {
			return $content;
		}

		return $content . $this->render( get_the_ID() );
	}

	/**
	 * Add the deck after the content tabs of LearnDash's Modern UI
	 *
	 * That layout throws away what the_content gave it and runs it again, on
	 * a topic's page for the lesson too.
	 *
	 * @since 1.0.0
	 *
	 * @param string $html Markup after the template.
	 * @param array  $args Template arguments.
	 * @param string $name Template name.
	 * @return string
	 */
	public function add_to_modern_tabs( $html, $args, $name ) {
		if ( 'modern/components/tabs' !== $name || ! is_singular( self::POST_TYPES ) || ! self::is_modern_view() ) {
			return $html;
		}

		return $html . $this->render( get_queried_object_id() );
	}

	/**
	 * Render a lesson's deck
	 *
	 * @since 1.0.0
	 *
	 * @param int $lesson_id Lesson or topic id.
	 * @return string
	 */
	private function render( $lesson_id ) {
		return PressPrimer_Flashcards_Lessons::render( $lesson_id, (int) learndash_get_course_id( $lesson_id ) );
	}

	/**
	 * Whether this page uses LearnDash's Modern UI
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	private static function is_modern_view() {
		if ( ! class_exists( '\LearnDash\Core\Themes\LD30\Modern\Features' )
			|| ! class_exists( 'LearnDash_Theme_Register' )
			|| ! class_exists( 'LDLMS_Post_Types' )
			|| 'ld30' !== LearnDash_Theme_Register::get_active_theme_key()
		) {
			return false;
		}

		return \LearnDash\Core\Themes\LD30\Modern\Features::enabled_for_view( is_singular( 'sfwd-topic' ) ? LDLMS_Post_Types::TOPIC : LDLMS_Post_Types::LESSON );
	}

	/**
	 * Hide the Mark Complete button until the deck is done
	 *
	 * @since 1.0.0
	 *
	 * @param string      $button Button form.
	 * @param WP_Post|int $post   Lesson or topic.
	 * @return string
	 */
	public function hide_button( $button, $post ) {
		$post = get_post( $post );

		return $post && PressPrimer_Flashcards_Lessons::is_blocked( $this, $post->ID, get_current_user_id() ) ? '' : $button;
	}

	/**
	 * Tell LearnDash's navigation whether the lesson can be completed
	 *
	 * @since 1.0.0
	 *
	 * @param bool $can       Whether LearnDash allows it.
	 * @param int  $post_id   Lesson or topic id.
	 * @param int  $course_id Course id.
	 * @param int  $user_id   Learner.
	 * @return bool
	 */
	public function can_complete( $can, $post_id, $course_id, $user_id ) {
		return $can && ! PressPrimer_Flashcards_Lessons::is_blocked( $this, (int) $post_id, (int) $user_id );
	}

	/**
	 * Refuse to complete a lesson until the deck is done
	 *
	 * Hiding the button does not stop a request.
	 *
	 * @since 1.0.0
	 *
	 * @param bool    $process Whether LearnDash goes on.
	 * @param WP_Post $post    Lesson, topic or quiz.
	 * @param WP_User $user    Learner.
	 * @return bool
	 */
	public function can_process( $process, $post, $user ) {
		return $process && ! ( $post && $user && PressPrimer_Flashcards_Lessons::is_blocked( $this, $post->ID, $user->ID ) );
	}

	/**
	 * Courses a lesson or topic is in; with shared steps there can be several
	 *
	 * @since 1.0.0
	 *
	 * @param int $lesson_id Lesson or topic id.
	 * @return int[]
	 */
	public function get_course_ids( $lesson_id ) {
		return array_keys( learndash_get_courses_for_step( $lesson_id, true ) );
	}

	/**
	 * Whether the learner has access to a course
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id   Learner.
	 * @param int $course_id Course id.
	 * @return bool
	 */
	public function is_enrolled( $user_id, $course_id ) {
		return (bool) sfwd_lms_has_access( $course_id, $user_id );
	}

	/**
	 * Whether the learner completed a lesson or topic
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id   Learner.
	 * @param int $lesson_id Lesson or topic id.
	 * @param int $course_id Course id.
	 * @return bool
	 */
	public function is_complete( $user_id, $lesson_id, $course_id ) {
		return 'sfwd-topic' === get_post_type( $lesson_id )
			? (bool) learndash_is_topic_complete( $user_id, $lesson_id, $course_id )
			: (bool) learndash_is_lesson_complete( $user_id, $lesson_id, $course_id );
	}

	/**
	 * Ask LearnDash to complete a lesson or topic
	 *
	 * It checks topics, videos, timers and assignments first.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id   Learner.
	 * @param int $lesson_id Lesson or topic id.
	 * @param int $course_id Course id.
	 */
	public function complete( $user_id, $lesson_id, $course_id ) {
		learndash_process_mark_complete( $user_id, $lesson_id, false, $course_id );
	}
}

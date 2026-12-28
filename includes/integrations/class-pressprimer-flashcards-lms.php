<?php
/**
 * Base class for LMS integrations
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
 * LMS class
 *
 * What one LMS plugin needs of its own. Everything they share, such as the
 * lesson setting and what counts as finished, is in
 * PressPrimer_Flashcards_Lessons.
 *
 * @since 1.0.0
 */
abstract class PressPrimer_Flashcards_LMS {

	/**
	 * Whether the LMS plugin is running
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	abstract public function is_active();

	/**
	 * Post types that can have a deck
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	abstract public function get_post_types();

	/**
	 * Show decks in lessons, and hold back the LMS's own way to complete one
	 *
	 * @since 1.0.0
	 */
	abstract public function add_hooks();

	/**
	 * Courses a lesson is in
	 *
	 * @since 1.0.0
	 *
	 * @param int $lesson_id Lesson id.
	 * @return int[]
	 */
	abstract public function get_course_ids( $lesson_id );

	/**
	 * Whether the learner can make progress in a course
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id   Learner.
	 * @param int $course_id Course id.
	 * @return bool
	 */
	abstract public function is_enrolled( $user_id, $course_id );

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
	abstract public function is_complete( $user_id, $lesson_id, $course_id );

	/**
	 * Ask the LMS to complete a lesson
	 *
	 * It can refuse, for example while a quiz in the lesson is not passed.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id   Learner.
	 * @param int $lesson_id Lesson id.
	 * @param int $course_id Course id.
	 */
	abstract public function complete( $user_id, $lesson_id, $course_id );

	/**
	 * The course to use for a learner in a lesson
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id   Learner.
	 * @param int $lesson_id Lesson id.
	 * @param int $wanted    Course the learner came from, when known.
	 * @return int Course id; 0 when the learner is not in any of them.
	 */
	public function find_course( $user_id, $lesson_id, $wanted = 0 ) {
		$course_ids = array_map( 'intval', $this->get_course_ids( $lesson_id ) );

		if ( in_array( $wanted, $course_ids, true ) ) {
			array_unshift( $course_ids, $wanted );
		}

		foreach ( $user_id ? $course_ids : [] as $course_id ) {
			if ( $this->is_enrolled( $user_id, $course_id ) ) {
				return $course_id;
			}
		}

		return 0;
	}

	/**
	 * Whether the_content is running for something other than the page body
	 *
	 * WordPress and SEO plugins also run it to build excerpts and meta
	 * descriptions. A deck is shown once per page, so not there.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	protected static function is_not_page_body() {
		return doing_filter( 'get_the_excerpt' ) || doing_action( 'wp_head' ) || doing_action( 'wp_footer' ) || is_feed();
	}
}

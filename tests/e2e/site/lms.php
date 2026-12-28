<?php
/**
 * Adds a course to a throwaway site that has an LMS plugin
 *
 * @package PressPrimer_Flashcards
 * @subpackage Tests
 * @since 1.0.0
 */

$out  = getenv( 'PRESSPRIMER_FLASHCARDS_SEED' );
$lms  = $args[0] ?? '';
$seed = $out ? json_decode( file_get_contents( $out ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

if ( ! $seed ) {
	exit( "Refusing to run: only tests/bin/site.sh should call this.\n" );
}

wp_set_current_user( 1 );
flush_rewrite_rules();

$learner = get_user_by( 'login', 'learner' )->ID;
$types   = [
	'sfwd-lms'   => [ 'sfwd-courses', 'sfwd-lessons' ],
	'lifterlms'  => [ 'course', 'lesson' ],
	'tutor'      => [ 'courses', 'lesson' ],
	'learnpress' => [ 'lp_course', 'lp_lesson' ],
][ $lms ];
$post    = static function ( $type, $title, $more = [] ) {
	return wp_insert_post(
		$more + [
			'post_type'    => $type,
			'post_title'   => $title,
			'post_status'  => 'publish',
			'post_author'  => 1,
			'post_content' => "<p>About $title.</p>",
		]
	);
};
$course  = $post( $types[0], 'Biology' );
$section = 0;

if ( 'lifterlms' === $lms ) {
	$section = $post( 'section', 'Section' );
	update_post_meta( $section, '_llms_parent_course', $course );
	update_post_meta( $section, '_llms_order', 1 );
} elseif ( 'tutor' === $lms ) {
	$section = $post( 'topics', 'Topic', [ 'post_parent' => $course ] );
} elseif ( 'learnpress' === $lms ) {
	$model                    = new \LearnPress\Models\CourseSectionModel();
	$model->section_name      = 'Section';
	$model->section_course_id = $course;
	$model->section_order     = 1;
	$section                  = $model->save()->section_id;
} else {
	// It adds its tables on the first visit to the admin area.
	require_once LEARNDASH_LMS_PLUGIN_DIR . 'includes/admin/classes-data-upgrades-actions/class-learndash-admin-data-upgrades-user-activity-db-table.php';
	Learndash_Admin_Data_Upgrades::get_instance( 'Learndash_Admin_Data_Upgrades_User_Activity_DB_Table' )->upgrade_db_tables();

	// LearnDash has two layouts; LAYOUT=modern tests the other one.
	LearnDash_Settings_Section_General_Appearance::set_setting( 'course_enabled', 'modern' === getenv( 'LAYOUT' ) ? 'yes' : '' );
	learndash_update_setting( $course, 'course_price_type', 'closed' );
	learndash_update_setting( $course, 'course_disable_lesson_progression', 'on' );
}

// Setup wizards and tours that cover the first page.
update_option( '_llms_first_time_setup_redirect', 'no' );
update_option( 'tutor-new-feature', '99' );
update_option( 'stellarwp_telemetry_learndash_show_optin', '0' );
update_user_meta( $learner, '_tutor_tour_completed', 1 );
update_user_meta( 1, '_tutor_tour_completed', 1 );

$lessons = [];

foreach ( [ 'session', 'all', 'none', 'php', 'empty', 'blocked', 'plain', 'cards', 'check' ] as $order => $name ) {
	$more   = 'tutor' === $lms ? [ 'post_parent' => $section, 'menu_order' => $order ] : [ 'menu_order' => $order ];
	$lesson = $post( $types[1], "Lesson $name", $more );

	if ( 'lifterlms' === $lms ) {
		// One as the block editor makes them.
		if ( 'session' === $name ) {
			update_post_meta( $lesson, '_llms_blocks_migrated', 'yes' );
			wp_update_post( [ 'ID' => $lesson, 'post_content' => '<!-- wp:paragraph --><p>Blocks.</p><!-- /wp:paragraph --><!-- wp:llms/lesson-progression /--><!-- wp:llms/lesson-navigation /-->' ] );
		}
		update_post_meta( $lesson, '_llms_parent_course', $course );
		update_post_meta( $lesson, '_llms_parent_section', $section );
		update_post_meta( $lesson, '_llms_order', $order + 1 );
	} elseif ( 'tutor' === $lms ) {
		update_post_meta( $lesson, '_tutor_course_id_for_lesson', $course );
	} elseif ( 'learnpress' === $lms ) {
		$item                    = new \LearnPress\Models\CourseSectionItemModel();
		$item->section_id        = $section;
		$item->section_course_id = $course;
		$item->item_id           = $lesson;
		$item->item_type         = 'lp_lesson';
		$item->item_order        = $order + 1;
		$item->save();
	} else {
		learndash_update_setting( $lesson, 'course', $course );
		update_post_meta( $lesson, 'course_id', $course );
	}

	$deck = PressPrimer_Flashcards_Deck::create( [ 'title' => "Deck $name", 'status' => 'published' ], 1 )['id'];
	PressPrimer_Flashcards_Card::create_many( $deck, [ [ 'front' => 'Osmosis', 'back' => 'Movement of water' ], [ 'front' => 'mRNA', 'back' => 'Messenger RNA' ] ] );

	if ( in_array( $name, [ 'cards', 'check' ], true ) ) {
		PressPrimer_Flashcards_Deck::update( $deck, [ 'study_mode' => $name ] );
	}

	if ( ! in_array( $name, [ 'empty', 'plain' ], true ) ) {
		PressPrimer_Flashcards_Lessons::save( $lesson, $deck, in_array( $name, [ 'all', 'none' ], true ) ? $name : 'session' );
	}

	$lessons[ $name ] = [ 'id' => $lesson ];
}

if ( 'lifterlms' === $lms ) {
	llms_enroll_student( $learner, $course, 'tests' );
} elseif ( 'tutor' === $lms ) {
	tutor_utils()->do_enroll( $course, 0, $learner );
} elseif ( 'learnpress' === $lms ) {
	wp_update_post( [ 'ID' => $course ] );
	$enrollment             = new \LearnPress\Models\UserItems\UserCourseModel();
	$enrollment->user_id    = $learner;
	$enrollment->item_id    = $course;
	$enrollment->item_type  = 'lp_course';
	$enrollment->ref_type   = '';
	$enrollment->status     = 'enrolled';
	$enrollment->graduation = 'in-progress';
	$enrollment->start_time = gmdate( 'Y-m-d H:i:s' );
	$enrollment->save();

	// Opening a lesson starts it, which the PHP tests don't do.
	foreach ( [ 'php', 'none' ] as $name ) {
		$started            = new \LearnPress\Models\UserItems\UserLessonModel();
		$started->user_id   = $learner;
		$started->item_id   = $lessons[ $name ]['id'];
		$started->item_type = 'lp_lesson';
		$started->ref_id    = $course;
		$started->ref_type  = 'lp_course';
		$started->parent_id = $enrollment->get_user_item_id();
		$started->status    = 'started';
		$started->save();
	}
} else {
	ld_update_course_access( $learner, $course );
}

foreach ( $lessons as $name => $lesson ) {
	if ( 'learnpress' === $lms ) {
		$url = learn_press_get_course( $course )->get_item_link( $lesson['id'] );
	} else {
		$url = 'sfwd-lms' === $lms ? learndash_get_step_permalink( $lesson['id'], $course ) : get_permalink( $lesson['id'] );
	}
	$lessons[ $name ]['url'] = $url;
}

$seed['lms'] = [ 'name' => $lms, 'course' => $course, 'lessons' => $lessons ];

// phpcs:ignore WordPress.WP.AlternativeFunctions.file_put_contents_file_put_contents -- Test file outside the site.
file_put_contents( $out, wp_json_encode( $seed ) );

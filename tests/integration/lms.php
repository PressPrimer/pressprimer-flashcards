<?php
/**
 * Tests decks in lessons against a real LMS plugin
 *
 * Run it with `tests/bin/site.sh with PLUGIN`, after tests/e2e/site/lms.php.
 *
 * @package PressPrimer_Flashcards
 * @subpackage Tests
 * @since 1.0.0
 */

if ( '1' !== getenv( 'PRESSPRIMER_FLASHCARDS_THROWAWAY_SITE' ) ) {
	exit( "Refusing to run: this changes data.\n" );
}

$seed     = json_decode( file_get_contents( getenv( 'PRESSPRIMER_FLASHCARDS_SEED' ) ), true )['lms']; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
$name     = $seed['name'];
$course   = $seed['course'];
$lesson   = $seed['lessons']['php']['id'];
$optional = $seed['lessons']['none']['id'];
$learner  = get_user_by( 'login', 'learner' )->ID;
$outsider = get_user_by( 'login', 'reporter' )->ID;
$class    = [
	'sfwd-lms'   => 'PressPrimer_Flashcards_LearnDash',
	'lifterlms'  => 'PressPrimer_Flashcards_LifterLMS',
	'tutor'      => 'PressPrimer_Flashcards_TutorLMS',
	'learnpress' => 'PressPrimer_Flashcards_LearnPress',
][ $name ];
$failures = 0;
$checks   = 0;
$check    = static function ( $label, $expected, $actual ) use ( &$failures, &$checks ) {
	++$checks;
	if ( $expected !== $actual ) {
		++$failures;
		echo "FAIL {$label}\n  expected " . wp_json_encode( $expected ) . "\n  actual   " . wp_json_encode( $actual ) . "\n";
	}
};
$call     = static function ( $method, $path, $params = [] ) {
	$request = new WP_REST_Request( $method, '/pressprimer-flashcards/v1' . $path );
	foreach ( $params as $key => $value ) {
		$request->set_param( $key, $value );
	}
	return rest_do_request( $request )->get_data();
};

// The integration that the plugin itself started.
$active = new ReflectionProperty( 'PressPrimer_Flashcards_Lessons', 'active' );
$active->setAccessible( true );
$active = $active->getValue();
$also   = 'tutor' === getenv( 'ALSO' ) ? 'PressPrimer_Flashcards_TutorLMS' : 'PressPrimer_Flashcards_LifterLMS';
$names  = array_map( 'get_class', $active );
$expect = getenv( 'ALSO' ) ? [ $class, $also ] : [ $class ];
sort( $names );
sort( $expect );
$check( 'only the LMS plugins that run are active', $expect, $names );
$lms = $active[ array_search( $class, array_map( 'get_class', $active ), true ) ];

// Both LifterLMS and Tutor LMS call their lessons "lesson".
$get_lms = new ReflectionMethod( 'PressPrimer_Flashcards_Lessons', 'get_lms' );
$get_lms->setAccessible( true );
$check( 'the lesson belongs to this LMS', $class, get_class( $get_lms->invoke( null, $lesson ) ) );

$check( 'courses of a lesson', [ $course ], array_values( $lms->get_course_ids( $lesson ) ) );
$check( 'enrolled', [ true, false ], [ $lms->is_enrolled( $learner, $course ), $lms->is_enrolled( $outsider, $course ) ] );
$check( 'finds the course', [ $course, $course, 0, 0 ], [ $lms->find_course( $learner, $lesson ), $lms->find_course( $learner, $lesson, 999 ), $lms->find_course( $outsider, $lesson ), $lms->find_course( 0, $lesson ) ] );
$check( 'not complete yet', false, $lms->is_complete( $learner, $lesson, $course ) );

// The LMS's own way to complete a lesson is refused. LearnPress has no
// filter for it; the browser test sends it the request.
wp_set_current_user( $learner );
$check( 'blocked', true, PressPrimer_Flashcards_Lessons::is_blocked( $lms, $lesson, $learner ) );
if ( 'learnpress' !== $name ) {
	$lms->complete( $learner, $lesson, $course );
	$check( 'the LMS does not complete it before the deck is done', false, $lms->is_complete( $learner, $lesson, $course ) );
}

// An optional deck leaves the lesson alone.
$check( 'optional deck blocks nothing', false, PressPrimer_Flashcards_Lessons::is_blocked( $lms, $optional, $learner ) );
$lms->complete( $learner, $optional, $course );
$check( 'the LMS completes that one', true, $lms->is_complete( $learner, $optional, $course ) );

$deck = PressPrimer_Flashcards_Lessons::get_deck( $lesson )['id'];
foreach ( PressPrimer_Flashcards_Card::get_ids( $deck ) as $card ) {
	$call( 'POST', "/study/decks/{$deck}/cards/{$card}/rating", [ 'rating' => 3 ] );
}
$result = $call( 'POST', "/study/lessons/{$lesson}/finish", [ 'course' => $course ] );
$check( 'studying completes the lesson', [ $course, true, true ], [ $result['course'] ?? 0, $result['finished'] ?? null, $result['complete'] ?? null ] );
$check( 'the LMS agrees', true, $lms->is_complete( $learner, $lesson, $course ) );
$check( 'nothing is blocked any more', false, PressPrimer_Flashcards_Lessons::is_blocked( $lms, $lesson, $learner ) );
$check( 'the others are untouched', false, $lms->is_complete( $learner, $seed['lessons']['session']['id'], $course ) );

// A card whose number is also that of a course can be rated.
global $wpdb;
$renumber = static function ( $from, $to ) use ( $wpdb ) {
	$wpdb->update( PressPrimer_Flashcards_Schema::table( 'cards' ), [ 'id' => $to ], [ 'id' => $from ] );
	$wpdb->update( PressPrimer_Flashcards_Schema::table( 'deck_cards' ), [ 'card_id' => $to ], [ 'card_id' => $from ] );
};
$in_deck  = PressPrimer_Flashcards_Card::get_ids( $deck );
if ( ! in_array( $course, $in_deck, true ) ) {
	$renumber( $course, $course + 1000000 );
	$renumber( $in_deck[0], $course );
}
$check( 'a card with the number of a course', false, isset( $call( 'POST', "/study/decks/{$deck}/cards/{$course}/rating", [ 'rating' => 3 ] )['code'] ) );

$check( 'no database errors', '', $wpdb->last_error );

echo "{$name}: {$checks} checks, {$failures} failed\n";
exit( $failures ? 1 : 0 );

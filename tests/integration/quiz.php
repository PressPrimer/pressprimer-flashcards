<?php
/**
 * Tests copying from question banks of the real PressPrimer Quiz
 *
 * Run it with `tests/bin/site.sh with pressprimer-quiz`, after
 * tests/e2e/site/quiz.php.
 *
 * @package PressPrimer_Flashcards
 * @subpackage Tests
 * @since 1.0.0
 */

if ( '1' !== getenv( 'PRESSPRIMER_FLASHCARDS_THROWAWAY_SITE' ) ) {
	exit( "Refusing to run: this changes data.\n" );
}

$seed     = json_decode( file_get_contents( getenv( 'PRESSPRIMER_FLASHCARDS_SEED' ) ), true )['quiz']; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
$banks    = $seed['banks'];
$teacher  = get_user_by( 'login', 'teacher' )->ID;
$failures = 0;
$checks   = 0;
$check    = static function ( $label, $expected, $actual ) use ( &$failures, &$checks ) {
	++$checks;
	if ( $expected !== $actual ) {
		++$failures;
		echo "FAIL {$label}\n  expected " . wp_json_encode( $expected ) . "\n  actual   " . wp_json_encode( $actual ) . "\n";
	}
};
$call     = static function ( $path, $user, $page = 1 ) {
	wp_set_current_user( $user );
	$request = new WP_REST_Request( 'GET', '/pressprimer-flashcards/v1' . $path );
	$request->set_param( 'page', $page );
	$response = rest_do_request( $request );
	return [ $response->get_status(), json_decode( wp_json_encode( $response->get_data() ), true ) ];
};

$names = array_column( $call( '/quiz-banks', 1 )[1], 'questions', 'name' );
ksort( $names );
$check( 'banks', [ 'Cell questions' => 3, 'Many questions' => 120, 'Teacher’s bank' => 0, 'To delete' => 1 ], $names );
$check( 'a teacher sees their own', [ 'Teacher’s bank' ], array_column( $call( '/quiz-banks', $teacher )[1], 'name' ) );
$check( 'and no other', [ 404, 200 ], [ $call( "/quiz-banks/{$banks['cells']}/cards", $teacher )[0], $call( "/quiz-banks/{$banks['own']}/cards", $teacher )[0] ] );
$check( 'nobody else', [ 401, 403 ], [ $call( '/quiz-banks', 0 )[0], $call( '/quiz-banks', get_user_by( 'login', 'reporter' )->ID )[0] ] );
$share = '__return_true';
add_filter( 'pressprimer_quiz_can_access_bank', $share );
$check( 'shared banks too', 200, $call( "/quiz-banks/{$banks['cells']}/cards", $teacher )[0] );
remove_filter( 'pressprimer_quiz_can_access_bank', $share );

list( , $result ) = $call( "/quiz-banks/{$banks['cells']}/cards", 1 );
$check( 'all read', [ 3, false ], [ count( $result['cards'] ), $result['more'] ] );
list( $mc, $ma, $tf ) = $result['cards'];
$check(
	'multiple choice',
	[
		'front'       => '<p>What makes most of a cell’s <strong>ATP</strong>?</p>',
		'back'        => 'Mitochondrion',
		'explanation' => '<p>Yes, by respiration.</p><p>Well done.</p>',
		'choices'     => '<ul><li>Ribosome</li><li>Mitochondrion</li></ul>',
		'categories'  => [ 'Biology > Cells' ],
		'tags'        => [ 'exam' ],
	],
	$mc
);
$check( 'several answers', '<ul><li>Chloroplast</li><li>Cell wall</li></ul>', $ma['back'] );
$check( 'true or false', [ '<p>Red blood cells have no nucleus.</p><p>True or false?</p>', 'True', '' ], [ $tf['front'], $tf['back'], $tf['choices'] ] );

list( , $first )  = $call( "/quiz-banks/{$banks['many']}/cards", 1 );
list( , $second ) = $call( "/quiz-banks/{$banks['many']}/cards", 1, 2 );
$fronts           = array_column( array_merge( $first['cards'], $second['cards'] ), 'front' );
$check( 'in pages, each question once, in order', [ 100, true, 20, false, 120, '<p>Question 1</p>', '<p>Question 120</p>' ], [ count( $first['cards'] ), $first['more'], count( $second['cards'] ), $second['more'], count( array_unique( $fronts ) ), $fronts[0], $fronts[119] ] );

// Quiz deletes the images of a question that is deleted for good, but not
// ones a card shows.
$image = static function ( $name ) use ( $seed ) {
	$upload     = wp_upload_bits( "$name.png", null, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' ) );
	$attachment = wp_insert_attachment( [ 'post_mime_type' => 'image/png', 'post_title' => $name, 'post_status' => 'inherit' ], $upload['file'] );
	add_post_meta( $attachment, '_ppq_question_id', $seed['to_delete'] );
	add_post_meta( $attachment, PressPrimer_Quiz_Question::UPLOADED_BY_META, 1 );
	return [ $attachment, $upload['url'] ];
};
list( $kept, $url ) = $image( 'kept' );
list( $gone )       = $image( 'gone' );
wp_set_current_user( 1 );
$deck = PressPrimer_Flashcards_Deck::create( [ 'title' => 'With image' ], 1 )['id'];
PressPrimer_Flashcards_Card::create_many( $deck, [ [ 'front' => "<img src=\"$url\">", 'back' => 'A' ] ] );
$question = PressPrimer_Quiz_Question::get( $seed['to_delete'] );
$question->force_delete();
$check( 'an image in use is kept, another is not', [ true, false ], [ (bool) get_post( $kept ), (bool) get_post( $gone ) ] );

echo "pressprimer-quiz: {$checks} checks, {$failures} failed\n";
exit( $failures ? 1 : 0 );

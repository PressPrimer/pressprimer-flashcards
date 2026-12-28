<?php
/**
 * Adds question banks to a throwaway site that has PressPrimer Quiz
 *
 * @package PressPrimer_Flashcards
 * @subpackage Tests
 * @since 1.0.0
 */

$out  = getenv( 'PRESSPRIMER_FLASHCARDS_SEED' );
$seed = $out ? json_decode( file_get_contents( $out ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

if ( ! $seed ) {
	exit( "Refusing to run: only tests/bin/site.sh should call this.\n" );
}

$fail = static function ( $value ) {
	is_wp_error( $value ) && exit( esc_html( $value->get_error_message() ) . "\n" );
	return $value;
};
$bank = static function ( $name, $owner = 1 ) use ( $fail ) {
	return (int) $fail( PressPrimer_Quiz_Bank::create( [ 'name' => $name, 'owner_id' => $owner ] ) );
};
$ask  = static function ( $bank, $type, $stem, $answers, $more = [] ) use ( $fail ) {
	return (int) $fail(
		PressPrimer_Quiz_Question::create_with_content(
			$more + [
				'type'     => $type,
				'stem'     => $stem,
				'bank_ids' => [ $bank ],
				'answers'  => array_map(
					static function ( $answer ) {
						return [ 'text' => $answer[0], 'is_correct' => $answer[1], 'feedback' => $answer[2] ?? '' ];
					},
					$answers
				),
			]
		)
	)->id;
};

wp_set_current_user( 1 );
$teacher = get_user_by( 'login', 'teacher' );
$teacher->add_cap( 'pressprimer_quiz_manage_own' );

$parent = PressPrimer_Quiz_Category::create( [ 'name' => 'Biology', 'taxonomy' => 'category' ] );
$child  = PressPrimer_Quiz_Category::create( [ 'name' => 'Cells', 'taxonomy' => 'category', 'parent_id' => $parent ] );
$tag    = PressPrimer_Quiz_Category::create( [ 'name' => 'exam', 'taxonomy' => 'tag' ] );

$cells = $bank( 'Cell questions' );
$ask( $cells, 'mc', '<p>What makes most of a cell’s <strong>ATP</strong>?</p>', [ [ 'Ribosome', false, 'No, that builds proteins.' ], [ 'Mitochondrion', true, 'Yes, by respiration.' ] ], [ 'feedback_correct' => 'Well done.', 'category_ids' => [ $child ], 'tag_ids' => [ $tag ] ] );
$ask( $cells, 'ma', '<p>Which of these are in plant cells?</p>', [ [ 'Chloroplast', true ], [ 'Cell wall', true ], [ 'Centriole', false ] ] );
$ask( $cells, 'tf', '<p>Red blood cells have no nucleus.</p>', [ [ 'True', true ], [ 'False', false ] ] );

$many = $bank( 'Many questions' );
for ( $i = 1; $i <= 120; $i++ ) {
	$ask( $many, 'mc', "<p>Question $i</p>", [ [ "Answer $i", true ], [ 'Other', false ] ] );
}

$seed['quiz'] = [
	'banks'     => [
		'cells' => $cells,
		'many'  => $many,
		'own'   => $bank( 'Teacher’s bank', $teacher->ID ),
	],
	'to_delete' => $ask( $bank( 'To delete' ), 'mc', 'Delete me', [ [ 'A', true ], [ 'B', false ] ] ),
];

// phpcs:ignore WordPress.WP.AlternativeFunctions.file_put_contents_file_put_contents -- Test file outside the site.
file_put_contents( $out, wp_json_encode( $seed ) );

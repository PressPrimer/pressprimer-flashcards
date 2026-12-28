<?php
/**
 * Fills a throwaway site for the browser tests
 *
 * @package PressPrimer_Flashcards
 * @subpackage Tests
 * @since 1.0.0
 */

global $wpdb;

$out = getenv( 'PRESSPRIMER_FLASHCARDS_SEED' );

if ( ! $out ) {
	exit( "Refusing to run: only tests/bin/site.sh should call this.\n" );
}

$make = static function ( $title, $cards = [], $status = 'published', $author = 1 ) {
	$deck = PressPrimer_Flashcards_Deck::create(
		[
			'title'  => $title,
			'status' => $status,
		],
		$author
	);

	if ( $cards ) {
		$made = PressPrimer_Flashcards_Card::create_many( $deck['id'], $cards );
		if ( is_wp_error( $made ) ) {
			exit( esc_html( $made->get_error_message() ) );
		}
	}

	return $deck['id'];
};
$terms = static function ( $count ) {
	$cards = [];
	for ( $i = 1; $i <= $count; $i++ ) {
		$cards[] = [
			'front' => "Term $i",
			'back'  => "Meaning <b>$i</b>",
			'tags'  => [ $i % 2 ? 'odd' : 'even' ],
		];
	}
	return $cards;
};
$card  = static function ( $front, $back, $tags = [] ) {
	return compact( 'front', 'back', 'tags' );
};
$user  = static function ( $name, $role = 'subscriber', $tour = 'done' ) {
	$id = wp_insert_user(
		[
			'user_login'   => $name,
			'display_name' => $name,
			'user_pass'    => wp_generate_password( 24 ),
			'user_email'   => "$name@example.com",
			'role'         => $role,
		]
	);
	update_user_meta( $id, PressPrimer_Flashcards_Onboarding::META_STEP, $tour );
	return $id;
};

wp_set_current_user( 1 );
update_user_meta( 1, PressPrimer_Flashcards_Onboarding::META_STEP, 'done' );

// Most tests are about spaced practice.
update_option( 'pressprimer_flashcards_study_mode', 'spaced' );

$osmosis = $card( 'Osmosis', 'Movement of water across a membrane toward the side with more solute.' );
$cells   = [
	$card( 'What does a mitochondrion do?', 'It makes most of the cell’s <b>ATP</b>, the molecule that carries chemical energy.', [ 'organelles' ] ),
	$osmosis,
	$card( 'Phases of mitosis, in order', '<ol><li>Prophase</li><li>Metaphase</li><li>Anaphase</li><li>Telophase</li></ol>' ),
];
$decks   = [
	'export'   => $make( 'Cell biology basics', $cells ),
	'study'    => $make(
		'Cell biology five',
		[
			$cells[0],
			$osmosis,
			$card( 'Name the four phases of mitosis, in order.', '<ol><li>Prophase</li><li>Metaphase</li><li>Anaphase</li><li>Telophase</li></ol><p>Many courses add prometaphase between the first two. Cytokinesis, the split of the cytoplasm, usually overlaps with telophase.</p>' ),
			$card( 'Short for messenger RNA', 'mRNA' ),
		]
	),
];

for ( $i = 1; $i <= 20; $i++ ) {
	$make( "Filler $i", [], 'draft' );
}

// Pages for the player, one per theme.
$pages = [];
foreach ( array_merge( [ '' ], array_keys( PressPrimer_Flashcards_Frontend::get_themes() ) ) as $name ) {
	$pages[ $name ? $name : 'default' ] = wp_insert_post(
		[
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => "Deck $name",
			'post_content' => "[pressprimer_flashcards_deck id=\"{$decks['study']}\" theme=\"$name\"]",
		]
	);
}
$decks['math'] = $make(
	'Circles',
	[
		[
			'front'       => 'Area of a circle with radius \\( r \\)?',
			'back'        => '\\[ A = \\pi r^2 \\]',
			'explanation' => 'Double the radius and the area is \\( 2^2 = 4 \\) times as large.',
		],
		$card( 'Distance around a circle', '\\[ C = 2 \\pi r = \\pi d = \\lim_{n \\to \\infty} 2 n r \\sin \\frac{\\pi}{n} \\]' ),
	]
);
$pages['math'] = wp_insert_post(
	[
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Circles',
		'post_content' => "[pressprimer_flashcards_deck id=\"{$decks['math']}\"]",
	]
);
// A card longer than its box.
$decks['long'] = $make( 'Long card', [ $card( 'Long', str_repeat( '<p>One line of a long answer.</p>', 40 ) ) ] );
$pages['long'] = wp_insert_post(
	[
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Long card',
		'post_content' => "[pressprimer_flashcards_deck id=\"{$decks['long']}\"]",
	]
);
// The other two ways to study.
foreach ( [ 'cards', 'check' ] as $mode ) {
	$decks[ $mode ] = $make( "Deck with $mode", $terms( 3 ) );
	PressPrimer_Flashcards_Deck::update( $decks[ $mode ], [ 'study_mode' => $mode ] );
	$pages[ $mode ] = wp_insert_post(
		[
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => "Study $mode",
			'post_content' => "[pressprimer_flashcards_deck id=\"{$decks[ $mode ]}\"]",
		]
	);
}
$pages['my'] = wp_insert_post(
	[
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'My decks',
		'post_content' => '<!-- wp:pressprimer-flashcards/my-decks /-->',
	]
);

// One picture for the Media Library.
$uploads = wp_upload_dir();
$file    = $uploads['path'] . '/cell.png';
$image   = imagecreatetruecolor( 300, 200 );
imagefill( $image, 0, 0, imagecolorallocate( $image, 40, 120, 200 ) );
imagepng( $image, $file );
$attachment = wp_insert_attachment(
	[
		'post_mime_type' => 'image/png',
		'post_title'     => 'cell',
		'post_status'    => 'inherit',
	],
	$file
);
require_once ABSPATH . 'wp-admin/includes/image.php';
wp_update_attachment_metadata( $attachment, wp_generate_attachment_metadata( $attachment, $file ) );
update_post_meta( $attachment, '_wp_attachment_image_alt', 'A cell' );

$users = [
	'admin'    => 1,
	'newcomer' => $user( 'newcomer', 'administrator', 'welcome' ),
	'skipper'  => $user( 'skipper', 'administrator', 'welcome' ),
	'veteran'  => $user( 'veteran', 'administrator' ),
	'teacher'  => $user( 'teacher' ),
	'drafter'  => $user( 'drafter' ),
	'reporter' => $user( 'reporter' ),
	'learner'  => $user( 'learner' ),
	'studier'  => $user( 'studier' ),
];
foreach ( [ 'teacher', 'reporter', 'drafter' ] as $name ) {
	( new WP_User( $users[ $name ] ) )->add_cap( PressPrimer_Flashcards_Capabilities::MANAGE_OWN );
}

// The reporter's own decks have known results: 2 learners, 4 cards, 3 of
// the 8 possible cards mastered, and "Osmosis" forgotten 5 times.
$reported = $make( 'Reported deck', array_merge( $cells, [ $card( 'Ribosome', 'Builds proteins' ) ] ), 'published', $users['reporter'] );
$make( 'Unstudied deck', $terms( 2 ), 'draft', $users['reporter'] );
$results = [
	[ 'learner', 0, 30, 0 ],
	[ 'learner', 1, 1, 3 ],
	[ 'learner', 3, 25, 0 ],
	[ 'studier', 0, 21, 1 ],
	[ 'studier', 1, 6, 2 ],
];
foreach ( $results as list( $name, $position, $interval, $lapses ) ) {
	$wpdb->insert(
		PressPrimer_Flashcards_Schema::table( 'progress' ),
		[
			'user_id'       => $users[ $name ],
			'card_id'       => PressPrimer_Flashcards_Card::get_by_deck( $reported )[ $position ]['id'],
			'ease'          => 2.5,
			'interval_days' => $interval,
			'mastered'      => (int) ( $interval >= 21 ),
			'repetitions'   => 3,
			'lapses'        => $lapses,
			'due_on'        => gmdate( 'Y-m-d', time() + 9 * DAY_IN_SECONDS ),
			'reviewed_at'   => current_time( 'mysql', true ),
		]
	);
}

// 70 cards in the last month and 100 in the last three.
foreach ( [ [ 'learner', 0, 8 ], [ 'studier', 0, 4 ], [ 'learner', 3, 38 ], [ 'studier', 20, 20 ], [ 'learner', 60, 30 ] ] as list( $name, $ago, $count ) ) {
	$wpdb->insert(
		PressPrimer_Flashcards_Schema::table( 'study_days' ),
		[
			'user_id'        => $users[ $name ],
			'studied_on'     => PressPrimer_Flashcards_Scheduler::add_days( PressPrimer_Flashcards_Progress::today(), -$ago ),
			'deck_id'        => $reported,
			'cards_reviewed' => $count,
		]
	);
}

$cookies = static function ( $id ) {
	$expires = time() + DAY_IN_SECONDS;
	return [
		LOGGED_IN_COOKIE => wp_generate_auth_cookie( $id, $expires, 'logged_in' ),
		AUTH_COOKIE      => wp_generate_auth_cookie( $id, $expires, 'auth' ),
	];
};

// phpcs:ignore WordPress.WP.AlternativeFunctions.file_put_contents_file_put_contents -- Test file outside the site.
file_put_contents( $out, wp_json_encode( [ 'themes' => array_keys( PressPrimer_Flashcards_Frontend::get_themes() ), 'decks' => $decks + [ 'reported' => $reported ], 'pages' => $pages, 'cookies' => array_map( $cookies, $users ) ] ) );

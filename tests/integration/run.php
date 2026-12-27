<?php
/**
 * Data layer and REST tests against a real WordPress and database.
 *
 * Writes and deletes data, so run it on a throwaway site only:
 *
 *     npm run test:integration
 *
 * @package PressPrimer_Flashcards
 * @subpackage Tests
 * @since 1.0.0
 */

if ( '1' !== getenv( 'PRESSPRIMER_FLASHCARDS_THROWAWAY_SITE' ) ) {
	exit( "Refusing to run: this deletes data. Set PRESSPRIMER_FLASHCARDS_THROWAWAY_SITE=1 on a throwaway site.\n" );
}

$failures = 0;
$checks   = 0;
$check    = static function ( $label, $expected, $actual ) use ( &$failures, &$checks ) {
	++$checks;
	if ( $expected !== $actual ) {
		++$failures;
		echo "FAIL {$label}\n  expected " . wp_json_encode( $expected ) . "\n  actual   " . wp_json_encode( $actual ) . "\n";
	}
};
$call     = static function ( $method, $path, $params = [], $user = 0 ) {
	wp_set_current_user( $user );
	$request = new WP_REST_Request( $method, '/pressprimer-flashcards/v1' . $path );
	foreach ( $params as $key => $value ) {
		$request->set_param( $key, $value );
	}
	$response = rest_do_request( $request );

	return [ $response->get_status(), json_decode( wp_json_encode( $response->get_data() ), true ) ];
};
$user     = static function ( $role ) {
	return wp_insert_user(
		[
			'user_login' => uniqid( $role ),
			'user_pass'  => wp_generate_password( 32 ),
			'user_email' => uniqid( $role ) . '@example.com',
			'role'       => $role,
		]
	);
};

global $wpdb;
$wpdb->suppress_errors( false );

// Roles: an LMS teacher role that appears after activation is picked up once.
add_role( 'group_leader', 'Group Leader', [ 'read' => true ] );
PressPrimer_Flashcards_Capabilities::setup();
$check( 'teacher role granted', true, get_role( 'group_leader' )->has_cap( 'pressprimer_flashcards_manage_own' ) );
get_role( 'group_leader' )->remove_cap( 'pressprimer_flashcards_manage_own' );
PressPrimer_Flashcards_Capabilities::setup();
$check( 'removed capability stays removed', false, get_role( 'group_leader' )->has_cap( 'pressprimer_flashcards_manage_own' ) );
get_role( 'group_leader' )->add_cap( 'pressprimer_flashcards_manage_own' );

$admin   = $user( 'administrator' );
$teacher = $user( 'group_leader' );
$other   = $user( 'group_leader' );
$learner = $user( 'subscriber' );

// Authoring permissions.
$check( 'guest cannot list decks', 401, $call( 'GET', '/decks' )[0] );
$check( 'learner cannot create', 403, $call( 'POST', '/decks', [ 'title' => 'X' ], $learner )[0] );
$check( 'title required', 400, $call( 'POST', '/decks', [ 'title' => ' ' ], $teacher )[0] );
list( $status, $deck ) = $call( 'POST', '/decks', [ 'title' => 'Capitals', 'accent' => '#AA0000', 'status' => 'nonsense' ], $teacher );
$id = $deck['id'];
$check( 'created', [ 201, 'draft', $teacher ], [ $status, $deck['status'], $deck['author_id'] ] );
$check( 'other teacher gets 404', 404, $call( 'GET', "/decks/{$id}", [], $other )[0] );
$check( 'other teacher cannot delete', 404, $call( 'DELETE', "/decks/{$id}", [], $other )[0] );
$check( 'admin can read', 200, $call( 'GET', "/decks/{$id}", [], $admin )[0] );
$check( 'other teacher lists nothing', 0, $call( 'GET', '/decks', [], $other )[1]['total'] );
$check( 'search finds it', 1, $call( 'GET', '/decks', [ 'search' => 'capit' ], $teacher )[1]['total'] );
$check( 'percent is literal in search', 0, $call( 'GET', '/decks', [ 'search' => '%' ], $teacher )[1]['total'] );

// Cards.
$check( 'empty side refused', 400, $call( 'POST', "/decks/{$id}/cards", [ 'cards' => [ [ 'front' => 'A', 'back' => '<p></p>' ] ] ], $teacher )[0] );
$cards = $call(
	'POST',
	"/decks/{$id}/cards",
	[
		'cards' => [
			[ 'front' => '<b>France</b><script>x</script>', 'back' => 'Paris', 'tags' => [ 'europe', 'europe', 'a,b' ] ],
			[ 'front' => 'Japan', 'back' => 'Tokyo' ],
			[ 'front' => 'Peru', 'back' => 'Lima' ],
		],
	],
	$teacher
)[1];
$ids   = array_column( $cards, 'id' );
$check( 'script tag stripped', false, strpos( $cards[0]['front'], '<script' ) );
$check( 'bold kept', 0, strpos( $cards[0]['front'], '<b>France</b>' ) );
$check( 'tags cleaned', [ 'a b', 'europe' ], $cards[0]['tags'] );
$check( 'card count', 3, PressPrimer_Flashcards_Deck::get( $id )['card_count'] );
$check( 'other teacher cannot edit a card', 404, $call( 'PUT', "/cards/{$ids[0]}", [ 'back' => 'Rome' ], $other )[0] );
$edited = $call( 'PUT', "/cards/{$ids[0]}", [ 'back' => 'Lyon' ], $teacher )[1];
$check( 'partial card update', [ $cards[0]['front'], 'Lyon' ], [ $edited['front'], $edited['back'] ] );
$call( 'PUT', "/decks/{$id}/order", [ 'ids' => [ $ids[2], 999999 ] ], $teacher );
$check( 'reorder', [ $ids[2], $ids[0], $ids[1] ], array_column( PressPrimer_Flashcards_Card::get_by_deck( $id ), 'id' ) );

// Study access.
$check( 'draft hidden from guests', 404, $call( 'GET', "/study/decks/{$id}" )[0] );
$check( 'draft cannot be rated', 404, $call( 'POST', "/study/decks/{$id}/cards/{$ids[0]}/rating", [ 'rating' => 3 ], $learner )[0] );
$call( 'PUT', "/decks/{$id}", [ 'status' => 'private' ], $teacher );
$check( 'private hidden from learners', 404, $call( 'GET', "/study/decks/{$id}", [], $learner )[0] );
$check( 'private open to its author', 200, $call( 'GET', "/study/decks/{$id}", [], $teacher )[0] );
$call( 'PUT', "/decks/{$id}", [ 'status' => 'published' ], $teacher );
list( $status, $study ) = $call( 'GET', "/study/decks/{$id}" );
$check( 'guest can study', [ 200, 3, [] ], [ $status, count( $study['cards'] ), $study['progress'] ] );
$check( 'author not exposed', false, isset( $study['author_id'] ) );

// Rating.
$zone  = 'Pacific/Kiritimati';
$today = PressPrimer_Flashcards_Progress::today( $zone );
$check( 'learner timezone used', wp_date( 'Y-m-d', null, new DateTimeZone( $zone ) ), $today );
$check( 'bad timezone falls back', wp_date( 'Y-m-d' ), PressPrimer_Flashcards_Progress::today( 'Mars/Base' ) );
$rate = static function ( $card, $rating ) use ( $call, $learner, $zone, $id ) {
	return $call( 'POST', "/study/decks/{$id}/cards/{$card}/rating", [ 'rating' => $rating, 'timezone' => $zone ], $learner );
};
$check( 'guest cannot save', 401, $call( 'POST', "/study/decks/{$id}/cards/{$ids[0]}/rating", [ 'rating' => 3 ] )[0] );
$check( 'rating out of range', 400, $rate( $ids[0], 5 )[0] );
$check( 'again is due today', $today, $rate( $ids[0], 1 )[1]['due_on'] );
$check( 'then good is two days', PressPrimer_Flashcards_Scheduler::add_days( $today, 2 ), $rate( $ids[0], 3 )[1]['due_on'] );
$check( 'a repeat before it is due changes nothing', 1, $rate( $ids[0], 4 )[1]['repetitions'] );
$check( 'one row per card', '1', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id = %d', PressPrimer_Flashcards_Schema::table( 'progress' ), $learner ) ) );
$rate( $ids[1], 1 );

// Summary: one mastered card, one due, and a streak across yesterday.
$wpdb->update( PressPrimer_Flashcards_Schema::table( 'progress' ), [ 'interval_days' => 21 ], [ 'user_id' => $learner, 'card_id' => $ids[0] ] );
foreach ( [ -1, -2, -4 ] as $offset ) {
	$wpdb->insert( PressPrimer_Flashcards_Schema::table( 'study_days' ), [ 'user_id' => $learner, 'studied_on' => PressPrimer_Flashcards_Scheduler::add_days( $today, $offset ), 'cards_reviewed' => 1 ] );
}
$summary = $call( 'GET', '/study/summary', [ 'timezone' => $zone ], $learner )[1];
$check( 'summary', [ 'seen' => 2, 'due' => 1, 'mastered' => 1, 'id' => $id, 'title' => 'Capitals', 'cards' => 3 ], $summary['decks'][0] );
$check( 'streak stops at the gap', 3, $summary['streak'] );
$check( 'streak survives until a day is missed', 3, PressPrimer_Flashcards_Progress::get_streak( $learner, PressPrimer_Flashcards_Scheduler::add_days( $today, 1 ) ) );
$check( 'streak ends after a missed day', 0, PressPrimer_Flashcards_Progress::get_streak( $learner, PressPrimer_Flashcards_Scheduler::add_days( $today, 2 ) ) );

// Moving guest progress into an account.
$import = [
	[ 'card_id' => $ids[2], 'ease' => 99, 'interval_days' => 9999, 'repetitions' => 3, 'lapses' => 0, 'due_on' => '2999-01-01', 'reviewed_at' => '2026-01-01T00:00:00Z' ],
	[ 'card_id' => $ids[1], 'ease' => 2.5, 'interval_days' => 9, 'repetitions' => 3, 'lapses' => 0, 'due_on' => $today, 'reviewed_at' => '2020-01-01T00:00:00Z' ],
	[ 'card_id' => 999999, 'reviewed_at' => '2026-01-01T00:00:00Z' ],
	'nonsense',
];
$check( 'guest cannot import', 401, $call( 'POST', "/study/decks/{$id}/progress", [ 'cards' => $import ] )[0] );
$saved = array_column( $call( 'POST', "/study/decks/{$id}/progress", [ 'cards' => $import, 'timezone' => $zone ], $learner )[1]['progress'], null, 'card_id' );
$check( 'only cards in the deck', 3, count( $saved ) );
$check( 'imported numbers kept in range', [ 3.5, 365, PressPrimer_Flashcards_Scheduler::add_days( $today, 365 ) ], [ $saved[ $ids[2] ]['ease'], $saved[ $ids[2] ]['interval_days'], $saved[ $ids[2] ]['due_on'] ] );
$check( 'later review wins', 0, $saved[ $ids[1] ]['interval_days'] );
$wpdb->delete( PressPrimer_Flashcards_Schema::table( 'progress' ), [ 'user_id' => $learner, 'card_id' => $ids[2] ] );

// Placement.
$check( 'learner cannot list decks for the block', 403, $call( 'GET', '/deck-options', [], $learner )[0] );
$check( 'block options', [ [ 'id' => $id, 'title' => 'Capitals' ] ], $call( 'GET', '/deck-options', [], $admin )[1] );
wp_set_current_user( 0 );
$check( 'shortcode', true, false !== strpos( do_shortcode( "[pressprimer_flashcards_deck id='{$id}' theme='bold']" ), "data-deck=\"{$id}\" data-theme=\"bold\"" ) );
$check( 'missing deck shows guests nothing', '', do_shortcode( '[pressprimer_flashcards_deck id="999999"]' ) );
$check( 'block matches shortcode', true, false !== strpos( do_blocks( "<!-- wp:pressprimer-flashcards/deck {\"deckId\":{$id},\"theme\":\"bold\"} /-->" ), do_shortcode( "[pressprimer_flashcards_deck id='{$id}' theme='bold']" ) ) );

// Settings.
$check( 'teacher cannot read settings', 403, $call( 'GET', '/settings', [], $teacher )[0] );
$check( 'teacher cannot save settings', 403, $call( 'POST', '/settings', [ 'new_cards_per_session' => 5 ], $teacher )[0] );
$check( 'settings cleaned', [ 'default_theme' => 'clean', 'accent' => '', 'font' => '', 'font_size' => 0, 'new_cards_per_session' => 200, 'remove_data_on_uninstall' => false ], $call( 'POST', '/settings', [ 'default_theme' => 'nope', 'accent' => 'red;x', 'font' => 'Comic', 'font_size' => 99, 'new_cards_per_session' => 9999, 'remove_data_on_uninstall' => 'false', 'junk' => 1 ], $admin )[1] );
$check( 'unknown setting not stored', false, get_option( 'pressprimer_flashcards_junk' ) );
$call( 'POST', '/settings', [ 'default_theme' => 'riso' ], $admin );
$check( 'default theme used when a deck has none', 'riso', $call( 'GET', "/study/decks/{$id}" )[1]['theme'] );
$call( 'POST', '/settings', [ 'accent' => '#0a7d5a', 'font' => 'georgia', 'font_size' => 18 ], $admin );
$look = PressPrimer_Flashcards_Frontend::get_script_config()['look'];
$check( 'site-wide look reaches the player', [ '#0a7d5a', 0, 18 ], [ $look['accent'], strpos( $look['font'], 'Georgia' ), $look['size'] ] );
$call( 'POST', '/settings', [ 'accent' => '', 'font' => '', 'font_size' => 0 ], $admin );
$call( 'POST', '/settings', [ 'remove_data_on_uninstall' => true ], $admin );
$check( 'uninstall option readable by uninstall.php', 1, (int) get_option( 'pressprimer_flashcards_remove_data_on_uninstall' ) );
$call( 'POST', '/settings', [ 'remove_data_on_uninstall' => false ], $admin );

// Plain text fields keep a less-than sign as typed.
$math = $call( 'POST', '/decks', [ 'title' => 'pH < 7 & "x" <script>x</script>', 'description' => 'a < b' ], $teacher )[1];
$check( 'less-than kept in title and description', [ 'pH < 7 & "x"', 'a < b' ], [ $math['title'], $math['description'] ] );
$check( 'search finds it', 1, $call( 'GET', '/decks', [ 'search' => 'pH < 7' ], $teacher )[1]['total'] );
$tagged = $call( 'POST', "/decks/{$math['id']}/cards", [ 'cards' => [ [ 'front' => 'a', 'back' => 'b', 'tags' => [ 'x < y' ] ] ] ], $teacher )[1];
$check( 'less-than kept in tags', [ 'x < y' ], $tagged[0]['tags'] );
$call( 'DELETE', "/decks/{$math['id']}", [], $teacher );

// Reports: 2 learners and 3 cards, so 6 possible; 2 are mastered.
$progress = PressPrimer_Flashcards_Schema::table( 'progress' );
$pupil    = $user( 'subscriber' );
$report   = $call( 'POST', '/decks', [ 'title' => 'Report deck', 'status' => 'published' ], $teacher )[1]['id'];
$made     = $call( 'POST', "/decks/{$report}/cards", [ 'cards' => [ [ 'front' => 'One<br>more', 'back' => '1' ], [ 'front' => '<img src="https://example.com/a.png">', 'back' => '2' ], [ 'front' => 'Three', 'back' => '3' ] ] ], $teacher )[1];
$study    = static function ( $who, $card, $interval, $lapses ) use ( $wpdb, $progress, $report, $made ) {
	$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i ( user_id, studied_on, deck_id, cards_reviewed ) VALUES ( %d, %s, %d, 1 )', PressPrimer_Flashcards_Schema::table( 'study_days' ), $who, '2026-01-05', $report ) );
	$wpdb->insert( $progress, [ 'user_id' => $who, 'card_id' => $made[ $card ]['id'], 'ease' => 2.5, 'interval_days' => $interval, 'repetitions' => 1, 'lapses' => $lapses, 'due_on' => '2027-01-01', 'reviewed_at' => '2026-12-01 00:00:00' ] );
};
$others = PressPrimer_Flashcards_Reports::get_totals( $teacher );
$study( $pupil, 0, 21, 2 );
$study( $pupil, 1, 20, 4 );
$study( $admin, 0, 90, 1 );
$row = $call( 'GET', '/reports/decks', [ 'search' => 'Report deck' ], $teacher )[1];
$check( 'deck report', [ 'id' => $report, 'title' => 'Report deck', 'status' => 'published', 'cards' => 3, 'learners' => 2, 'mastery' => 33, 'forgotten' => 7 ], $row['items'][0] );
$check( 'report count', 1, $row['total'] );
$check( 'totals include it', $others['learners'] + 2, PressPrimer_Flashcards_Reports::get_totals( $teacher )['learners'] );
$hard = $call( 'GET', "/reports/decks/{$report}/cards", [], $teacher )[1];
$check( 'hardest cards', [ [ '(image)', 4, 1 ], [ 'One more', 3, 2 ] ], array_map( static function ( $card ) { return [ $card['front'], $card['forgotten'], $card['learners'] ]; }, $hard ) );
$stranger = $user( 'subscriber' );
( new WP_User( $stranger ) )->add_cap( PressPrimer_Flashcards_Capabilities::MANAGE_OWN );
$check( 'other teachers see none of it', [ 0, [], 404 ], [ $call( 'GET', '/reports/decks', [], $stranger )[1]['total'], $call( 'GET', '/dashboard', [], $stranger )[1]['cards'], $call( 'GET', "/reports/decks/{$report}/cards", [], $stranger )[0] ] );
$check( 'learners get no reports', [ 403, 403, 403 ], [ $call( 'GET', '/dashboard', [], $pupil )[0], $call( 'GET', '/reports/decks', [], $pupil )[0], $call( 'GET', "/reports/decks/{$report}/cards", [], $pupil )[0] ] );
foreach ( PressPrimer_Flashcards_Reports::SORTS as $sort ) {
	$values = array_column( $call( 'GET', '/reports/decks', [ 'orderby' => $sort, 'order' => 'asc' ], $admin )[1]['items'], $sort );
	$sorted = $values;
	sort( $sorted, SORT_FLAG_CASE | SORT_NATURAL );
	$check( "sorted by {$sort}", $sorted, $values );
}
$check( 'unknown sort ignored', 200, $call( 'GET', '/reports/decks', [ 'orderby' => 'id; DROP TABLE x', 'order' => 'x' ], $admin )[0] );

// Activity by day. The teacher's deck was studied by two people today; $pupil
// also studied someone else's deck.
$days_table = PressPrimer_Flashcards_Schema::table( 'study_days' );
$site_today = PressPrimer_Flashcards_Progress::today();
$day        = static function ( $who, $ago, $deck_id, $count ) use ( $wpdb, $days_table, $site_today ) {
	$wpdb->insert( $days_table, [ 'user_id' => $who, 'studied_on' => PressPrimer_Flashcards_Scheduler::add_days( $site_today, -$ago ), 'deck_id' => $deck_id, 'cards_reviewed' => $count ] );
};
$foreign    = $call( 'POST', '/decks', [ 'title' => 'Foreign' ], $stranger )[1]['id'];
$everyone   = PressPrimer_Flashcards_Reports::get_activity( 7 )[6];
$mine       = PressPrimer_Flashcards_Reports::get_activity( 7, $teacher )[6];
$day( $pupil, 0, $report, 5 );
$day( $admin, 0, $report, 2 );
$day( $pupil, 0, $foreign, 9 );
$day( $pupil, 6, $report, 1 );
$day( $pupil, 7, $report, 50 );
$activity = $call( 'GET', '/reports/activity', [ 'days' => 7 ], $teacher )[1];
$check( 'activity has every day', [ 7, PressPrimer_Flashcards_Scheduler::add_days( $site_today, -6 ), $site_today ], [ count( $activity ), $activity[0]['date'], $activity[6]['date'] ] );
$check( 'activity of own decks', [ $mine['cards'] + 7, $mine['learners'] + 2 ], [ $activity[6]['cards'], $activity[6]['learners'] ] );
$check( 'activity edge and quiet days', [ 1, 0 ], [ $activity[0]['cards'], $activity[5]['learners'] ] );
$check( 'administrators see all activity', $everyone['cards'] + 16, $call( 'GET', '/reports/activity', [ 'days' => 7 ], $admin )[1][6]['cards'] );
$check( 'a person counts once across decks', $everyone['learners'] + 2, $call( 'GET', '/reports/activity', [ 'days' => 7 ], $admin )[1][6]['learners'] );
$check( 'other teachers see their own activity', 9, $call( 'GET', '/reports/activity', [ 'days' => 7 ], $stranger )[1][6]['cards'] );
$check( 'learners see no activity', 403, $call( 'GET', '/reports/activity', [], $pupil )[0] );
$check( 'range is limited', [ 7, 730, 90 ], [ count( $call( 'GET', '/reports/activity', [ 'days' => 1 ], $admin )[1] ), count( $call( 'GET', '/reports/activity', [ 'days' => 99999 ], $admin )[1] ), count( $call( 'GET', '/reports/activity', [], $admin )[1] ) ] );
$check( 'two decks on one day count as one day of streak', 1, PressPrimer_Flashcards_Progress::get_streak( $pupil, $site_today ) );
$call( 'DELETE', "/decks/{$foreign}", [], $stranger );
$check( 'activity outlives its deck', $everyone['cards'] + 16, PressPrimer_Flashcards_Reports::get_activity( 7 )[6]['cards'] );

// Copying a deck.
$copy = PressPrimer_Flashcards_Deck::duplicate( PressPrimer_Flashcards_Deck::get( $report ), $stranger );
$check( 'copy', [ 'Report deck (Copy)', 'draft', $stranger, 3 ], [ $copy['title'], $copy['status'], $copy['author_id'], $copy['card_count'] ] );
$check( 'copy has the cards', array_column( PressPrimer_Flashcards_Card::get_by_deck( $report ), 'front' ), array_column( PressPrimer_Flashcards_Card::get_by_deck( $copy['id'] ), 'front' ) );
$check( 'copy shares the cards', array_column( PressPrimer_Flashcards_Card::get_by_deck( $report ), 'id' ), array_column( PressPrimer_Flashcards_Card::get_by_deck( $copy['id'] ), 'id' ) );
$check( 'cards by someone else are read-only', [ false, 404 ], [ $call( 'GET', "/decks/{$copy['id']}", [], $stranger )[1]['cards'][0]['editable'], $call( 'PUT', "/cards/{$made[0]['id']}", [ 'back' => 'Mine' ], $stranger )[0] ] );
$check( 'nor can they be changed through the deck', 404, $call( 'POST', "/decks/{$copy['id']}/cards", [ 'cards' => [ [ 'id' => $made[0]['id'], 'back' => 'Mine' ] ] ], $stranger )[0] );
$call( 'DELETE', "/decks/{$copy['id']}", [], $stranger );
$check( 'deleting the copy keeps the cards', 3, PressPrimer_Flashcards_Deck::get( $report )['card_count'] );

// Cards on their own, in several decks.
$card = $call(
	'POST',
	'/cards',
	[
		'front'       => 'Solve \\( x^2 = 4 \\) <span style="color: red; position: fixed">now</span>',
		'back'        => '\\( x = \\pm 2 \\)',
		'explanation' => 'Both squares are <em>four</em>.<script>x</script>',
		'categories'  => [ 'Math > Algebra', 'Exams' ],
		'tags'        => [ 'roots' ],
	],
	$teacher
)[1];
$check( 'math and explanation are kept', [ true, 0 ], [ false !== strpos( $card['front'], '\\( x^2 = 4 \\)' ), strpos( $card['explanation'], 'Both squares are <em>four</em>.' ) ] );
$check( 'only safe styles are kept', [ true, false ], [ false !== strpos( $card['front'], 'color: red' ), strpos( $card['front'], 'position' ) ] );
$all   = $call( 'GET', '/terms', [], $teacher )[1];
$paths = array_column( $all['categories'], 'path', 'id' );
$check( 'a path makes both levels', [ 'Exams', 'Math', 'Math > Algebra' ], array_values( array_intersect( $paths, [ 'Exams', 'Math', 'Math > Algebra' ] ) ) );
$check( 'the card has the lower one', [ 'Exams', 'Math > Algebra' ], array_values( array_intersect_key( $paths, array_flip( $card['categories'] ) ) ) );
$find    = static function ( $path ) use ( $paths ) {
	return array_search( $path, $paths, true );
};
$library = static function ( $filters, $who ) use ( $call ) {
	return array_column( $call( 'GET', '/cards', $filters, $who )[1]['items'], 'id' );
};
$check( 'a category includes the ones under it', [ $card['id'] ], $library( [ 'category' => $find( 'Math' ) ], $teacher ) );
$check( 'cards without a deck', true, in_array( $card['id'], $library( [ 'deck' => -1, 'per_page' => 100 ], $teacher ), true ) );
$check( 'the library shows only your own cards', [], $library( [ 'search' => 'Solve' ], $stranger ) );
$check( 'administrators see all cards', [ $card['id'] ], $library( [ 'search' => 'Solve' ], $admin ) );
$check( 'learners have no library', [ 403, 403 ], [ $call( 'GET', '/cards', [], $pupil )[0], $call( 'GET', '/terms', [], $pupil )[0] ] );

$second = $call( 'POST', '/decks', [ 'title' => 'Second deck', 'status' => 'published' ], $teacher )[1]['id'];
$added  = $call( 'POST', "/decks/{$second}/cards", [ 'cards' => [ [ 'id' => $card['id'] ], [ 'front' => 'New', 'back' => 'Card' ], [ 'id' => $made[2]['id'], 'back' => 'Changed' ] ] ], $teacher )[1];
$check( 'library cards join a deck in order', [ $card['id'], $made[2]['id'] ], [ $added[0]['id'], $added[2]['id'] ] );
$check( 'the deck keeps that order', array_column( $added, 'id' ), array_column( PressPrimer_Flashcards_Card::get_by_deck( $second ), 'id' ) );
$check( 'a change shows in every deck', 'Changed', PressPrimer_Flashcards_Card::get_by_deck( $report )[2]['back'] );
$check( 'the editor knows the other decks', [ 2, [ 'Report deck', 'Second deck' ] ], [ $added[2]['decks'], array_column( $added[2]['in_decks'], 'title' ) ] );
$check( 'one bad card stops the whole save', [ 400, 3 ], [ $call( 'POST', "/decks/{$second}/cards", [ 'cards' => [ [ 'front' => 'Fine', 'back' => 'Fine' ], [ 'front' => 'No back' ] ] ], $teacher )[0], PressPrimer_Flashcards_Deck::get( $second )['card_count'] ] );

// A full batch, as from a large CSV file, and its order reversed.
$bulk  = $call( 'POST', '/decks', [ 'title' => 'Bulk' ], $teacher )[1]['id'];
$start = $wpdb->num_queries;
$many  = array_column( $call( 'POST', "/decks/{$bulk}/cards", [ 'cards' => array_map( static function ( $number ) { return [ 'front' => "Q{$number}", 'back' => 'A', 'tags' => [ 'bulk', 'more' ] ]; }, range( 1, 500 ) ) ], $teacher )[1], 'id' );
$call( 'PUT', "/decks/{$bulk}/order", [ 'ids' => array_reverse( $many ) ], $teacher );
$used = $wpdb->num_queries - $start;
$check( '500 cards take about one query each, for databases on another server', true, $used < 600 );
$check( '500 cards at once', [ 500, array_reverse( $many ) ], [ count( $many ), array_column( PressPrimer_Flashcards_Card::get_by_deck( $bulk ), 'id' ) ] );
$check( 'their tags are saved too', [ 'bulk', 'more' ], PressPrimer_Flashcards_Card::get( $many[499] )['tags'] );
$undone = PressPrimer_Flashcards_Schema::transaction(
	static function () use ( $bulk, $many ) {
		PressPrimer_Flashcards_Card::detach( $bulk, $many );
		return new WP_Error( 'stop' );
	}
);
$check( 'a failed save undoes everything', [ true, 500 ], [ is_wp_error( $undone ), PressPrimer_Flashcards_Deck::get( $bulk )['card_count'] ] );
$call( 'DELETE', "/decks/{$bulk}", [], $teacher );

// Progress belongs to the card, so it counts in every deck that has it.
$check( 'cards not in the deck cannot be rated through it', 404, $call( 'POST', "/study/decks/{$second}/cards/{$made[0]['id']}/rating", [ 'rating' => 3 ], $pupil )[0] );
$call( 'POST', "/study/decks/{$second}/cards/{$made[2]['id']}/rating", [ 'rating' => 3 ], $pupil );
$seen = static function ( $deck_id ) use ( $call, $pupil ) {
	return array_column( $call( 'GET', "/study/decks/{$deck_id}", [], $pupil )[1]['progress'], 'card_id' );
};
$check( 'progress is shared between decks', [ true, true ], [ in_array( $made[2]['id'], $seen( $second ), true ), in_array( $made[2]['id'], $seen( $report ), true ) ] );
$check( 'learners get the explanation', true, false !== strpos( $call( 'GET', "/study/decks/{$second}", [], $pupil )[1]['cards'][0]['explanation'], 'Both squares' ) );
$check( 'learners do not get categories and tags', [ 'back', 'explanation', 'front', 'id' ], ( static function ( $keys ) { sort( $keys ); return $keys; } )( array_keys( $call( 'GET', "/study/decks/{$second}", [], $pupil )[1]['cards'][0] ) ) );

$call( 'DELETE', "/decks/{$second}/cards", [ 'ids' => [ $card['id'] ] ], $teacher );
$check( 'taken out of the deck, still in the library', [ 2, 200 ], [ PressPrimer_Flashcards_Deck::get( $second )['card_count'], $call( 'GET', "/cards/{$card['id']}", [], $teacher )[0] ] );

// Reports by category and tag.
$call( 'POST', "/decks/{$report}/cards", [ 'cards' => [ [ 'id' => $made[0]['id'], 'categories' => [ 'Exams' ] ], [ 'id' => $made[1]['id'], 'categories' => [ 'Exams' ] ] ] ], $teacher );
$row = $call( 'GET', '/reports/terms', [ 'taxonomy' => 'category', 'search' => 'Exams' ], $teacher )[1];
$check( 'category report', [ 1, 'Exams', 3, 2, 67, 7 ], [ $row['total'], $row['items'][0]['name'], $row['items'][0]['cards'], $row['items'][0]['learners'], $row['items'][0]['mastery'], $row['items'][0]['forgotten'] ] );
$check( 'hardest cards of a category', [ [ 4, 3 ], [ 'Report deck' ] ], ( static function ( $cards ) { return [ array_column( $cards, 'forgotten' ), $cards[0]['decks'] ]; } )( $call( 'GET', "/reports/terms/{$row['items'][0]['id']}/cards", [], $teacher )[1] ) );
$check( 'tag report', 'roots', $call( 'GET', '/reports/terms', [ 'taxonomy' => 'tag', 'search' => 'roots' ], $teacher )[1]['items'][0]['name'] );
$check( 'nobody else’s results', 0, array_sum( array_column( $call( 'GET', '/reports/terms', [ 'taxonomy' => 'category' ], $stranger )[1]['items'], 'learners' ) ) );
$check( 'learners get no term reports', 403, $call( 'GET', '/reports/terms', [], $pupil )[0] );
foreach ( PressPrimer_Flashcards_Reports::TERM_SORTS as $sort ) {
	$check( "terms sorted by {$sort}", 200, $call( 'GET', '/reports/terms', [ 'taxonomy' => 'category', 'orderby' => $sort ], $admin )[0] );
}

// Changing categories.
wp_set_current_user( $teacher );
$math  = PressPrimer_Flashcards_Term::get( $find( 'Math' ) );
$exams = PressPrimer_Flashcards_Term::get( $find( 'Exams' ) );
$check( 'your own category can be edited', true, PressPrimer_Flashcards_Capabilities::can_edit_term( $math ) );
wp_set_current_user( $stranger );
$check( 'someone else’s cannot', false, PressPrimer_Flashcards_Capabilities::can_edit_term( $math ) );
$check( 'a category needs a name', true, is_wp_error( PressPrimer_Flashcards_Term::save( [ 'taxonomy' => 'category', 'name' => ' , ' ] ) ) );
$check( 'names are used once per level', true, is_wp_error( PressPrimer_Flashcards_Term::save( [ 'taxonomy' => 'category', 'name' => 'Exams' ] ) ) );
$check( 'a category cannot go under itself', true, is_wp_error( PressPrimer_Flashcards_Term::save( [ 'id' => $math['id'], 'taxonomy' => 'category', 'name' => 'Math', 'parent_id' => $find( 'Math > Algebra' ) ] ) ) );
PressPrimer_Flashcards_Term::delete( $math['id'] );
$check( 'deleting one moves those under it up', 0, PressPrimer_Flashcards_Term::get( $find( 'Math > Algebra' ) )['parent_id'] );
$check( 'cards keep their other categories', 2, count( PressPrimer_Flashcards_Card::get( $card['id'] )['categories'] ) );

$call( 'DELETE', "/cards/{$made[2]['id']}", [], $teacher );
$check( 'a deleted card leaves every deck', [ 2, 1 ], [ PressPrimer_Flashcards_Deck::get( $report )['card_count'], PressPrimer_Flashcards_Deck::get( $second )['card_count'] ] );
$check( 'and its progress goes', '0', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE card_id = %d', $progress, $made[2]['id'] ) ) );
$call( 'DELETE', "/decks/{$second}", [], $teacher );
$call( 'DELETE', "/decks/{$report}", [], $teacher );

// Status.
$status = $call( 'GET', '/status', [], $admin );
$check( 'status', [ 200, false, 6 ], [ $status[0], $status[1]['missing_tables'], count( $status[1]['sections'] ) ] );
$check( 'status is private', [ 403, 403 ], [ $call( 'GET', '/status', [], $teacher )[0], $call( 'POST', '/status/repair', [], $teacher )[0] ] );

// Setup tour.
$check( 'tour starts at the beginning', 'welcome', $call( 'POST', '/onboarding', [ 'step' => 'nonsense' ], $teacher )[1]['step'] );
$check( 'tour keeps its place', 'cards', $call( 'POST', '/onboarding', [ 'step' => 'cards' ], $teacher )[1]['step'] );
$check( 'learners have no tour', 403, $call( 'POST', '/onboarding', [ 'step' => 'cards' ], $pupil )[0] );

// Email signup. The test site records requests to signup.invalid instead of sending them.
$optin  = static function ( $params, $who ) use ( $call ) {
	return $call( 'POST', '/email-optin', $params + [ 'source' => 'dashboard-card' ], $who );
};
$signup = [ 'decision' => 'opt_in', 'email' => 'someone@example.com' ];
$check( 'only administrators are asked', [ true, false ], [ PressPrimer_Flashcards_Email_Optin::is_eligible( $admin, 'wizard' ), PressPrimer_Flashcards_Email_Optin::is_eligible( $teacher, 'wizard' ) ] );
$check( 'only administrators can sign up', 403, $optin( $signup, $teacher )[0] );
$check( 'bad requests', [ 400, 400, 400 ], [ $optin( [ 'decision' => 'opt_in', 'email' => 'nope' ], $admin )[0], $optin( [ 'email' => 'a@example.com' ], $admin )[0], $optin( [ 'source' => 'x' ] + $signup, $admin )[0] ] );
$optin( [ 'decision' => 'dismiss' ], $admin );
$check( 'closing one form keeps the other', [ false, true ], [ PressPrimer_Flashcards_Email_Optin::is_eligible( $admin, 'dashboard-card' ), PressPrimer_Flashcards_Email_Optin::is_eligible( $admin, 'wizard' ) ] );
$check( 'nothing sent so far', false, get_option( 'tests_signups' ) );
$optin( $signup, $admin );
$optin( [ 'email' => 'second@example.com' ] + $signup, $admin );
$check( 'sent once, with nothing else', [ [ 'https://signup.invalid/', [ 'email' => 'someone@example.com', 'source' => 'dashboard-card' ], false ] ], get_option( 'tests_signups' ) );
$check( 'never asked again', false, PressPrimer_Flashcards_Email_Optin::is_eligible( $admin, 'wizard' ) );
$check( 'the address is not stored', false, strpos( wp_json_encode( get_user_meta( $admin ) ), 'someone@example.com' ) );
$check( 'signup is exported', 'pressprimer-flashcards-signup', end( PressPrimer_Flashcards_Privacy::export( get_userdata( $admin )->user_email )['data'] )['group_id'] );
$off = static function () {
	return '';
};
PressPrimer_Flashcards_Privacy::erase( get_userdata( $admin )->user_email );
$check( 'signup is erased', '', get_user_meta( $admin, PressPrimer_Flashcards_Email_Optin::META_CONSENT, true ) );
add_filter( 'pressprimer_flashcards_email_intake_url', $off );
$check( 'no address, no form', [ false, 400 ], [ PressPrimer_Flashcards_Email_Optin::is_eligible( $pupil, 'wizard' ), $optin( $signup, $admin )[0] ] );
remove_filter( 'pressprimer_flashcards_email_intake_url', $off );
delete_option( 'tests_signups' );

// Milestone email offer and review request.
$prompt = static function ( $who, $screen = 'decks' ) {
	return PressPrimer_Flashcards_Prompts::get( $who, $screen )['type'];
};
$count  = static function ( $cards ) {
	set_transient( PressPrimer_Flashcards_Prompts::COUNT_TRANSIENT, $cards );
};
$optin  = PressPrimer_Flashcards_Email_Optin::class;
$week   = 8 * DAY_IN_SECONDS;
$real   = static function ( $cards, $type ) {
	return 'milestone' === $type ? PressPrimer_Flashcards_Prompts::MILESTONE_CARDS : PressPrimer_Flashcards_Prompts::REVIEW_CARDS;
};
wp_set_current_user( $admin );
foreach ( [ $optin::META_CONSENT, $optin::META_DISMISSALS ] as $key ) {
	delete_user_meta( $admin, $key );
}
update_user_meta( $admin, PressPrimer_Flashcards_Onboarding::META_STEP, 'done' );
$count( 5000 );
$check( 'the test site hides prompts', '', $prompt( $admin ) );
add_filter( 'pressprimer_flashcards_show_engagement_prompts', '__return_true', 20 );
add_filter( 'pressprimer_flashcards_prompt_threshold', $real, 20, 2 );
$count( 99 );
$check( 'nothing before the milestone', '', $prompt( $admin ) );
$count( 100 );
$check( 'not next to the dashboard form, not while writing cards', [ '', '' ], [ $prompt( $admin, 'dashboard' ), $prompt( $admin, 'editor' ) ] );
$count( 5000 );
$check( 'the email offer goes first', 'milestone', $prompt( $admin ) );
$check( 'it stays until closed', 'milestone', $prompt( $admin ) );
update_user_meta( $admin, PressPrimer_Flashcards_Prompts::META_SEEN, time() - $week );
$check( 'after a week the review request takes over', 'review', $prompt( $admin ) );
$check( 'answers are checked', 400, $call( 'POST', '/review-request', [ 'answer' => 'x' ], $admin )[0] );
$check( 'learners cannot answer', 403, $call( 'POST', '/review-request', [ 'answer' => 'review' ], $pupil )[0] );
$call( 'POST', '/review-request', [ 'answer' => 'later' ], $admin );
$check( 'later: the email offer is back', 'milestone', $prompt( $admin ) );
$call( 'POST', '/email-optin', [ 'decision' => 'dismiss', 'source' => 'milestone' ], $admin );
$check( 'closed for good', '', $prompt( $admin ) );
update_option( PressPrimer_Flashcards_Prompts::REVIEW_OPTION, time() - 1 );
$check( 'closing the offer holds the review request', '', $prompt( $admin ) );
update_user_meta( $admin, $optin::META_DISMISSALS, [ 'milestone' => time() - $week ] );
$check( 'the review request returns after 30 days', 'review', $prompt( $admin ) );
$call( 'POST', '/review-request', [ 'answer' => 'dismiss' ], $admin );
$check( 'answered for good', '', $prompt( $admin ) );
delete_option( PressPrimer_Flashcards_Prompts::REVIEW_OPTION );
delete_user_meta( $admin, PressPrimer_Flashcards_Prompts::META_SEEN );
update_user_meta( $admin, $optin::META_DISMISSALS, [ 'dashboard-card' => time() ] );
$count( 200 );
$check( 'not right after closing the dashboard form', '', $prompt( $admin ) );
update_user_meta( $admin, $optin::META_DISMISSALS, [ 'dashboard-card' => time() - $week ] );
update_user_meta( $admin, PressPrimer_Flashcards_Onboarding::META_STEP, 'cards' );
$check( 'not during the tour', '', $prompt( $admin ) );
delete_transient( PressPrimer_Flashcards_Prompts::COUNT_TRANSIENT );
update_user_meta( $admin, PressPrimer_Flashcards_Onboarding::META_STEP, 'done' );
$prompt( $admin );
$check( 'cards are counted', (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM( cards_reviewed ) FROM %i', $days_table ) ), (int) get_transient( PressPrimer_Flashcards_Prompts::COUNT_TRANSIENT ) );
$check( 'the built-in address', 0, strpos( $optin::DEFAULT_INTAKE_URL, 'https://pressprimer.com/?fluentcrm=1&route=contact&hash=' ) );

// Privacy.
$email  = get_userdata( $learner )->user_email;
$export = PressPrimer_Flashcards_Privacy::export( $email );
$check( 'export', [ 7, true ], [ count( $export['data'] ), $export['done'] ] );
$check( 'erase', true, PressPrimer_Flashcards_Privacy::erase( $email )['items_removed'] );
$check( 'nothing left', [], PressPrimer_Flashcards_Progress::get_for_deck( $learner, $id ) );
$rate( $ids[0], 3 );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $learner );
$check( 'deleting a user deletes progress', [], PressPrimer_Flashcards_Progress::get_for_deck( $learner, $id ) );

// Deleting.
$call( 'DELETE', "/cards/{$ids[1]}", [], $teacher );
$check( 'card deleted', 2, PressPrimer_Flashcards_Deck::get( $id )['card_count'] );
$check( 'deck deleted', 200, $call( 'DELETE', "/decks/{$id}", [], $teacher )[0] );
$check( 'its cards are still in the library', [ 0, 200, 404 ], [ count( PressPrimer_Flashcards_Card::get_by_deck( $id ) ), $call( 'GET', "/cards/{$ids[0]}", [], $teacher )[0], $call( 'GET', "/cards/{$ids[1]}", [], $teacher )[0] ] );

// The Status tab finds and creates a missing table.
$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', PressPrimer_Flashcards_Schema::table( 'study_days' ) ) );
$check( 'missing table noticed', true, $call( 'GET', '/status', [], $admin )[1]['missing_tables'] );
$check( 'missing table created', false, $call( 'POST', '/status/repair', [], $admin )[1]['missing_tables'] );

// A dropped table comes back once the daily check runs.
$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', PressPrimer_Flashcards_Schema::table( 'cards' ) ) );
delete_transient( PressPrimer_Flashcards_Migrator::HEAD_VERIFIED_TRANSIENT );
PressPrimer_Flashcards_Migrator::maybe_migrate();
$check( 'dropped table healed', PressPrimer_Flashcards_Schema::table( 'cards' ), $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', PressPrimer_Flashcards_Schema::table( 'cards' ) ) ) );
$check( 'no database errors', '', $wpdb->last_error );

echo PHP_VERSION . ": {$checks} checks, {$failures} failed\n";
exit( $failures ? 1 : 0 );

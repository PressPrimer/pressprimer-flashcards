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

// Tutor LMS takes an "id" in any plugin's request for one of its courses, and
// refuses it. So a deck or card with the same number could not be studied.
$routes = array_filter(
	array_keys( rest_get_server()->get_routes() ),
	static function ( $route ) {
		return 0 === strpos( $route, '/pressprimer-flashcards/' );
	}
);
$check( 'no route has an id parameter', [], array_values( preg_grep( '/<id>/', $routes ) ) );
$check( 'there are routes', true, count( $routes ) > 20 );

// Spaced practice, unless a test says otherwise.
update_option( 'pressprimer_flashcards_study_mode', 'spaced' );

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
$wpdb->update( PressPrimer_Flashcards_Schema::table( 'progress' ), [ 'interval_days' => 21, 'mastered' => 1 ], [ 'user_id' => $learner, 'card_id' => $ids[0] ] );
foreach ( [ -1, -2, -4 ] as $offset ) {
	$wpdb->insert( PressPrimer_Flashcards_Schema::table( 'study_days' ), [ 'user_id' => $learner, 'studied_on' => PressPrimer_Flashcards_Scheduler::add_days( $today, $offset ), 'cards_reviewed' => 1 ] );
}
$summary = $call( 'GET', '/study/summary', [ 'timezone' => $zone ], $learner )[1];
$check( 'summary', [ 'seen' => 2, 'due' => 1, 'mastered' => 1, 'id' => $id, 'title' => 'Capitals', 'cards' => 3, 'mode' => 'spaced' ], $summary['decks'][0] );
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
$list = do_shortcode( "[pressprimer_flashcards_my_decks decks='999999,{$id}, {$id}']" );
$check( 'chosen decks, once each and only real ones', 1, preg_match_all( '/&quot;id&quot;:(\d+)/', $list, $listed ) );
$check( 'the chosen deck', [ (string) $id ], $listed[1] );
$check( 'chosen decks in the block', true, false !== strpos( do_blocks( "<!-- wp:pressprimer-flashcards/my-decks {\"decks\":[{$id}]} /-->" ), $list ) );
// The order of attributes may change, but nothing may go missing.
$kept = wp_kses( $list, PressPrimer_Flashcards_Frontend::ALLOWED_HTML );
$check( 'the container survives wp_kses', [ strlen( $list ), '</p></div>' ], [ strlen( $kept ), substr( $kept, -10 ) ] );
$check( 'no chosen deck is published', '', do_shortcode( '[pressprimer_flashcards_my_decks decks="999999"]' ) );
$check( 'nothing chosen', true, false !== strpos( do_shortcode( '[pressprimer_flashcards_my_decks]' ), 'data-decks="[]"' ) );
$check( 'missing deck shows guests nothing', '', do_shortcode( '[pressprimer_flashcards_deck id="999999"]' ) );
$check( 'block matches shortcode', true, false !== strpos( do_blocks( "<!-- wp:pressprimer-flashcards/deck {\"deckId\":{$id},\"theme\":\"bold\"} /-->" ), do_shortcode( "[pressprimer_flashcards_deck id='{$id}' theme='bold']" ) ) );

// Settings.
$no_labels = [ 'missed' => '', 'got' => '', 'again' => '', 'hard' => '', 'good' => '', 'easy' => '' ];
$check( 'teacher cannot read settings', 403, $call( 'GET', '/settings', [], $teacher )[0] );
$check( 'teacher cannot save settings', 403, $call( 'POST', '/settings', [ 'new_cards_per_session' => 5 ], $teacher )[0] );
$check( 'settings cleaned', [ 'default_theme' => 'clean', 'accent' => '', 'font' => '', 'font_size' => 0, 'celebration' => 'confetti', 'study_mode' => 'cards', 'button_labels' => [ 'missed' => 'No', 'got' => '' ] + $no_labels, 'new_cards_per_session' => 200, 'ai_provider' => 'openai', 'ai_model_openai' => '', 'ai_model_anthropic' => '', 'ai_user_limit_enabled' => false, 'ai_user_limit' => 1, 'remove_data_on_uninstall' => false ], $call( 'POST', '/settings', [ 'default_theme' => 'nope', 'accent' => 'red;x', 'font' => 'Comic', 'font_size' => 99, 'celebration' => 'x', 'study_mode' => 'x', 'button_labels' => [ 'missed' => ' <b>No</b> ', 'got' => [ 1 ], 'junk' => 'x' ], 'new_cards_per_session' => 9999, 'remove_data_on_uninstall' => 'false', 'ai_provider' => 'x', 'ai_model_openai' => '<b>', 'ai_user_limit' => 0, 'junk' => 1 ], $admin )[1] );
update_option( 'pressprimer_flashcards_study_mode', 'spaced' );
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
	$wpdb->insert( $progress, [ 'user_id' => $who, 'card_id' => $made[ $card ]['id'], 'ease' => 2.5, 'interval_days' => $interval, 'mastered' => (int) ( $interval >= 21 ), 'repetitions' => 1, 'lapses' => $lapses, 'due_on' => '2027-01-01', 'reviewed_at' => '2026-12-01 00:00:00' ] );
};
$others = PressPrimer_Flashcards_Reports::get_totals( $teacher );
$study( $pupil, 0, 21, 2 );
$study( $pupil, 1, 20, 4 );
$study( $admin, 0, 90, 1 );
$row = $call( 'GET', '/reports/decks', [ 'search' => 'Report deck' ], $teacher )[1];
$check( 'deck report', [ 'id' => $report, 'title' => 'Report deck', 'status' => 'published', 'mode' => 'spaced', 'cards' => 3, 'learners' => 2, 'mastery' => 33, 'forgotten' => 7 ], $row['items'][0] );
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

// Right or wrong, and no answers at all.
$simple = $call( 'POST', '/decks', [ 'title' => 'Simple', 'status' => 'published', 'study_mode' => 'check' ], $teacher )[1];
$check( 'study mode saved', 'check', $simple['study_mode'] );
$check( 'unknown study mode becomes the site default', '', $call( 'PUT', "/decks/{$simple['id']}", [ 'study_mode' => 'x' ], $teacher )[1]['study_mode'] );
$check( 'the site default is used', 'spaced', $call( 'GET', "/study/decks/{$simple['id']}" )[1]['study_mode'] );
$call( 'PUT', "/decks/{$simple['id']}", [ 'study_mode' => 'check' ], $teacher );
$cards  = array_column( $call( 'POST', "/decks/{$simple['id']}/cards", [ 'cards' => [ [ 'front' => 'S1', 'back' => '1' ], [ 'front' => 'S2', 'back' => '2' ] ] ], $teacher )[1], 'id' );
$solver = $user( 'subscriber' );
$answer = static function ( $card, $right ) use ( $call, $solver, $simple ) {
	return $call( 'POST', "/study/decks/{$simple['id']}/cards/{$card}/answer", [ 'right' => $right ], $solver );
};
$result = static function () use ( $call, $teacher, $simple ) {
	$item = $call( 'GET', '/reports/decks', [ 'search' => 'Simple' ], $teacher )[1]['items'][0];
	return [ $item['mode'], $item['learners'], $item['mastery'], $item['forgotten'] ];
};
$check( 'guest answers are not saved', 401, $call( 'POST', "/study/decks/{$simple['id']}/cards/{$cards[0]}/answer", [ 'right' => true ] )[0] );
$check( 'an answer is needed', 400, $call( 'POST', "/study/decks/{$simple['id']}/cards/{$cards[0]}/answer", [], $solver )[0] );
$check( 'a card of another deck', 404, $answer( $ids[0], true )[0] );
$right = $answer( $cards[0], true )[1];
$check( 'right', [ true, 0 ], [ $right['mastered'], $right['lapses'] ] );
$check( 'wrong, the first time too', [ false, 1 ], [ $answer( $cards[1], 'false' )[1]['mastered'], PressPrimer_Flashcards_Progress::get_for_card( $solver, $cards[1] )['lapses'] ] );
$check( 'half known, one missed', [ 'check', 1, 50, 1 ], $result() );
$due = PressPrimer_Flashcards_Progress::get_for_card( $solver, $cards[0] )['due_on'];
$answer( $cards[0], true );
$check( 'the same day again moves nothing', $due, PressPrimer_Flashcards_Progress::get_for_card( $solver, $cards[0] )['due_on'] );
$answer( $cards[0], false );
$check( 'wrong counts at any time', [ 'check', 1, 0, 2 ], $result() );
$with = PressPrimer_Flashcards_Reports::get_totals( $teacher )['mastery'];
$call( 'PUT', "/decks/{$simple['id']}", [ 'study_mode' => 'cards' ], $teacher );
$check( 'cards without answers do not lower the average', true, PressPrimer_Flashcards_Reports::get_totals( $teacher )['mastery'] > $with );
$looker = $user( 'subscriber' );
$check( 'guest views are not saved', 401, $call( 'POST', "/study/decks/{$simple['id']}/viewed" )[0] );
$check( 'viewed', 200, $call( 'POST', "/study/decks/{$simple['id']}/viewed", [], $looker )[0] );
$check( 'counted as cards studied', 2, PressPrimer_Flashcards_Progress::get_reviewed( $looker, $simple['id'], PressPrimer_Flashcards_Progress::today() ) );
$check( 'in My Decks without any answer', [ [ 'seen' => 0, 'due' => 0, 'mastered' => 0, 'id' => $simple['id'], 'title' => 'Simple', 'cards' => 2, 'mode' => 'cards' ] ], $call( 'GET', '/study/summary', [], $looker )[1]['decks'] );
$call( 'DELETE', "/decks/{$simple['id']}", [], $teacher );

// Order, sides and the text of the answer buttons.
$own = $call( 'POST', '/decks', [ 'title' => 'Own', 'status' => 'published' ], $teacher )[1];
$check( 'usual order and sides', [ false, false, $no_labels ], [ $own['shuffle'], $own['swap_sides'], $own['button_labels'] ] );
$own = $call( 'PUT', "/decks/{$own['id']}", [ 'shuffle' => true, 'swap_sides' => 'true', 'button_labels' => [ 'again' => 'Не "знаю"', 'easy' => str_repeat( 'é', 30 ), 'junk' => 'x', 'hard' => [] ] ], $teacher )[1];
$check( 'own order and sides', [ true, true ], [ $own['shuffle'], $own['swap_sides'] ] );
$check( 'own button texts', [ 'again' => 'Не "знаю"', 'easy' => str_repeat( 'é', 20 ) ], array_filter( $own['button_labels'] ) );
$call( 'POST', '/settings', [ 'button_labels' => [ 'again' => 'Nope', 'got' => 'Knew it' ] ], $admin );
$study = $call( 'GET', "/study/decks/{$own['id']}" )[1];
$check( 'the deck’s text goes before the site’s', [ '', 'Knew it', 'Не "знаю"' ], [ $study['labels']['missed'], $study['labels']['got'], $study['labels']['again'] ] );
$check( 'learners get order and sides', [ true, true ], [ $study['shuffle'], $study['swap_sides'] ] );
$copy = PressPrimer_Flashcards_Deck::duplicate( $own, $teacher );
$check( 'a copy keeps them', [ $own['button_labels'], true, true ], [ $copy['button_labels'], $copy['shuffle'], $copy['swap_sides'] ] );
$own = $call( 'PUT', "/decks/{$own['id']}", [ 'shuffle' => false, 'button_labels' => $no_labels ], $teacher )[1];
$check( 'and back', [ false, true, $no_labels ], [ $own['shuffle'], $own['swap_sides'], $own['button_labels'] ] );
$call( 'POST', '/settings', [ 'button_labels' => [] ], $admin );
$call( 'DELETE', "/decks/{$own['id']}", [], $teacher );
$call( 'DELETE', "/decks/{$copy['id']}", [], $teacher );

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
$check( 'status', [ 200, false, 7 ], [ $status[0], $status[1]['missing_tables'], count( $status[1]['sections'] ) ] );
$check( 'status is private', [ 403, 403 ], [ $call( 'GET', '/status', [], $teacher )[0], $call( 'POST', '/status/repair', [], $teacher )[0] ] );

// Setup tour.
$check( 'tour starts at the beginning', 'welcome', $call( 'POST', '/onboarding', [ 'step' => 'nonsense' ], $teacher )[1]['step'] );
$check( 'tour keeps its place', 'cards', $call( 'POST', '/onboarding', [ 'step' => 'cards' ], $teacher )[1]['step'] );
$check( 'learners have no tour', 403, $call( 'POST', '/onboarding', [ 'step' => 'cards' ], $pupil )[0] );

// To the tour after the first activation, once and only for that user.
wp_set_current_user( $admin );
$plan = static function () use ( $admin ) {
	set_transient( PressPrimer_Flashcards_Onboarding::REDIRECT, $admin, 60 );
};
PressPrimer_Flashcards_Activator::activate();
$check( 'no redirect after activating from the command line', '', PressPrimer_Flashcards_Onboarding::take_redirect() );
$plan();
wp_set_current_user( $teacher );
$check( 'nor for someone else', '', PressPrimer_Flashcards_Onboarding::take_redirect() );
wp_set_current_user( $admin );
$check( 'to the dashboard, once', [ admin_url( 'admin.php?page=pressprimer-flashcards' ), '' ], [ PressPrimer_Flashcards_Onboarding::take_redirect(), PressPrimer_Flashcards_Onboarding::take_redirect() ] );
$plan();
$_GET['activate-multi'] = 'true';
$check( 'not after activating several plugins', '', PressPrimer_Flashcards_Onboarding::take_redirect() );
unset( $_GET['activate-multi'] );
$check( 'and not later either', '', PressPrimer_Flashcards_Onboarding::take_redirect() );
$check( 'animation at the end', [ 'balloons', 'balloons' ], [ $call( 'POST', '/settings', [ 'celebration' => 'balloons' ], $admin )[1]['celebration'], PressPrimer_Flashcards_Frontend::get_script_config()['celebration'] ] );
$call( 'POST', '/settings', [ 'celebration' => 'confetti' ], $admin );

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

// AI: keys. The test site answers for both companies.
$ai    = 'PressPrimer_Flashcards_AI';
$usage = 'PressPrimer_Flashcards_AI_Usage';
$key   = 'sk-tests-0123456789abcdef-last';
$send  = static function ( $params = [], $by = 0 ) use ( $call, &$teacher ) {
	$GLOBALS['tests_ai_sent'] = [];
	return $call( 'POST', '/ai/draft', $params + [ 'source' => 'text', 'content' => 'Plants make sugar.', 'count' => 4, 'explanations' => true ], $by ? $by : $teacher );
};
$sent  = static function () {
	list( $url, $args ) = end( $GLOBALS['tests_ai_sent'] );
	return [ $url, $args['headers'], json_decode( (string) $args['body'], true ) ];
};
$check( 'only settings managers see AI settings', [ 403, 403, 403, 403, 200 ], [ $call( 'GET', '/ai', [], $teacher )[0], $call( 'POST', '/ai/key', [ 'provider' => 'openai', 'key' => $key ], $teacher )[0], $call( 'DELETE', '/ai/key', [ 'provider' => 'openai' ], $teacher )[0], $call( 'GET', '/ai/models', [ 'provider' => 'openai' ], $teacher )[0], $call( 'GET', '/ai', [], $admin )[0] ] );
$check( 'learners and guests cannot draft', [ 403, 401 ], [ $send( [], $learner )[0], $call( 'POST', '/ai/draft' )[0] ] );
$check( 'no key, for an author', [ 503, 'AI isn’t available right now. Ask your site administrator.' ], [ $send()[0], $send()[1]['message'] ] );
$check( 'no key, for an administrator', 'Add an API key in Settings, under Integrations.', $send( [], $admin )[1]['message'] );
$check( 'nothing was sent or counted', [ [], 0, 0 ], [ $GLOBALS['tests_ai_sent'], $usage::get_month( $teacher ), $usage::get_hour() ] );
$check( 'a wrong key is not saved', [ 400, 'OpenAI does not accept this API key.', '' ], [ $call( 'POST', '/ai/key', [ 'provider' => 'openai', 'key' => 'sk-wrong-key' ], $admin )[0], $call( 'POST', '/ai/key', [ 'provider' => 'openai', 'key' => 'sk-wrong-key' ], $admin )[1]['message'], $ai::get_key( 'openai' ) ] );
$check( 'a key with a line break is refused', 400, $call( 'POST', '/ai/key', [ 'provider' => 'openai', 'key' => "sk-tests-1\r\nX: y" ], $admin )[0] );
$check( 'an unknown provider is refused', 400, $call( 'POST', '/ai/key', [ 'provider' => 'x', 'key' => $key ], $admin )[0] );
list( $status, $state ) = $call( 'POST', '/ai/key', [ 'provider' => 'openai', 'key' => " $key " ], $admin );
$check( 'key saved and masked', [ 200, 'sk-test...last', '' ], [ $status, $state['providers'][0]['key'], $state['problem'] ] );
$stored = get_option( 'pressprimer_flashcards_ai_key_openai' );
$check( 'key encrypted and readable', [ $key, false, false ], [ $ai::get_key( 'openai' ), strpos( $stored . base64_decode( $stored ), 'tests-0123' ), array_key_exists( 'pressprimer_flashcards_ai_key_openai', wp_load_alloptions() ) ] );
$everything = wp_json_encode( [ $call( 'GET', '/settings', [], $admin ), $call( 'GET', '/status', [], $admin ), $call( 'GET', '/ai', [], $admin ) ] );
$check( 'key never leaves the server', false, strpos( $everything, 'tests-0123' ) );
$check( 'models that can draft', [ 'gpt-6.2-sol', 'gpt-6-luna' ], array_column( $call( 'GET', '/ai/models', [ 'provider' => 'openai' ], $admin )[1], 'id' ) );

// AI: drafting with OpenAI.
$before = PressPrimer_Flashcards_Card::query( [] )['total'];
list( $status, $drafted ) = $send( [ 'known' => [ 'where in a plant cell  does photosynthesis happen?', [ 'x' ] ], 'notes' => 'Short ones' ] );
list( $url, $headers, $body ) = $sent();
$check( 'drafted, without the one the deck has', [ 200, 3 ], [ $status, count( $drafted['cards'] ) ] );
$check( 'math and tags stay as written', [ '\\(6CO_2 + 6H_2O \\rightarrow C_6H_{12}O_6 + 6O_2\\)', '&lt;strong&gt;' ], [ $drafted['cards'][1]['back'], $drafted['cards'][2]['back'] ] );
$check( 'nothing is saved', $before, PressPrimer_Flashcards_Card::query( [] )['total'] );
$check( 'only cards received are counted', [ 3, 1 ], [ $usage::get_month( $teacher ), $usage::get_hour() ] );
$check( 'OpenAI request', [ 'https://api.openai.com/v1/responses', "Bearer $key", 'gpt-6.2-sol', false, 'low', true ], [ $url, $headers['Authorization'], $body['model'], $body['store'], $body['reasoning']['effort'], $body['text']['format']['strict'] ] );
$check( 'the prompt has the text, notes and count', [ true, true, true ], [ false !== strpos( $body['input'], 'Plants make sugar.' ), false !== strpos( $body['input'], 'Short ones' ), false !== strpos( $body['input'], 'Write 4 flashcards' ) ] );
$send( [ 'explanations' => false, 'count' => 900 ] );
$check( 'no explanations, and 50 at most', [ [ 'front', 'back' ], true ], [ $sent()[2]['text']['format']['schema']['properties']['cards']['items']['required'], false !== strpos( $sent()[2]['input'], 'Write 50 flashcards' ) ] );
$check( 'empty or endless text refused', [ 400, 400, 400 ], [ $send( [ 'content' => ' ' ] )[0], $send( [ 'content' => str_repeat( 'a', 100001 ) ] )[0], $send( [ 'source' => 'topic', 'content' => str_repeat( 'a', 501 ) ] )[0] ] );

// AI: what can go wrong. Authors never read about keys, accounts or models.
$used  = $usage::get_month( $teacher );
$away  = 'AI isn’t available right now. Ask your site administrator.';
$cases = [
	'key'          => [ [ 401, [ 'error' => [ 'message' => 'Incorrect API key provided: sk-secret' ] ] ], $away ],
	'billing'      => [ [ 429, [ 'error' => [ 'type' => 'insufficient_quota', 'code' => 'insufficient_quota' ] ] ], $away ],
	'model'        => [ [ 400, [ 'error' => [ 'code' => 'model_not_found' ] ] ], $away ],
	'other'        => [ [ 403, [ 'error' => [ 'message' => 'Project proj_1 not allowed' ] ] ], $away ],
	'unreachable'  => [ new WP_Error( 'http_request_failed', 'cURL error 6: Could not resolve host' ), $away ],
	'busy'         => [ [ 429, [ 'error' => [ 'type' => 'rate_limit' ] ] ], 'The AI service is busy. Wait a moment and try again.' ],
	'overloaded'   => [ [ 529, 'not JSON' ], 'The AI service has a problem right now. Try again in a few minutes.' ],
	'slow'         => [ new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ), 'The AI took too long to answer. Try fewer cards or a shorter text.' ],
	'cut off'      => [ [ 200, [ 'status' => 'incomplete', 'incomplete_details' => [ 'reason' => 'max_output_tokens' ] ] ], 'That is too much for one request. Try fewer cards or a shorter text.' ],
	'filtered'     => [ [ 200, [ 'status' => 'incomplete', 'incomplete_details' => [ 'reason' => 'content_filter' ] ] ], 'The AI declined to write cards about this. Try other text or another topic.' ],
	'refused'      => [ [ 200, [ 'status' => 'completed', 'output' => [ [ 'type' => 'message', 'content' => [ [ 'type' => 'refusal', 'refusal' => 'No' ] ] ] ] ] ], 'The AI declined to write cards about this. Try other text or another topic.' ],
	'not cards'    => [ [ 200, [ 'status' => 'completed', 'output' => [ [ 'type' => 'message', 'content' => [ [ 'type' => 'output_text', 'text' => '{"cards":[{"front":"A"},7,{"front":["x"],"back":"B"}]}' ] ] ] ] ] ], 'The AI’s answer had no usable cards. Try again.' ],
	'strange body' => [ [ 200, '[]' ], 'The AI’s answer had no usable cards. Try again.' ],
];
foreach ( $cases as $label => list( $answer, $message ) ) {
	$GLOBALS['tests_ai'] = $answer;
	$check( "AI problem: $label", $message, $send()[1]['message'] ?? null );
	$check( "tries: $label", in_array( $label, [ 'unreachable', 'overloaded' ], true ) ? 3 : 1, count( $GLOBALS['tests_ai_sent'] ) );
}
$GLOBALS['tests_ai'] = $cases['billing'][0];
$check( 'administrators read the reason', 'Your OpenAI account is out of credit or has a billing problem.', $send( [], $admin )[1]['message'] );
$GLOBALS['tests_ai'] = $cases['busy'][0];
$check( 'a key is kept when the provider is only busy', [ 200, 'The AI service is busy. Wait a moment and try again.' ], [ $call( 'POST', '/ai/key', [ 'provider' => 'openai', 'key' => $key ], $admin )[0], $call( 'POST', '/ai/key', [ 'provider' => 'openai', 'key' => $key ], $admin )[1]['problem'] ] );
unset( $GLOBALS['tests_ai'] );
$GLOBALS['tests_ai_down'] = 2;
$check( 'works on the third try', [ 200, 3, 300 ], [ $send( [], $admin )[0], count( $GLOBALS['tests_ai_sent'] ), end( $GLOBALS['tests_ai_sent'] )[1]['timeout'] ] );
$check( 'failures cost no cards', $used, $usage::get_month( $teacher ) );

// AI: drafting with Anthropic.
$call( 'POST', '/ai/key', [ 'provider' => 'anthropic', 'key' => 'sk-ant-tests-0123456789' ], $admin );
$check( 'adding a key switches to it', 'anthropic', $call( 'GET', '/settings', [], $admin )[1]['ai_provider'] );
$check( 'models without structured answers are left out', [ [ 'id' => 'claude-sonnet-5-6', 'label' => 'Claude Sonnet 5.6' ] ], $call( 'GET', '/ai/models', [ 'provider' => 'anthropic' ], $admin )[1] );
$check( 'drafted with Anthropic', 4, count( $send( [ 'source' => 'topic', 'content' => 'Plants' ] )[1]['cards'] ) );
list( $url, $headers, $body ) = $sent();
$check( 'Anthropic request', [ 'https://api.anthropic.com/v1/messages', 'sk-ant-tests-0123456789', '2026-10-21', 'server-side-fallback-2026-07-01', 'claude-sonnet-5-6', 'low', 'default', false ], [ $url, $headers['x-api-key'], $headers['anthropic-version'], $headers['anthropic-beta'], $body['model'], $body['output_config']['effort'], $body['fallbacks'], isset( $body['temperature'] ) ] );
PressPrimer_Flashcards_Settings::update( [ 'ai_model_anthropic' => 'claude-haiku-4-5' ] );
$send();
$check( 'an older model gets no newer settings', [ 'claude-haiku-4-5', false, false, false ], [ $sent()[2]['model'], isset( $sent()[2]['output_config']['effort'] ), isset( $sent()[2]['fallbacks'] ), isset( $sent()[1]['anthropic-beta'] ) ] );
foreach ( [
	'refusal'                   => 'The AI declined to write cards about this. Try other text or another topic.',
	'max_tokens'                => 'That is too much for one request. Try fewer cards or a shorter text.',
	'schema_enforcement_failed' => 'The AI’s answer had no usable cards. Try again.',
] as $reason => $message ) {
	$GLOBALS['tests_ai'] = [ 200, [ 'stop_reason' => $reason, 'content' => [ [ 'type' => 'text', 'text' => '{"cards":[{"front":"A","back":"B"}]}' ] ] ] ];
	$check( "Anthropic stops: $reason", $message, $send()[1]['message'] ?? null );
}
unset( $GLOBALS['tests_ai'] );

// AI: WordPress's own client, from WordPress 7.0. The site's connector is a
// stand-in, switched on by an option before this process started.
$has_client = function_exists( 'wp_ai_client_prompt' );
$find       = static function () use ( $call, $admin ) {
	return array_column( $call( 'GET', '/ai', [], $admin )[1]['providers'], null, 'id' );
};
$check( 'offered only where WordPress has it', $has_client, isset( $find()['wordpress'] ) );
$check( 'keys still work on every version', [ true, true ], [ $find()['openai']['uses_key'], $find()['anthropic']['uses_key'] ] );
$check( 'it takes no key', [ 400, 400 ], [ $call( 'POST', '/ai/key', [ 'provider' => 'wordpress', 'key' => $key ], $admin )[0], $call( 'GET', '/ai/models', [ 'provider' => 'wordpress' ], $admin )[0] ] );
$call( 'POST', '/settings', [ 'ai_provider' => 'wordpress' ], $admin );
$check( 'it can be chosen', 'wordpress', PressPrimer_Flashcards_Settings::get( 'ai_provider' ) );
$check( 'the status page works with it', 200, $call( 'GET', '/status', [], $admin )[0] );
if ( $has_client ) {
	$check( 'connected', [ true, true ], [ $find()['wordpress']['connected'], $ai::is_ready() ] );
	$GLOBALS['tests_ai_sent'] = [];
	$ai::is_ready();
	$check( 'looking sends nothing', [], $GLOBALS['tests_ai_sent'] );
	$check( 'drafted through WordPress', [ 200, 4 ], [ ( $answer = $send() )[0], count( $answer[1]['cards'] ?? [] ) ] );
	list( $url, $headers, $body ) = $sent();
	$check( 'request through WordPress', [ 'https://ai.tests.invalid/v1/chat/completions', 'tests-model', 16000, true, 300 ], [ $url, $body['model'], $body['max_tokens'], false !== strpos( wp_json_encode( $body['messages'] ), 'Plants make sugar.' ), (int) end( $GLOBALS['tests_ai_sent'] )[1]['timeout'] ] );
	$used = $usage::get_month( $teacher );
	$stop = static function ( $reason, $text = '{"cards":[{"front":"A","back":"B"}]}' ) {
		return [ 200, [ 'choices' => [ [ 'finish_reason' => $reason, 'message' => [ 'role' => 'assistant', 'content' => $text ] ] ] ] ];
	};
	foreach ( [
		'refused key' => [ [ 401, [ 'error' => [ 'message' => 'Bad key' ] ] ], $away, 1 ],
		'unreachable' => [ new WP_Error( 'http_request_failed', 'cURL error 6: Could not resolve host' ), $away, 3 ],
		'slow'        => [ new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ), $cases['slow'][1], 1 ],
		'busy'        => [ [ 429, [ 'error' => [ 'message' => 'Slow down' ] ] ], $cases['busy'][1], 1 ],
		'overloaded'  => [ [ 503, '' ], $cases['overloaded'][1], 3 ],
		'cut off'     => [ $stop( 'length' ), $cases['cut off'][1], 1 ],
		'filtered'    => [ $stop( 'content_filter' ), $cases['filtered'][1], 1 ],
		'not cards'   => [ $stop( 'stop', 'Hello' ), $cases['not cards'][1], 1 ],
	] as $label => list( $answer, $message, $tries ) ) {
		$GLOBALS['tests_ai'] = $answer;
		$check( "WordPress AI problem: $label", [ $message, $tries ], [ $send()[1]['message'] ?? null, count( $GLOBALS['tests_ai_sent'] ) ] );
	}
	unset( $GLOBALS['tests_ai'] );
	$check( 'those cost no cards either', $used, $usage::get_month( $teacher ) );
	add_filter( 'wp_supports_ai', '__return_false' );
	$check( 'AI turned off for the site', [ false, 503 ], [ $ai::is_ready(), $send()[0] ] );
	remove_filter( 'wp_supports_ai', '__return_false' );
} else {
	$check( 'not ready without the client', [ false, 503, [] ], [ $ai::is_ready(), $send()[0], $GLOBALS['tests_ai_sent'] ] );
}
$call( 'POST', '/settings', [ 'ai_provider' => 'openai' ], $admin );

// AI: limits.
$used = $usage::get_month( $teacher );
$call( 'POST', '/settings', [ 'ai_user_limit_enabled' => true, 'ai_user_limit' => $used + 3, 'ai_provider' => 'nobody' ], $admin );
$check( 'an unknown provider falls back to the default', 'openai', PressPrimer_Flashcards_Settings::get( 'ai_provider' ) );
$check( 'more than is left', [ 429, true ], [ $send()[0], 0 === strpos( $send()[1]['message'], 'You can draft 3 more cards this month. Your limit resets on ' ) ] );
$check( 'the rest', [ 200, 0 ], [ $send( [ 'count' => 3 ] )[0], $usage::get_allowance( $teacher )['left'] ] );
$check( 'nothing left', 0, strpos( $send( [ 'count' => 1 ] )[1]['message'], 'You have used all your AI cards for this month.' ) );
$check( 'administrators have no limit', [ null, 200 ], [ $usage::get_allowance( $admin ), $send( [], $admin )[0] ] );
$check( 'the report', [ $teacher, $used + 3 ], [ $usage::get_report()[0]['id'], $usage::get_report()[0]['cards'] ] );
update_user_meta( $teacher, $usage::META, [ 'month' => '2020-01', 'cards' => 999 ] );
$check( 'a new month starts at none', [ 0, $used + 3 ], [ $usage::get_month( $teacher ), $usage::get_allowance( $teacher )['left'] ] );
set_transient( 'pressprimer_flashcards_ai_hour_' . gmdate( 'YmdH' ), $usage::PER_HOUR, HOUR_IN_SECONDS );
$check( 'hourly limit, administrators too', [ 429, 0 ], [ $send( [], $admin )[0], count( $GLOBALS['tests_ai_sent'] ) ] );
update_option( 'pressprimer_flashcards_ai_key_openai', base64_encode( str_repeat( 'x', 60 ) ) );
$state = $call( 'GET', '/ai', [], $admin )[1]['providers'][0];
$check( 'an unreadable key is reported', [ '', true ], [ $state['key'], $state['lost'] ] );
$state = $call( 'DELETE', '/ai/key', [ 'provider' => 'openai' ], $admin )[1]['providers'][0];
$check( 'key removed', [ '', false, false ], [ $state['key'], $state['lost'], get_option( 'pressprimer_flashcards_ai_key_openai' ) ] );

// Decks in LMS lessons, with a stand-in for the LMS plugin.
// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
class Tests_LMS extends PressPrimer_Flashcards_LMS {
	public $enrolled = [];
	public $complete = [];
	public $refuses  = false;

	public function is_active() {
		return true;
	}
	public function get_post_types() {
		return [ 'post' ];
	}
	public function add_hooks() {}
	public function get_course_ids( $lesson_id ) {
		return [ 7, 8 ];
	}
	public function is_enrolled( $user_id, $course_id ) {
		return in_array( [ $user_id, $course_id ], $this->enrolled, true );
	}
	public function is_complete( $user_id, $lesson_id, $course_id ) {
		return in_array( [ $user_id, $lesson_id, $course_id ], $this->complete, true );
	}
	public function complete( $user_id, $lesson_id, $course_id ) {
		if ( ! $this->refuses && ! PressPrimer_Flashcards_Lessons::is_blocked( $this, $lesson_id, $user_id ) ) {
			$this->complete[] = [ $user_id, $lesson_id, $course_id ];
		}
	}
}

$lessons   = 'PressPrimer_Flashcards_Lessons';
$lms       = new Tests_LMS();
$stand_in  = static function () use ( $lms ) {
	return [ $lms ];
};
$student   = $user( 'subscriber' );
$studying  = $call( 'POST', '/decks', [ 'title' => 'Lesson deck', 'status' => 'published' ], $teacher )[1]['id'];
$to_rate   = array_column( $call( 'POST', "/decks/{$studying}/cards", [ 'cards' => [ [ 'front' => 'A', 'back' => '1' ], [ 'front' => 'B', 'back' => '2' ] ] ], $teacher )[1], 'id' );
$new_lesson = static function ( $completion ) use ( $studying, $lessons, $teacher ) {
	wp_set_current_user( $teacher );
	$lesson = wp_insert_post( [ 'post_title' => "Lesson $completion", 'post_status' => 'publish', 'post_author' => $teacher ] );
	$lessons::save( $lesson, $studying, $completion );
	return $lesson;
};
$state     = static function ( $lesson, $course = 0 ) use ( $call, $studying, $student ) {
	return $call( 'GET', "/study/decks/{$studying}", [ 'lesson' => $lesson, 'course' => $course ], $student )[1]['lesson'];
};
$finish    = static function ( $lesson, $course = 0 ) use ( $call, $student ) {
	list( $status, $data ) = $call( 'POST', "/study/lessons/{$lesson}/finish", [ 'course' => $course ], $student );
	return 200 === $status ? [ $data['finished'], $data['complete'], $data['left'] ] : $status;
};
$rate_as   = static function ( $card, $rating = 3 ) use ( $call, $studying, $student ) {
	return $call( 'POST', "/study/decks/{$studying}/cards/{$card}/rating", [ 'rating' => $rating ], $student )[0];
};

add_filter( 'pressprimer_flashcards_lms_integrations', $stand_in );
$lessons::init();
$one  = $new_lesson( 'session' );
$all  = $new_lesson( 'all' );
$free = $new_lesson( 'none' );
$late = $new_lesson( 'session' );

$check( 'lesson setting for its editor only', [ 200, 403, 401 ], [ $call( 'GET', "/lessons/{$one}", [], $admin )[0], $call( 'GET', "/lessons/{$one}", [], $student )[0], $call( 'GET', "/lessons/{$one}" )[0] ] );
$check( 'not for other posts', 403, $call( 'GET', '/lessons/' . wp_insert_post( [ 'post_type' => 'page', 'post_title' => 'Page' ] ), [], $admin )[0] );
$check( 'lesson setting saved', [ $studying, 'Lesson deck', 'published', 'all' ], array_values( $call( 'PUT', "/lessons/{$one}", [ 'deck' => $studying, 'completion' => 'all' ], $admin )[1] ) );
$check( 'an unknown rule is the default', 'session', $call( 'PUT', "/lessons/{$one}", [ 'deck' => $studying, 'completion' => 'x' ], $admin )[1]['completion'] );
$check( 'an unknown deck is refused', 404, $call( 'PUT', "/lessons/{$one}", [ 'deck' => 999999, 'completion' => 'all' ], $admin )[0] );
$check( 'the setting is not a custom field', true, is_protected_meta( $lessons::META_DECK, 'post' ) );
$check( 'no post is needed to pick a deck', 200, $call( 'GET', '/deck-options', [], $teacher )[0] );

$check( 'nothing to complete when not enrolled', null, $state( $one ) );
$check( 'cannot finish when not enrolled', [ 404, 401 ], [ $finish( $one ), $call( 'POST', "/study/lessons/{$one}/finish" )[0] ] );
$lms->enrolled = [ [ $student, 8 ] ];
$check( 'state of a new learner', [ 'course' => 8, 'completion' => 'session', 'complete' => false, 'finished' => false, 'left' => 2, 'ready' => false ], $state( $one, 7 ) );
$check( 'state is null in an optional lesson', null, $state( $free ) );
$check( 'state is null for another deck', null, $call( 'GET', "/study/decks/{$id}", [ 'lesson' => $one ], $student )[1]['lesson'] ?? null );
$check( 'blocked until studied, unless optional', [ true, true, false ], [ $lessons::is_blocked( $lms, $one, $student ), $lessons::is_blocked( $lms, $all, $student ), $lessons::is_blocked( $lms, $free, $student ) ] );
$check( 'guests are not blocked', false, $lessons::is_blocked( $lms, $one, 0 ) );
$check( 'nothing studied, nothing finished', [ false, false, 2 ], $finish( $one ) );

PressPrimer_Flashcards_Deck::update( $studying, [ 'status' => 'draft' ] );
$check( 'an unpublished deck blocks nobody', false, $lessons::is_blocked( $lms, $one, $student ) );
PressPrimer_Flashcards_Deck::update( $studying, [ 'status' => 'published' ] );

$check( 'rated', 200, $rate_as( $to_rate[0] ) );
$check( 'one card is not every card', [ false, false, 1 ], $finish( $all ) );
$lms->refuses = true;
$check( 'the LMS can refuse', [ true, false, 1 ], $finish( $one ) );
$check( 'then the deck still counts as finished', [ false, true ], [ $lessons::is_blocked( $lms, $one, $student ), $state( $one )['finished'] ] );
$lms->refuses = false;
$check( 'a session completes the lesson', [ true, true, 1 ], $finish( $one ) );
$check( 'in the course they are in', [ [ $student, $one, 8 ] ], $lms->complete );
$check( 'the same deck in another lesson is still to do', true, $lessons::is_blocked( $lms, $late, $student ) );
$rate_as( $to_rate[1] );
$check( 'nothing left to study there', true, $state( $late )['ready'] );
$check( 'every card completes the lesson', [ true, true, 0 ], $finish( $all ) );
$wpdb->update( PressPrimer_Flashcards_Schema::table( 'progress' ), [ 'due_on' => '2020-01-01' ], [ 'user_id' => $student ] );
$check( 'cards are due, so not finished', [ [ false, false, 0 ], false ], [ $finish( $late ), $state( $late )['ready'] ] );

$lesson_export = wp_list_pluck( PressPrimer_Flashcards_Privacy::export( get_userdata( $student )->user_email )['data'], 'item_id' );
$check( 'finished lessons are exported', [ "lesson-{$one}", "lesson-{$all}" ], array_values( array_filter( $lesson_export, static function ( $item ) { return 0 === strpos( $item, 'lesson-' ); } ) ) );
PressPrimer_Flashcards_Privacy::erase( get_userdata( $student )->user_email );
$check( 'and erased', [], $lessons::get_finished( $student ) );
update_user_meta( $student, 'pressprimer_flashcards_lesson_1_5', 1 );

// The meta box.
wp_set_current_user( $admin );
$_POST = wp_slash( [ 'post_ID' => $late, $lessons::NONCE => wp_create_nonce( $lessons::NONCE ), 'pressprimer_flashcards_deck' => (string) $studying, 'pressprimer_flashcards_completion' => 'none' ] );
$lessons::save_meta_box( $one );
$lessons::save_meta_box( $late );
$check( 'meta box saves its own post only', [ 'session', 'none' ], [ $lessons::get_completion( $one ), $lessons::get_completion( $late ) ] );
$_POST['pressprimer_flashcards_deck'] = '0';
$lessons::save_meta_box( $late );
$check( 'no deck, no setting', [ null, '' ], [ $lessons::get_deck( $late ), get_post_meta( $late, $lessons::META_COMPLETION, true ) ] );
$_POST = [];

$html = $lessons::render( $one, 8 );
$check( 'shown once', [ true, '' ], [ false !== strpos( $html, "data-lesson=\"{$one}\" data-course=\"8\"" ), $lessons::render( $one, 8 ) ] );
$call( 'DELETE', "/decks/{$studying}", [], $teacher );
$check( 'a deleted deck blocks nobody', [ false, null ], [ $lessons::is_blocked( $lms, $free, $student ), $lessons::get_deck( $one ) ] );
remove_filter( 'pressprimer_flashcards_lms_integrations', $stand_in );

// Without PressPrimer Quiz there is nothing to copy from.
if ( ! class_exists( 'PressPrimer_Quiz_Bank' ) ) {
	$check( 'no Quiz, no banks', 403, $call( 'GET', '/quiz-banks', [], $admin )[0] );
}

// Privacy.
$email  = get_userdata( $learner )->user_email;
update_user_meta( $learner, $usage::META, [ 'month' => wp_date( 'Y-m' ), 'cards' => 5 ] );
$export = PressPrimer_Flashcards_Privacy::export( $email );
$check( 'export', [ 8, true ], [ count( $export['data'] ), $export['done'] ] );
$check( 'erase', true, PressPrimer_Flashcards_Privacy::erase( $email )['items_removed'] );
$check( 'AI usage erased', '', get_user_meta( $learner, $usage::META, true ) );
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

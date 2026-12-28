<?php
/**
 * Pages for the tests in other WordPress themes
 *
 * @package PressPrimer_Flashcards
 * @subpackage Tests
 * @since 1.0.0
 */

$out = getenv( 'PRESSPRIMER_FLASHCARDS_SEED' );

if ( ! $out || ! defined( 'WP_CLI' ) ) {
	exit( "Refusing to run: only tests/bin/site.sh should call this.\n" );
}

$seed    = json_decode( file_get_contents( $out ), true );
$text    = static function ( $class ) {
	return "<!-- wp:paragraph {\"className\":\"$class\"} -->\n<p class=\"$class\">Cells are the smallest units of life. Every plant and animal is made of them, and most are far too small to see without a microscope. Study the cards below, then read on.</p>\n<!-- /wp:paragraph -->\n";
};
$deck    = $seed['decks']['study'];
$content = [
	'post' => $text( 'before' ) . "<!-- wp:pressprimer-flashcards/deck {\"deckId\":$deck} /-->\n" . $text( 'after' ),
	'page' => $text( 'before' ) . "[pressprimer_flashcards_deck id=\"$deck\"]\n\n" . $text( 'after' ),
	'wide' => $text( 'before' ) . "<!-- wp:pressprimer-flashcards/deck {\"deckId\":$deck,\"align\":\"wide\"} /-->\n" . $text( 'after' ),
	'my'   => $text( 'before' ) . "<!-- wp:pressprimer-flashcards/my-decks /-->\n" . $text( 'after' ),
];

foreach ( $content as $name => $html ) {
	$seed['themePages'][ $name ] = get_permalink(
		wp_insert_post(
			[
				'post_type'    => 'post' === $name ? 'post' : 'page',
				'post_status'  => 'publish',
				'post_title'   => "Cells, $name",
				'post_content' => $html,
			]
		)
	);
}
set_theme_mod( 'respect_user_color_preference', true );

$seed['theme'] = $args[0];
file_put_contents( $out, wp_json_encode( $seed ) );

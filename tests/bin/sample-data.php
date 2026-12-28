<?php
/**
 * Sample decks, pages and learner progress for a development site
 *
 * Adds what is missing, so it can run again as the plugin grows. Progress
 * goes to users who already exist; it never creates users.
 *
 *     PRESSPRIMER_FLASHCARDS_SAMPLE_SITE=http://my-dev.local wp eval-file tests/bin/sample-data.php add
 *     PRESSPRIMER_FLASHCARDS_SAMPLE_SITE=http://my-dev.local wp eval-file tests/bin/sample-data.php remove
 *
 * @package PressPrimer_Flashcards
 * @subpackage Tests
 * @since 1.0.0
 */

if ( ! getenv( 'PRESSPRIMER_FLASHCARDS_SAMPLE_SITE' ) || untrailingslashit( site_url() ) !== getenv( 'PRESSPRIMER_FLASHCARDS_SAMPLE_SITE' ) ) {
	exit( "Refusing to run: set PRESSPRIMER_FLASHCARDS_SAMPLE_SITE to this site's address.\n" );
}

// Other plugins react to new pages. Nothing may leave the site because of that.
add_filter( 'pre_wp_mail', '__return_false' );
add_filter(
	'pre_http_request',
	static function () {
		return new WP_Error( 'blocked', 'Sample data sends nothing.' );
	}
);

global $wpdb;

$option = 'pressprimer_flashcards_sample_data';
$made   = get_option(
	$option,
	[
		'decks' => [],
		'pages' => [],
		'days'  => [],
	]
) + [
	'cards'  => [],
	'terms'  => [],
	'extras' => [],
];
$days   = PressPrimer_Flashcards_Schema::table( 'study_days' );

if ( 'remove' === ( $args[0] ?? '' ) ) {
	foreach ( $made['decks'] as $id ) {
		PressPrimer_Flashcards_Deck::delete( $id );
	}
	foreach ( PressPrimer_Flashcards_Card::get_many( $made['cards'] ) as $card ) {
		PressPrimer_Flashcards_Card::delete( $card );
	}
	// Someone may have used a sample category for their own cards.
	foreach ( array_diff( $made['terms'], array_keys( array_filter( PressPrimer_Flashcards_Term::get_card_counts( 0 ) ) ) ) as $id ) {
		PressPrimer_Flashcards_Term::delete( $id );
	}
	foreach ( $made['pages'] as $id ) {
		wp_delete_post( $id, true );
	}
	foreach ( $made['days'] as $day ) {
		// Entries from before decks were recorded have two parts.
		$wpdb->delete( $days, array_combine( array_slice( [ 'user_id', 'studied_on', 'deck_id' ], 0, count( $day ) ), $day ) );
	}
	delete_option( $option );
	exit( "Sample data removed.\n" );
}

if ( 'add' !== ( $args[0] ?? '' ) ) {
	exit( "Say add or remove.\n" );
}

$admins   = get_users( [ 'role' => 'administrator', 'orderby' => 'ID', 'fields' => 'ID' ] );
$learners = get_users( [ 'role' => 'subscriber', 'orderby' => 'ID', 'number' => 14, 'fields' => 'ID' ] );
$teachers = array_values(
	array_diff(
		get_users( [ 'capability' => PressPrimer_Flashcards_Capabilities::MANAGE_OWN, 'orderby' => 'ID', 'fields' => 'ID' ] ),
		$admins
	)
);
$teacher  = $teachers[0] ?? $admins[0];

// Title, description, theme, status, author, then cards: front | back | tags.
$decks = [
	'spanish'   => [ 'Spanish Food Words', 'Everyday words for the market and the kitchen.', 'studio', 'published', $admins[0], '
		la manzana | the apple | fruit
		el pan | the bread | basics
		la leche | the milk | drinks
		el queso | the cheese | basics
		la zanahoria | the carrot | vegetables
		el pollo | the chicken | meat
		las fresas | the strawberries | fruit
		el arroz | the rice | basics
		la cebolla | the onion | vegetables
		el huevo | the egg | basics
		la cuchara | the spoon | kitchen
		¿Cuánto cuesta? | How much does it cost? | phrases' ],
	'planets'   => [ 'The Solar System', 'Planets, moons and the numbers worth knowing.', 'midnight', 'published', $teacher, '
		Which planet is closest to the Sun? | Mercury | planets
		Which planet has the shortest day? | <b>Jupiter</b>. It turns once in just under 10 hours. | planets
		Which planet spins on its side? | <b>Uranus</b>, tilted by about 98 degrees. | planets
		What is the largest moon in the solar system? | <b>Ganymede</b>, a moon of Jupiter. It is larger than Mercury. | moons
		Which moon has a thick atmosphere? | <b>Titan</b>, a moon of Saturn. | moons
		How long does sunlight take to reach Earth? | About 8 minutes and 20 seconds | numbers
		Name the four gas and ice giants, from the Sun outward. | <ol><li>Jupiter</li><li>Saturn</li><li>Uranus</li><li>Neptune</li></ol> | planets
		What lies between Mars and Jupiter? | The main asteroid belt | regions
		Why is Venus hotter than Mercury? | Its thick carbon dioxide atmosphere traps heat. | planets' ],
	'calculus'  => [ 'Derivative Rules', 'The rules you use every day in a first calculus course.', 'chalk', 'published', $teacher, '
		Derivative of x<sup>n</sup> | n x<sup>n−1</sup> | rules
		Derivative of sin x | cos x | trig
		Derivative of cos x | −sin x | trig
		Derivative of tan x | sec<sup>2</sup> x | trig
		Derivative of e<sup>x</sup> | e<sup>x</sup> | exponential
		Derivative of ln x | 1 / x, for x > 0 | exponential
		Product rule: derivative of f g | f′ g + f g′ | rules
		Quotient rule: derivative of f / g | ( f′ g − f g′ ) / g<sup>2</sup> | rules
		Chain rule: derivative of f( g( x ) ) | f′( g( x ) ) · g′( x ) | rules
		Derivative of a constant | 0 | rules' ],
	'flower'    => [ 'Parts of a Flower', 'What each part is called and what it does.', 'atelier', 'published', $admins[0], '
		Petal | Often colorful. Attracts pollinators. | outer parts
		Sepal | Protects the flower while it is still a bud. | outer parts
		Stamen | The male part: a <b>filament</b> holding up an <b>anther</b>. | male parts
		Anther | Makes and releases pollen. | male parts
		Pistil | The female part: <ul><li>stigma</li><li>style</li><li>ovary</li></ul> | female parts
		Stigma | The sticky tip where pollen lands. | female parts
		Style | The stalk that joins the stigma to the ovary. | female parts
		Ovary | Holds the ovules. In many plants it becomes the fruit. | female parts
		What does an ovule become after fertilization? | A seed | female parts' ],
	'type'      => [ 'Typography Terms', 'Speak the language of type.', 'bold', 'published', $admins[0], '
		Kerning | Adjusting the space between two particular letters. | spacing
		Tracking | Adjusting the space evenly across a run of letters. | spacing
		Leading | The vertical distance between lines of text. | spacing
		Serif | A small stroke at the end of a letter’s main strokes. | letters
		x-height | The height of lowercase letters without ascenders, such as x. | letters
		Ascender | The part of a letter that rises above the x-height, as in b and h. | letters
		Descender | The part of a letter that drops below the baseline, as in g and p. | letters
		Ligature | Two or more letters joined into one shape, such as ﬁ. | letters
		Widow | A last line of a paragraph left alone at the top of a page or column. | layout' ],
	'capitals'  => [ 'Capitals People Get Wrong', 'The famous city is not always the capital.', 'selvedge', 'published', $teacher, '
		Australia | Canberra | Oceania
		Canada | Ottawa | Americas
		Brazil | Brasília | Americas
		Turkey | Ankara | Asia
		Switzerland | Bern | Europe
		New Zealand | Wellington | Oceania
		Morocco | Rabat | Africa
		Vietnam | Hanoi | Asia
		Nigeria | Abuja | Africa
		Kazakhstan | Astana | Asia
		South Africa | It has three:<ul><li>Pretoria (executive)</li><li>Cape Town (legislative)</li><li>Bloemfontein (judicial)</li></ul> | Africa' ],
	'music'     => [ 'Music Theory Basics', 'Intervals, keys and the words on the page.', 'riso', 'published', $admins[0], '
		How many semitones are in an octave? | 12 | intervals
		How many semitones are in a perfect fifth? | 7 | intervals
		Which key signature has no sharps or flats? | C major, and A minor | keys
		Which major key has one sharp? | G major | keys
		Which major key has one flat? | F major | keys
		Piano (p) | Play softly | markings
		Crescendo | Get gradually louder | markings
		Andante | At a walking pace | tempo
		Which notes make a C major chord? | C, E and G | chords
		What turns a major chord into a minor chord? | Lowering the third by a semitone | chords' ],
	'chemistry' => [ 'Element Symbols', 'Symbols that don’t match the English name. Still being written.', '', 'draft', $admins[0], '
		Fe | Iron | metals
		Au | Gold | metals
		Ag | Silver | metals
		Na | Sodium | metals
		K | Potassium | metals' ],
	'hooks'     => [ 'WordPress Hooks', 'Private practice for developers.', 'midnight', 'private', $admins[0], '
		Which hook is the usual place to register post types? | init | actions
		Which filter changes the post content before it is shown? | the_content | filters
		Which hook adds admin menu pages? | admin_menu | actions
		What must a filter callback always do? | Return a value | filters
		Which action enqueues scripts on the front end? | wp_enqueue_scripts | actions' ],
	'formulas'  => [ 'Calculus Exam Review', 'Formulas to know by heart. Two cards are shared with Derivative Rules.', 'clean', 'published', $teacher, '
		Definition of the derivative | \\[ f\'(x) = \\lim_{h \\to 0} \\frac{f(x+h) - f(x)}{h} \\] | definitions
		\\( \\displaystyle \\int x^n \\, dx \\) for \\( n \\ne -1 \\) | \\[ \\frac{x^{n+1}}{n+1} + C \\] | integrals
		\\( \\displaystyle \\int \\frac{1}{x} \\, dx \\) | \\( \\ln \\lvert x \\rvert + C \\) | integrals
		Fundamental theorem of calculus | \\[ \\int_a^b f(x) \\, dx = F(b) - F(a) \\] | definitions
		\\( \\displaystyle \\lim_{x \\to 0} \\frac{\\sin x}{x} \\) | \\( 1 \\) | limits
		Sum of a geometric series, \\( \\lvert r \\rvert \\lt 1 \\) | \\[ \\sum_{n=0}^{\\infty} a r^n = \\frac{a}{1 - r} \\] | series' ],
];

// The subject of each deck's cards.
$subjects = [
	'spanish'   => 'Languages > Spanish',
	'planets'   => 'Science > Astronomy',
	'calculus'  => 'Math > Calculus',
	'formulas'  => 'Math > Calculus',
	'flower'    => 'Science > Biology',
	'type'      => 'Design',
	'capitals'  => 'Geography',
	'music'     => 'Music',
	'chemistry' => 'Science > Chemistry',
	'hooks'     => 'Programming',
];

// Shown under the answer.
$explanations = [
	'Which planet spins on its side?'                   => 'A collision early in its history may have knocked it over. Its poles get 42 years of sunlight, then 42 years of darkness.',
	'Why is Venus hotter than Mercury?'                 => 'Its surface is about 465 °C, day and night. That is hot enough to melt lead.',
	'Derivative of ln x'                                => 'This is why the integral of 1 / x is ln |x|. The power rule can’t give you that one.',
	'Stamen'                                            => 'Memory tip: sta<strong>men</strong> has “men” in it.',
	'Australia'                                         => 'Sydney and Melbourne both wanted to be the capital, so a new city was built between them.',
	'Turkey'                                            => 'Istanbul is the largest city, but Ankara has been the capital since 1923.',
	'el huevo'                                          => 'The h is always silent in Spanish: <em>WEH-boh</em>.',
	'Kerning'                                           => 'Look at “AV”. Without kerning, there is a gap between the slanted sides.',
	'Definition of the derivative'                      => 'It is the slope of the line through two points on the curve as they move together.',
	'\\( \\displaystyle \\int \\frac{1}{x} \\, dx \\)' => 'The power rule would divide by zero here, because \\( n + 1 = 0 \\).',
];

$allowed = [
	'post_type'   => 'page',
	'post_status' => 'publish',
	'post_author' => $admins[0],
];
$new     = 0;
$random  = 20;
$pick    = static function ( $max ) use ( &$random ) {
	// The same results on every run, whatever the PHP version.
	$random = ( $random * 1103515245 + 12345 ) % 2147483648;
	return intdiv( $random, 65536 ) % $max;
};
$today   = current_time( 'Y-m-d' );
$studied = [];
$known   = static function () {
	return array_merge( array_column( PressPrimer_Flashcards_Term::get_all( 'category' ), 'id' ), array_column( PressPrimer_Flashcards_Term::get_all( 'tag' ), 'id' ) );
};
$before  = $known();

foreach ( $decks as $key => list( $title, $description, $theme, $status, $author, $lines ) ) {
	if ( isset( $made['decks'][ $key ] ) && PressPrimer_Flashcards_Deck::get( $made['decks'][ $key ] ) ) {
		continue;
	}

	$cards = [];
	foreach ( array_filter( array_map( 'trim', explode( "\n", $lines ) ) ) as $line ) {
		list( $front, $back, $tags ) = array_map( 'trim', explode( ' | ', $line ) );
		$cards[]                     = [
			'front' => $front,
			'back'  => $back,
			'tags'  => [ $tags ],
		];
	}

	$deck    = PressPrimer_Flashcards_Deck::create( compact( 'title', 'description', 'theme', 'status' ), $author );
	$created = is_wp_error( $deck ) ? $deck : PressPrimer_Flashcards_Card::create_many( $deck['id'], $cards );

	if ( is_wp_error( $created ) ) {
		exit( esc_html( $created->get_error_message() ) . "\n" );
	}

	$made['decks'][ $key ] = $deck['id'];
	$made['cards']         = array_merge( $made['cards'], array_column( $created, 'id' ) );

	// The same card in two decks.
	if ( 'formulas' === $key && ! empty( $made['decks']['calculus'] ) ) {
		PressPrimer_Flashcards_Card::attach( $deck['id'], array_slice( PressPrimer_Flashcards_Card::get_ids( $made['decks']['calculus'] ), 6, 2 ) );
	}

	++$new;

	if ( 'published' !== $status ) {
		update_option( $option, $made, false );
		continue;
	}

	$made['pages'][ $key ] = wp_insert_post( $allowed + [ 'post_title' => "Flashcards: $title", 'post_content' => '<!-- wp:pressprimer-flashcards/deck {"deckId":' . (int) $deck['id'] . '} /-->' ] );

	// Each learner has studied some decks, over the last few weeks, with
	// different luck. The scheduler works out where that leaves them.
	foreach ( array_merge( $admins, $learners ) as $user_id ) {
		if ( $pick( 10 ) >= 6 && ! in_array( $user_id, $admins, true ) ) {
			continue;
		}

		$skill = 55 + $pick( 40 );

		foreach ( $created as $position => $card ) {
			if ( $pick( 10 ) > 7 ) {
				continue;
			}

			$state = PressPrimer_Flashcards_Scheduler::initial_state();
			$date  = PressPrimer_Flashcards_Scheduler::add_days( $today, -8 - $pick( 45 ) );
			$last  = $date;

			// The last review may leave the card due today or in the future.
			while ( $date < $today ) {
				// Every deck has a few cards that are harder than the rest.
				$chance = $skill - ( 0 === $position % 4 ? 25 : 0 );
				$roll   = $pick( 100 );
				$rating = $roll < $chance ? 3 : ( $roll < $chance + 12 ? 2 : 1 );
				$state  = PressPrimer_Flashcards_Scheduler::rate( $state, $rating );

				if ( ! $state['interval_days'] ) {
					// Again: seen once more in the same session.
					$state = PressPrimer_Flashcards_Scheduler::rate( $state, 3 );
				}

				$last            = $date;
				$day             = "$user_id|$last|{$deck['id']}";
				$studied[ $day ] = ( $studied[ $day ] ?? 0 ) + 1;
				$date            = PressPrimer_Flashcards_Scheduler::add_days( $last, $state['interval_days'] );
			}

			$wpdb->insert(
				PressPrimer_Flashcards_Schema::table( 'progress' ),
				$state + [
					'mastered'    => (int) ( $state['interval_days'] >= PressPrimer_Flashcards_Scheduler::MASTERED_DAYS ),
					'user_id'     => $user_id,
					'card_id'     => $card['id'],
					'due_on'      => $date,
					'reviewed_at' => $last . ' 15:00:00',
				]
			);
		}
	}

	update_option( $option, $made, false );
}

// Categories and explanations, also for decks from an earlier version.
foreach ( $made['decks'] as $key => $deck_id ) {
	if ( in_array( $key, $made['extras'], true ) || ! isset( $decks[ $key ] ) ) {
		continue;
	}

	foreach ( PressPrimer_Flashcards_Card::get_by_deck( $deck_id ) as $card ) {
		$fields = [];

		if ( ! $card['categories'] ) {
			$fields['categories'] = [ $subjects[ $key ] ];
		}

		foreach ( $explanations as $front => $explanation ) {
			if ( '' === $card['explanation'] && $front === $card['front'] ) {
				$fields['explanation'] = $explanation;
			}
		}

		if ( $fields ) {
			PressPrimer_Flashcards_Card::update( $card, $fields );
		}

		// Only the cards this script wrote are its own to remove later.
		if ( false !== strpos( $decks[ $key ][5], $card['front'] . ' | ' ) ) {
			$made['cards'][] = $card['id'];
		}
	}

	$made['extras'][] = $key;
}

$made['cards'] = array_values( array_unique( $made['cards'] ) );
$made['terms'] = array_values( array_unique( array_merge( $made['terms'], array_diff( $known(), $before ) ) ) );
update_option( $option, $made, false );

foreach ( $studied as $key => $count ) {
	list( $user_id, $date, $deck_id ) = explode( '|', $key );

	$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i ( user_id, studied_on, deck_id, cards_reviewed ) VALUES ( %d, %s, %d, %d )', $days, $user_id, $date, $deck_id, $count ) );
	$made['days'][] = [ (int) $user_id, $date, (int) $deck_id ];
}

if ( empty( $made['pages']['my-decks'] ) || ! get_post( $made['pages']['my-decks'] ) ) {
	$made['pages']['my-decks'] = wp_insert_post( $allowed + [ 'post_title' => 'My Flashcard Decks', 'post_content' => '<!-- wp:pressprimer-flashcards/my-decks /-->' ] );
}

update_option( $option, $made, false );
echo (int) $new . " decks added.\n";
foreach ( $made['pages'] as $id ) {
	echo esc_url_raw( get_permalink( $id ) ) . "\n";
}
echo $wpdb->last_error ? 'Database error: ' . esc_html( $wpdb->last_error ) . "\n" : '';

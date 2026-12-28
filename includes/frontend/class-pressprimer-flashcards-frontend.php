<?php
/**
 * Front-end output
 *
 * @package PressPrimer_Flashcards
 * @subpackage Frontend
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Frontend class
 *
 * Shortcodes and the markup they share with the blocks. PHP prints an
 * empty container; the player script fills it, so cached pages never hold
 * one learner's progress.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Frontend {

	const HANDLE = 'pressprimer-flashcards-player';

	/**
	 * What render_deck() and render_my_decks() can return, for wp_kses()
	 */
	const ALLOWED_HTML = [
		'div' => [
			'class'       => true,
			'data-view'   => true,
			'data-deck'   => true,
			'data-theme'  => true,
			'data-lesson' => true,
			'data-course' => true,
			'data-decks'  => true,
		],
		'p'   => [],
	];

	/**
	 * Register shortcodes and assets
	 *
	 * @since 1.0.0
	 */
	public static function init() {
		add_shortcode( 'pressprimer_flashcards_deck', [ __CLASS__, 'deck_shortcode' ] );
		add_shortcode( 'pressprimer_flashcards_my_decks', [ __CLASS__, 'my_decks_shortcode' ] );

		self::register_assets();
	}

	/**
	 * Card themes
	 *
	 * Each id has rules in src/player/player.css, or its own stylesheet in
	 * assets/css/themes when it carries artwork.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string,string> Theme id => label.
	 */
	public static function get_themes() {
		return [
			'clean'    => __( 'Clean', 'pressprimer-flashcards' ),
			'midnight' => __( 'Midnight', 'pressprimer-flashcards' ),
			'atelier'  => __( 'Atelier', 'pressprimer-flashcards' ),
			'studio'   => __( 'Studio', 'pressprimer-flashcards' ),
			'chalk'    => __( 'Chalkboard', 'pressprimer-flashcards' ),
			'selvedge' => __( 'Selvedge Menagerie', 'pressprimer-flashcards' ),
			'bold'     => __( 'Bold', 'pressprimer-flashcards' ),
			'riso'     => __( 'Riso print', 'pressprimer-flashcards' ),
		];
	}

	/**
	 * Register the player script and the container style
	 *
	 * The player's own stylesheet loads inside its shadow root, not here.
	 *
	 * @since 1.0.0
	 */
	private static function register_assets() {
		$asset_file = PRESSPRIMER_FLASHCARDS_PLUGIN_DIR . 'build/player.asset.php';

		if ( ! file_exists( $asset_file ) ) {
			return;
		}

		$asset = require $asset_file;

		wp_register_script( self::HANDLE, PRESSPRIMER_FLASHCARDS_PLUGIN_URL . 'build/player.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( self::HANDLE, 'pressprimer-flashcards' );
		wp_localize_script( self::HANDLE, 'pressprimer_flashcards_player', self::get_script_config() );

		wp_register_style( self::HANDLE, PRESSPRIMER_FLASHCARDS_PLUGIN_URL . 'assets/css/container.css', [], PRESSPRIMER_FLASHCARDS_VERSION );
	}

	/**
	 * Data the player script needs
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public static function get_script_config() {
		$asset_file = PRESSPRIMER_FLASHCARDS_PLUGIN_DIR . 'build/player.asset.php';
		$asset      = file_exists( $asset_file ) ? require $asset_file : [ 'version' => PRESSPRIMER_FLASHCARDS_VERSION ];

		return [
			'root'        => esc_url_raw( rest_url( PressPrimer_Flashcards_REST_Decks_Controller::NAMESPACE_V1 ) ),
			'nonce'       => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			'nonceUrl'    => admin_url( 'admin-ajax.php?action=rest-nonce' ),
			'cssUrl'      => add_query_arg( 'ver', $asset['version'], PRESSPRIMER_FLASHCARDS_PLUGIN_URL . 'build/player.css' ),
			'assets'      => PRESSPRIMER_FLASHCARDS_PLUGIN_URL . 'assets/',
			'look'        => PressPrimer_Flashcards_Settings::get_look(),
			'celebration' => PressPrimer_Flashcards_Settings::get( 'celebration' ),
			'version'     => PRESSPRIMER_FLASHCARDS_VERSION,
			'siteId'      => get_current_blog_id(),

			/**
			 * Filters how many new cards one study session introduces.
			 *
			 * @since 1.0.0
			 *
			 * @param int $limit Number of new cards. Default from the settings.
			 */
			'newCards'    => max( 1, absint( apply_filters( 'pressprimer_flashcards_new_cards_per_session', PressPrimer_Flashcards_Settings::get( 'new_cards_per_session' ) ) ) ),
		];
	}

	/**
	 * The deck shortcode: [pressprimer_flashcards_deck id="12" theme="bold"]
	 *
	 * @since 1.0.0
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function deck_shortcode( $atts ) {
		$atts = shortcode_atts(
			[
				'id'    => 0,
				'theme' => '',
			],
			$atts,
			'pressprimer_flashcards_deck'
		);

		return self::render_deck( absint( $atts['id'] ), sanitize_key( $atts['theme'] ) );
	}

	/**
	 * The My Decks shortcode: [pressprimer_flashcards_my_decks decks="12,15" theme="bold"]
	 *
	 * @since 1.0.0
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function my_decks_shortcode( $atts ) {
		$atts = shortcode_atts(
			[
				'decks' => '',
				'theme' => '',
			],
			$atts,
			'pressprimer_flashcards_my_decks'
		);

		return self::render_my_decks( sanitize_key( $atts['theme'] ), wp_parse_id_list( $atts['decks'] ) );
	}

	/**
	 * Render a deck
	 *
	 * @since 1.0.0
	 *
	 * @param int    $deck_id   Deck id.
	 * @param string $theme     Theme id; empty uses the deck's own.
	 * @param int    $lesson_id LMS lesson that the deck completes.
	 * @param int    $course_id Course the lesson is shown in, when known.
	 * @return string
	 */
	public static function render_deck( $deck_id, $theme = '', $lesson_id = 0, $course_id = 0 ) {
		$deck = $deck_id ? PressPrimer_Flashcards_Deck::get( $deck_id ) : null;

		if ( ! $deck || ! PressPrimer_Flashcards_Capabilities::can_study_deck( $deck ) ) {
			// Only people who can fix it are told that something is missing.
			return current_user_can( 'edit_posts' )
				? '<p>' . esc_html__( 'This flashcard deck is not published or no longer exists. Visitors see nothing here.', 'pressprimer-flashcards' ) . '</p>'
				: '';
		}

		return self::container( 'deck', $theme, $deck_id, $lesson_id, $course_id );
	}

	/**
	 * Render a list of decks with the learner's own progress
	 *
	 * @since 1.0.0
	 *
	 * @param string $theme    Theme id; empty uses the default.
	 * @param int[]  $deck_ids Decks to list, in this order, whether or not the
	 *                         learner has started them. Empty lists the ones
	 *                         they have started.
	 * @return string
	 */
	public static function render_my_decks( $theme = '', array $deck_ids = [] ) {
		$chosen = [];

		foreach ( array_filter( wp_parse_id_list( $deck_ids ) ) as $deck_id ) {
			$deck = PressPrimer_Flashcards_Deck::get( $deck_id );

			if ( $deck && PressPrimer_Flashcards_Capabilities::can_study_deck( $deck ) ) {
				$chosen[] = [
					'id'    => $deck['id'],
					'title' => $deck['title'],
					'cards' => $deck['card_count'],
					'mode'  => PressPrimer_Flashcards_Deck::get_study_mode( $deck ),
				];
			}
		}

		if ( $deck_ids && ! $chosen ) {
			// Only people who can fix it are told that something is missing.
			return current_user_can( 'edit_posts' )
				? '<p>' . esc_html__( 'None of the chosen flashcard decks is published. Visitors see nothing here.', 'pressprimer-flashcards' ) . '</p>'
				: '';
		}

		return self::container( 'my-decks', $theme ? $theme : PressPrimer_Flashcards_Settings::get( 'default_theme' ), 0, 0, 0, $chosen );
	}

	/**
	 * Print a container for the player script
	 *
	 * The text shows only when the script has not started; container.css
	 * holds it back for a moment. It is not in a noscript element, because
	 * wp_kses() in WordPress 7.2 drops everything from there on.
	 *
	 * @since 1.0.0
	 *
	 * @param string $view      deck or my-decks.
	 * @param string $theme     Theme id.
	 * @param int    $deck_id   Deck id, for the deck view.
	 * @param int    $lesson_id LMS lesson that the deck completes.
	 * @param int    $course_id Course the lesson is shown in.
	 * @param array  $decks     Chosen decks, for the my-decks view.
	 * @return string
	 */
	private static function container( $view, $theme, $deck_id = 0, $lesson_id = 0, $course_id = 0, array $decks = [] ) {
		wp_enqueue_script( self::HANDLE );
		wp_enqueue_style( self::HANDLE );

		return sprintf(
			'<div class="pressprimer-flashcards-player" data-view="%1$s" data-deck="%2$d" data-theme="%3$s" data-lesson="%4$d" data-course="%5$d" data-decks="%6$s"><p>%7$s</p></div>',
			esc_attr( $view ),
			absint( $deck_id ),
			esc_attr( isset( self::get_themes()[ $theme ] ) ? $theme : '' ),
			absint( $lesson_id ),
			absint( $course_id ),
			esc_attr( wp_json_encode( $decks ) ),
			esc_html__( 'Turn on JavaScript to study these flashcards.', 'pressprimer-flashcards' )
		);
	}
}

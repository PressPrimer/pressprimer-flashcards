<?php
/**
 * Plugin settings
 *
 * @package PressPrimer_Flashcards
 * @subpackage Utilities
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings class
 *
 * Each setting is its own option, named pressprimer_flashcards_{key}.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Settings {

	/**
	 * Default values
	 *
	 * @since 1.0.0
	 * @var array<string,mixed>
	 */
	const DEFAULTS = [
		'default_theme'            => 'clean',
		'accent'                   => '',
		'font'                     => '',
		'font_size'                => 0,
		'celebration'              => 'confetti',
		'study_mode'               => 'cards',
		'button_labels'            => [],
		'new_cards_per_session'    => 20,
		'ai_provider'              => 'openai',
		'ai_model_openai'          => '',
		'ai_model_anthropic'       => '',
		'ai_user_limit_enabled'    => false,
		'ai_user_limit'            => 200,
		'remove_data_on_uninstall' => false,
	];

	/**
	 * Text sizes to choose from, in pixels; 16 is the usual size
	 *
	 * Assignment and Quiz offer the same ones.
	 *
	 * @since 1.0.0
	 * @var int[]
	 */
	const FONT_SIZES = [ 14, 15, 16, 17, 18, 20 ];

	/**
	 * Animations for the end of a deck
	 *
	 * @since 1.0.0
	 * @var string[]
	 */
	const CELEBRATIONS = [ 'confetti', 'balloons', 'fireworks', 'none' ];

	/**
	 * Fonts to choose from, the same as in PressPrimer Quiz
	 *
	 * None of them has to be downloaded.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string,array{label:string,family:string}>
	 */
	public static function get_fonts() {
		return [
			'site'      => [
				'label'  => __( 'Your site’s font', 'pressprimer-flashcards' ),
				'family' => 'inherit',
			],
			'georgia'   => [
				'label'  => __( 'Georgia (Serif)', 'pressprimer-flashcards' ),
				'family' => 'Georgia, "Times New Roman", Times, serif',
			],
			'palatino'  => [
				'label'  => __( 'Palatino (Serif)', 'pressprimer-flashcards' ),
				'family' => '"Palatino Linotype", "Book Antiqua", Palatino, serif',
			],
			'arial'     => [
				'label'  => __( 'Arial (Sans-serif)', 'pressprimer-flashcards' ),
				'family' => 'Arial, Helvetica, sans-serif',
			],
			'verdana'   => [
				'label'  => __( 'Verdana (Sans-serif)', 'pressprimer-flashcards' ),
				'family' => 'Verdana, Geneva, sans-serif',
			],
			'tahoma'    => [
				'label'  => __( 'Tahoma (Sans-serif)', 'pressprimer-flashcards' ),
				'family' => 'Tahoma, Geneva, sans-serif',
			],
			'trebuchet' => [
				'label'  => __( 'Trebuchet MS (Sans-serif)', 'pressprimer-flashcards' ),
				'family' => '"Trebuchet MS", Helvetica, sans-serif',
			],
			'courier'   => [
				'label'  => __( 'Courier New (Monospace)', 'pressprimer-flashcards' ),
				'family' => '"Courier New", Courier, monospace',
			],
		];
	}

	/**
	 * The site-wide look, for the player
	 *
	 * @since 1.0.0
	 *
	 * @return array{accent:string,font:string,size:int} Empty values leave it to the theme.
	 */
	public static function get_look() {
		$settings = self::all();

		return [
			'accent' => $settings['accent'],
			'font'   => self::get_fonts()[ $settings['font'] ]['family'] ?? '',
			'size'   => $settings['font_size'],
		];
	}

	/**
	 * Get every setting
	 *
	 * @since 1.0.0
	 *
	 * @return array<string,mixed>
	 */
	public static function all() {
		$settings = [];

		foreach ( self::DEFAULTS as $key => $default ) {
			$settings[ $key ] = self::sanitize( $key, get_option( 'pressprimer_flashcards_' . $key, $default ) );
		}

		return $settings;
	}

	/**
	 * Get one setting
	 *
	 * @since 1.0.0
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		return self::all()[ $key ];
	}

	/**
	 * Save settings; unknown keys are ignored
	 *
	 * @since 1.0.0
	 *
	 * @param array $values Raw values by key.
	 */
	public static function update( array $values ) {
		foreach ( array_intersect_key( $values, self::DEFAULTS ) as $key => $value ) {
			$value = self::sanitize( $key, $value );

			// uninstall.php reads this option as an integer.
			update_option( 'pressprimer_flashcards_' . $key, is_bool( $value ) ? (int) $value : $value );
		}
	}

	/**
	 * Sanitize one setting
	 *
	 * @since 1.0.0
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Raw value.
	 * @return mixed
	 */
	private static function sanitize( $key, $value ) {
		switch ( $key ) {
			case 'default_theme':
				return is_string( $value ) && isset( PressPrimer_Flashcards_Frontend::get_themes()[ $value ] ) ? $value : self::DEFAULTS[ $key ];

			case 'accent':
				return is_string( $value ) ? (string) sanitize_hex_color( $value ) : '';

			case 'font':
				return is_string( $value ) && isset( self::get_fonts()[ $value ] ) ? $value : '';

			case 'font_size':
				$size = absint( is_scalar( $value ) ? $value : 0 );
				return in_array( $size, self::FONT_SIZES, true ) ? $size : 0;

			case 'celebration':
				return in_array( $value, self::CELEBRATIONS, true ) ? $value : self::DEFAULTS[ $key ];

			case 'study_mode':
				return in_array( $value, PressPrimer_Flashcards_Deck::STUDY_MODES, true ) ? $value : self::DEFAULTS[ $key ];

			case 'button_labels':
				return PressPrimer_Flashcards_Deck::sanitize_labels( $value );

			case 'new_cards_per_session':
				return min( 200, max( 1, absint( is_scalar( $value ) ? $value : 0 ) ) );

			case 'ai_provider':
				return is_string( $value ) && isset( PressPrimer_Flashcards_AI::get_providers()[ $value ] ) ? $value : self::DEFAULTS[ $key ];

			// Empty for the one we recommend, which can change in an update.
			case 'ai_model_openai':
			case 'ai_model_anthropic':
				return is_string( $value ) && preg_match( '/^[\w.:-]{1,100}$/', $value ) ? $value : '';

			case 'ai_user_limit':
				return min( 10000, max( 1, absint( is_scalar( $value ) ? $value : 0 ) ) );

			default:
				return rest_sanitize_boolean( $value );
		}
	}
}

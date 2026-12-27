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
		'new_cards_per_session'    => 20,
		'remove_data_on_uninstall' => false,
	];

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

			case 'new_cards_per_session':
				return min( 200, max( 1, absint( is_scalar( $value ) ? $value : 0 ) ) );

			default:
				return rest_sanitize_boolean( $value );
		}
	}
}

<?php
/**
 * Class autoloader
 *
 * @package PressPrimer_Flashcards
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Autoloader class
 *
 * Maps class names to WordPress-style file names:
 * PressPrimer_Flashcards_Deck becomes class-pressprimer-flashcards-deck.php.
 * Abstract classes and interfaces use the abstract- and interface- file
 * prefixes.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Autoloader {

	/**
	 * Subdirectories of includes/ to search, in order
	 *
	 * @since 1.0.0
	 * @var string[]
	 */
	private static $directories = [
		'models',
		'admin',
		'api',
		'frontend',
		'services',
		'integrations',
		'database',
		'utilities',
		'blocks',
	];

	/**
	 * File name prefixes to try, in order of likelihood
	 *
	 * @since 1.0.0
	 * @var string[]
	 */
	private static $file_prefixes = [
		'class',
		'abstract',
		'interface',
	];

	/**
	 * Register the autoloader
	 *
	 * @since 1.0.0
	 */
	public static function register() {
		spl_autoload_register( [ __CLASS__, 'autoload' ] );
	}

	/**
	 * Autoload a plugin class
	 *
	 * @since 1.0.0
	 *
	 * @param string $class_name The class name being requested.
	 */
	public static function autoload( $class_name ) {
		if ( 0 !== strpos( $class_name, 'PressPrimer_Flashcards_' ) ) {
			return;
		}

		$slug = strtolower( str_replace( '_', '-', $class_name ) );

		foreach ( self::$file_prefixes as $file_prefix ) {
			$file = $file_prefix . '-' . $slug . '.php';

			// Check includes/ root first
			$path = PRESSPRIMER_FLASHCARDS_PLUGIN_DIR . 'includes/' . $file;
			if ( file_exists( $path ) ) {
				require_once $path;
				return;
			}

			// Then each registered subdirectory
			foreach ( self::$directories as $dir ) {
				$path = PRESSPRIMER_FLASHCARDS_PLUGIN_DIR . 'includes/' . $dir . '/' . $file;
				if ( file_exists( $path ) ) {
					require_once $path;
					return;
				}
			}
		}
	}
}

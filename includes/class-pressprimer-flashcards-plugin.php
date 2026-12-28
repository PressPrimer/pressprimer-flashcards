<?php
/**
 * Main plugin class
 *
 * @package PressPrimer_Flashcards
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin class
 *
 * Initializes the plugin's components on init (priority 0).
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Plugin {

	/**
	 * Singleton instance
	 *
	 * @since 1.0.0
	 * @var PressPrimer_Flashcards_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance
	 *
	 * @since 1.0.0
	 *
	 * @return PressPrimer_Flashcards_Plugin The plugin instance.
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Private constructor. Use instance() instead.
	 *
	 * @since 1.0.0
	 */
	private function __construct() {
	}

	/**
	 * Initialize the plugin
	 *
	 * @since 1.0.0
	 */
	public function init() {
		// Also run on load: updates and manual installs skip the activation hook.
		PressPrimer_Flashcards_Migrator::maybe_migrate();
		PressPrimer_Flashcards_Capabilities::setup();

		( new PressPrimer_Flashcards_REST_Decks_Controller() )->init();
		( new PressPrimer_Flashcards_REST_Study_Controller() )->init();
		( new PressPrimer_Flashcards_REST_Settings_Controller() )->init();
		( new PressPrimer_Flashcards_REST_Admin_Controller() )->init();
		( new PressPrimer_Flashcards_REST_AI_Controller() )->init();
		( new PressPrimer_Flashcards_REST_Integrations_Controller() )->init();
		PressPrimer_Flashcards_REST_Cache_Guard::init();
		PressPrimer_Flashcards_Privacy::init();
		PressPrimer_Flashcards_Frontend::init();
		PressPrimer_Flashcards_Blocks::init();
		PressPrimer_Flashcards_Lessons::init();
		PressPrimer_Flashcards_Quiz_Banks::init();

		if ( is_admin() ) {
			( new PressPrimer_Flashcards_Admin() )->init();
		}

		/**
		 * Fires when the plugin is fully loaded.
		 *
		 * @since 1.0.0
		 */
		do_action( 'pressprimer_flashcards_loaded' );
	}
}

<?php
/**
 * Plugin deactivation handler
 *
 * @package PressPrimer_Flashcards
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deactivator class
 *
 * Unschedules cron events once the plugin has any. Never touches data:
 * permanent removal happens only through uninstall.php's explicit opt-in.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Deactivator {

	/**
	 * Deactivate the plugin
	 *
	 * @since 1.0.0
	 */
	public static function deactivate() {
	}
}

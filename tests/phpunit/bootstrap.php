<?php
/**
 * PHPUnit bootstrap
 *
 * Unit tests run without WordPress. This file defines the constants and
 * the few WordPress functions the tested code calls. Mail and outside HTTP
 * are blocked: any call to them fails the test.
 *
 * @package PressPrimer_Flashcards
 * @subpackage Tests
 * @since 1.0.0
 */

define( 'ABSPATH', '/tmp/wordpress/' );
define( 'PRESSPRIMER_FLASHCARDS_PLUGIN_DIR', dirname( __DIR__, 2 ) . '/' );
define( 'PRESSPRIMER_FLASHCARDS_PLUGIN_BASENAME', 'pressprimer-flashcards/pressprimer-flashcards.php' );
define( 'PRESSPRIMER_FLASHCARDS_VERSION', '1.0.0-test' );
define( 'DAY_IN_SECONDS', 86400 );

require_once PRESSPRIMER_FLASHCARDS_PLUGIN_DIR . 'vendor/autoload.php';
require_once PRESSPRIMER_FLASHCARDS_PLUGIN_DIR . 'includes/class-pressprimer-flashcards-autoloader.php';
PressPrimer_Flashcards_Autoloader::register();

// In-memory options store. Tests reset it in setUp().
$GLOBALS['pressprimer_flashcards_test_options'] = [];

function get_option( $name, $default_value = false ) {
	return $GLOBALS['pressprimer_flashcards_test_options'][ $name ] ?? $default_value;
}

function update_option( $name, $value ) {
	$GLOBALS['pressprimer_flashcards_test_options'][ $name ] = $value;
	return true;
}

function is_multisite() {
	return false;
}

function wp_mail() {
	throw new RuntimeException( 'Mail is blocked in tests.' );
}

function wp_remote_request() {
	throw new RuntimeException( 'Outside HTTP is blocked in tests.' );
}

function wp_remote_get() {
	throw new RuntimeException( 'Outside HTTP is blocked in tests.' );
}

function wp_remote_post() {
	throw new RuntimeException( 'Outside HTTP is blocked in tests.' );
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	/**
	 * Stand-in for the parent of the deck list, so its file can load
	 */
	class WP_List_Table {} // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
}

<?php
/**
 * Plugin Name:       PressPrimer Flashcards
 * Plugin URI:        https://pressprimer.com/pressprimer-flashcards/
 * Description:       Flashcards with spaced practice. Build decks and let learners review each card when it is due.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            PressPrimer
 * Author URI:        https://pressprimer.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pressprimer-flashcards
 * Domain Path:       /languages
 *
 * Source Code:        https://github.com/PressPrimer/pressprimer-flashcards
 *
 * @package PressPrimer_Flashcards
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants
define( 'PRESSPRIMER_FLASHCARDS_VERSION', '1.0.0' );
define( 'PRESSPRIMER_FLASHCARDS_DB_VERSION', '1.0.0' );
define( 'PRESSPRIMER_FLASHCARDS_PLUGIN_FILE', __FILE__ );
define( 'PRESSPRIMER_FLASHCARDS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'PRESSPRIMER_FLASHCARDS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'PRESSPRIMER_FLASHCARDS_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Whether the server meets the plugin's minimum requirements
 *
 * @since 1.0.0
 *
 * @return bool True when both the WordPress and PHP floors are met.
 */
function pressprimer_flashcards_requirements_met() {
	return version_compare( PHP_VERSION, '7.4', '>=' )
		&& version_compare( get_bloginfo( 'version' ), '6.4', '>=' );
}

/**
 * Render the unmet-requirements admin notice
 *
 * @since 1.0.0
 */
function pressprimer_flashcards_requirements_notice() {
	echo '<div class="notice notice-error"><p>';
	echo esc_html(
		sprintf(
			/* translators: 1: required WordPress version, 2: required PHP version */
			__( 'PressPrimer Flashcards requires WordPress %1$s or higher and PHP %2$s or higher. The plugin is inactive until the server meets these requirements.', 'pressprimer-flashcards' ),
			'6.4',
			'7.4'
		)
	);
	echo '</p></div>';
}

// On an unmet floor the plugin only shows a notice; nothing else loads.
// This file must stay parseable on old PHP: no PHP 7.4+-only syntax here.
if ( ! pressprimer_flashcards_requirements_met() ) {
	add_action( 'admin_notices', 'pressprimer_flashcards_requirements_notice' );
	return;
}

// Autoloader
require_once PRESSPRIMER_FLASHCARDS_PLUGIN_DIR . 'includes/class-pressprimer-flashcards-autoloader.php';
PressPrimer_Flashcards_Autoloader::register();

// Activation/Deactivation hooks
register_activation_hook( __FILE__, [ 'PressPrimer_Flashcards_Activator', 'activate' ] );
register_deactivation_hook( __FILE__, [ 'PressPrimer_Flashcards_Deactivator', 'deactivate' ] );

// Multisite: set up sites created after network activation
add_action( 'wp_initialize_site', [ 'PressPrimer_Flashcards_Activator', 'activate_new_site' ], 10, 1 );

/**
 * Initialize plugin
 *
 * Hooked to 'init' to comply with WordPress 6.7+ translation loading
 * requirements.
 *
 * @since 1.0.0
 */
function pressprimer_flashcards_init() {
	PressPrimer_Flashcards_Plugin::instance()->init();
}
add_action( 'init', 'pressprimer_flashcards_init', 0 );

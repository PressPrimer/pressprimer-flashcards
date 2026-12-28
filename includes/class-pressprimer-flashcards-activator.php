<?php
/**
 * Plugin activation handler
 *
 * @package PressPrimer_Flashcards
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Activator class
 *
 * Supports single site and multisite network activation.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Activator {

	/**
	 * Activate the plugin
	 *
	 * @since 1.0.0
	 *
	 * @param bool $network_wide Whether the plugin is being activated network-wide.
	 */
	public static function activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			self::activate_for_network();
			return;
		}

		// Activation writes the version, so look first.
		$is_new = false === get_option( 'pressprimer_flashcards_version' );

		self::activate_single_site();

		if ( $is_new ) {
			PressPrimer_Flashcards_Onboarding::plan_redirect();
		}
	}

	/**
	 * Activate for every site in the network
	 *
	 * @since 1.0.0
	 */
	private static function activate_for_network() {
		// get_sites() returns 100 sites by default; 0 removes the limit.
		$site_ids = get_sites(
			[
				'fields' => 'ids',
				'number' => 0,
			]
		);

		foreach ( $site_ids as $site_id ) {
			switch_to_blog( $site_id );
			self::activate_single_site();
			restore_current_blog();
		}
	}

	/**
	 * Activate for a single site
	 *
	 * @since 1.0.0
	 */
	private static function activate_single_site() {
		// Always reset the uninstall opt-in on activation so an old choice
		// cannot cause accidental data loss. Stored as 0/1 rather than a
		// boolean: update_option( $option, false ) on a missing option
		// returns early without storing anything.
		update_option( 'pressprimer_flashcards_remove_data_on_uninstall', 0 );

		PressPrimer_Flashcards_Migrator::maybe_migrate();
		PressPrimer_Flashcards_Capabilities::setup();

		update_option( 'pressprimer_flashcards_version', PRESSPRIMER_FLASHCARDS_VERSION );
	}

	/**
	 * Activate for a new site in multisite
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Site $new_site New site object.
	 */
	public static function activate_new_site( $new_site ) {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( ! is_plugin_active_for_network( PRESSPRIMER_FLASHCARDS_PLUGIN_BASENAME ) ) {
			return;
		}

		switch_to_blog( $new_site->blog_id );
		self::activate_single_site();
		restore_current_blog();
	}
}

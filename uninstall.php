<?php
/**
 * Uninstall handler
 *
 * Preserves ALL data by default. A site's data is removed only when that
 * site has turned on the remove-data option; on multisite each site is
 * evaluated independently.
 *
 * @package PressPrimer_Flashcards
 * @since 1.0.0
 */

// If uninstall not called from WordPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove plugin data
 *
 * User meta is shared across a network, so it is removed once if at least
 * one site opted in.
 *
 * @since 1.0.0
 */
function pressprimer_flashcards_uninstall() {
	$any_removed = false;

	if ( is_multisite() ) {
		// get_sites() returns 100 sites by default; 0 removes the limit.
		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);

		foreach ( $site_ids as $site_id ) {
			switch_to_blog( $site_id );
			$any_removed = pressprimer_flashcards_maybe_remove_site_data() || $any_removed;
			restore_current_blog();
		}
	} else {
		$any_removed = pressprimer_flashcards_maybe_remove_site_data();
	}

	if ( $any_removed ) {
		pressprimer_flashcards_delete_by_prefix( 'usermeta', 'meta_key', 'pressprimer_flashcards_' );
	}
}

/**
 * Remove the current site's plugin data if the site opted in
 *
 * @since 1.0.0
 *
 * @return bool Whether the site's data was removed.
 */
function pressprimer_flashcards_maybe_remove_site_data() {
	if ( 1 !== (int) get_option( 'pressprimer_flashcards_remove_data_on_uninstall', 0 ) ) {
		return false;
	}

	pressprimer_flashcards_drop_tables();
	pressprimer_flashcards_remove_capabilities();
	pressprimer_flashcards_delete_by_prefix( 'postmeta', 'meta_key', '_pressprimer_flashcards_' );
	pressprimer_flashcards_delete_by_prefix( 'options', 'option_name', '_transient_pressprimer_flashcards_' );
	pressprimer_flashcards_delete_by_prefix( 'options', 'option_name', '_transient_timeout_pressprimer_flashcards_' );

	// Options last: they hold the opt-in itself.
	pressprimer_flashcards_delete_by_prefix( 'options', 'option_name', 'pressprimer_flashcards_' );

	return true;
}

/**
 * Drop the current site's plugin tables
 *
 * Keep in sync with PressPrimer_Flashcards_Schema::get_table_names().
 *
 * @since 1.0.0
 */
function pressprimer_flashcards_drop_tables() {
	global $wpdb;

	foreach ( array( 'decks', 'cards', 'deck_cards', 'terms', 'card_terms', 'progress', 'study_days' ) as $table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'pressprimer_flashcards_' . $table ) );
	}
}

/**
 * Remove the plugin's capabilities from every role
 *
 * @since 1.0.0
 */
function pressprimer_flashcards_remove_capabilities() {
	foreach ( wp_roles()->role_objects as $role ) {
		foreach ( array_keys( $role->capabilities ) as $capability ) {
			if ( 0 === strpos( $capability, 'pressprimer_flashcards_' ) ) {
				$role->remove_cap( $capability );
			}
		}
	}
}

/**
 * Delete every row of a core table whose key starts with a prefix
 *
 * @since 1.0.0
 *
 * @param string $table  The $wpdb table property: options, postmeta or usermeta.
 * @param string $column Key column name.
 * @param string $prefix Key prefix.
 */
function pressprimer_flashcards_delete_by_prefix( $table, $column, $prefix ) {
	global $wpdb;

	$wpdb->query(
		$wpdb->prepare(
			'DELETE FROM %i WHERE %i LIKE %s',
			$wpdb->$table,
			$column,
			$wpdb->esc_like( $prefix ) . '%'
		)
	);
}

// Run the uninstall.
pressprimer_flashcards_uninstall();

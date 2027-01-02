<?php
/**
 * System status
 *
 * @package PressPrimer_Flashcards
 * @subpackage Services
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Status class
 *
 * Collects what support needs to see. Each row has a translated label for
 * the screen and an English name for the copied text.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Status {

	/**
	 * Everything on the Status tab
	 *
	 * @since 1.0.0
	 *
	 * @return array { sections: array[], missing_tables: bool }
	 */
	public static function get() {
		global $wpdb;

		$theme  = wp_get_theme();
		$tables = self::get_tables();
		$yes_no = static function ( $value ) {
			return $value ? __( 'Yes', 'pressprimer-flashcards' ) : __( 'No', 'pressprimer-flashcards' );
		};

		return [
			'missing_tables' => in_array( false, array_column( $tables, 'ok' ), true ),
			'sections'       => [
				[
					'title' => __( 'Plugin', 'pressprimer-flashcards' ),
					'name'  => 'Plugin',
					'rows'  => [
						self::row( __( 'Version', 'pressprimer-flashcards' ), 'Version', PRESSPRIMER_FLASHCARDS_VERSION ),
						self::row( __( 'Database version', 'pressprimer-flashcards' ), 'Database version', get_option( PressPrimer_Flashcards_Migrator::DB_VERSION_OPTION, '' ) ),
					],
				],
				[
					'title' => __( 'WordPress', 'pressprimer-flashcards' ),
					'name'  => 'WordPress',
					'rows'  => [
						self::row( __( 'Site URL', 'pressprimer-flashcards' ), 'Site URL', home_url() ),
						self::row( __( 'Version', 'pressprimer-flashcards' ), 'Version', get_bloginfo( 'version' ), version_compare( get_bloginfo( 'version' ), '6.4', '>=' ) ),
						self::row( __( 'Multisite', 'pressprimer-flashcards' ), 'Multisite', $yes_no( is_multisite() ) ),
						self::row( __( 'Theme', 'pressprimer-flashcards' ), 'Theme', trim( $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) ) ),
						self::row( __( 'Timezone', 'pressprimer-flashcards' ), 'Timezone', wp_timezone_string() ),
						self::row( __( 'Persistent object cache', 'pressprimer-flashcards' ), 'Persistent object cache', $yes_no( wp_using_ext_object_cache() ) ),
					],
				],
				[
					'title' => __( 'Server', 'pressprimer-flashcards' ),
					'name'  => 'Server',
					'rows'  => [
						self::row( __( 'PHP version', 'pressprimer-flashcards' ), 'PHP version', PHP_VERSION, version_compare( PHP_VERSION, '7.4', '>=' ) ),
						self::row( __( 'Database server', 'pressprimer-flashcards' ), 'Database server', $wpdb->db_server_info() ),
						self::row( __( 'Memory limit', 'pressprimer-flashcards' ), 'Memory limit', ini_get( 'memory_limit' ) ),
						self::row( __( 'Time limit (seconds)', 'pressprimer-flashcards' ), 'Time limit (seconds)', ini_get( 'max_execution_time' ) ),
						self::row( __( 'Largest request', 'pressprimer-flashcards' ), 'Largest request', ini_get( 'post_max_size' ) ),
					],
				],
				[
					'title' => __( 'Integrations', 'pressprimer-flashcards' ),
					'name'  => 'Integrations',
					'rows'  => self::get_integrations(),
				],
				[
					'title' => __( 'AI', 'pressprimer-flashcards' ),
					'name'  => 'AI',
					'rows'  => [
						self::row( __( 'Provider', 'pressprimer-flashcards' ), 'Provider', PressPrimer_Flashcards_AI::get_provider()->get_label() ),
						self::row( __( 'Ready to use', 'pressprimer-flashcards' ), 'Ready to use', $yes_no( PressPrimer_Flashcards_AI::is_ready() ) ),
						self::row( __( 'Model', 'pressprimer-flashcards' ), 'Model', PressPrimer_Flashcards_AI::get_provider()->uses_key() ? PressPrimer_Flashcards_AI::get_model() : __( 'Chosen by WordPress', 'pressprimer-flashcards' ) ),
						self::row( __( 'Requests this hour', 'pressprimer-flashcards' ), 'Requests this hour', PressPrimer_Flashcards_AI_Usage::get_hour() ),
					],
				],
				[
					'title' => __( 'Database Tables', 'pressprimer-flashcards' ),
					'name'  => 'Database Tables',
					'rows'  => $tables,
				],
				[
					'title' => __( 'Active Plugins', 'pressprimer-flashcards' ),
					'name'  => 'Active Plugins',
					'rows'  => self::get_plugins(),
				],
			],
		];
	}

	/**
	 * Create any missing tables
	 *
	 * @since 1.0.0
	 *
	 * @return bool Whether every table exists now.
	 */
	public static function repair() {
		PressPrimer_Flashcards_Migrator::migrate_to_1_0_0();

		return ! in_array( false, array_column( self::get_tables(), 'ok' ), true );
	}

	/**
	 * Build one row
	 *
	 * @since 1.0.0
	 *
	 * @param string    $label Translated label.
	 * @param string    $name  English name.
	 * @param mixed     $value Value.
	 * @param bool|null $ok    Whether it is as it should be; null when that doesn't apply.
	 * @return array
	 */
	private static function row( $label, $name, $value, $ok = null ) {
		return [
			'label' => $label,
			'name'  => $name,
			'value' => (string) $value,
			'ok'    => $ok,
		];
	}

	/**
	 * This plugin's tables and their sizes
	 *
	 * @since 1.0.0
	 *
	 * @return array[]
	 */
	private static function get_tables() {
		global $wpdb;

		$rows = [];

		foreach ( PressPrimer_Flashcards_Schema::get_table_names() as $name ) {
			$table  = $wpdb->prefix . $name;
			$exists = $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
			$count  = $exists ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ) : 0;

			$rows[] = self::row(
				$table,
				$table,
				/* translators: %s: number of rows in a database table */
				$exists ? sprintf( _n( '%s row', '%s rows', $count, 'pressprimer-flashcards' ), number_format_i18n( $count ) ) : __( 'Missing', 'pressprimer-flashcards' ),
				$exists
			);
		}

		return $rows;
	}

	/**
	 * Plugins this one works with
	 *
	 * @since 1.0.0
	 *
	 * @return array[]
	 */
	public static function get_integrations() {
		$versions = [
			'PressPrimer Quiz' => 'PRESSPRIMER_QUIZ_VERSION',
			'LearnDash'        => 'LEARNDASH_VERSION',
			'LifterLMS'        => 'LLMS_PLUGIN_FILE',
			'Tutor LMS'        => 'TUTOR_VERSION',
			'LearnPress'       => 'LEARNPRESS_VERSION',
		];
		$rows     = [];

		foreach ( $versions as $plugin => $constant ) {
			$version = '';

			if ( defined( $constant ) ) {
				$version = 'LifterLMS' === $plugin && function_exists( 'llms' ) ? llms()->version : constant( $constant );
			}

			$rows[] = self::row( $plugin, $plugin, defined( $constant ) ? $version : __( 'Not active', 'pressprimer-flashcards' ), defined( $constant ) ? true : null );
		}

		return $rows;
	}

	/**
	 * Active plugins with their versions
	 *
	 * @since 1.0.0
	 *
	 * @return array[]
	 */
	private static function get_plugins() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$rows = [];

		foreach ( get_plugins() as $file => $plugin ) {
			if ( is_plugin_active( $file ) ) {
				$rows[] = self::row( $plugin['Name'], $plugin['Name'], $plugin['Version'] );
			}
		}

		return $rows;
	}
}

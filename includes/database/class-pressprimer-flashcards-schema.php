<?php
/**
 * Database schema
 *
 * @package PressPrimer_Flashcards
 * @subpackage Database
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schema class
 *
 * Every DATETIME column is UTC and written from code. The two DATE columns
 * (due_on, studied_on) are calendar dates in the learner's own timezone.
 *
 * Cards stand on their own and can be in several decks (deck_cards). A
 * learner has one schedule per card, whichever deck they study it in;
 * study_days records which decks they opened.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Schema {

	/**
	 * Table names without the WordPress prefix
	 *
	 * Keep in sync with uninstall.php.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	public static function get_table_names() {
		return [
			'pressprimer_flashcards_decks',
			'pressprimer_flashcards_cards',
			'pressprimer_flashcards_deck_cards',
			'pressprimer_flashcards_terms',
			'pressprimer_flashcards_card_terms',
			'pressprimer_flashcards_progress',
			'pressprimer_flashcards_study_days',
		];
	}

	/**
	 * Full name of one of the plugin's tables
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Short name, such as decks or deck_cards.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;

		return $wpdb->prefix . 'pressprimer_flashcards_' . $name;
	}

	/**
	 * CREATE TABLE statements for dbDelta
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function get_schema() {
		global $wpdb;

		$collate    = $wpdb->get_charset_collate();
		$decks      = self::table( 'decks' );
		$cards      = self::table( 'cards' );
		$deck_cards = self::table( 'deck_cards' );
		$terms      = self::table( 'terms' );
		$card_terms = self::table( 'card_terms' );
		$progress   = self::table( 'progress' );
		$days       = self::table( 'study_days' );

		return "CREATE TABLE {$decks} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(200) NOT NULL,
			description text NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'draft',
			theme varchar(32) NOT NULL DEFAULT '',
			accent varchar(7) NOT NULL DEFAULT '',
			study_mode varchar(20) NOT NULL DEFAULT '',
			button_labels varchar(500) NOT NULL DEFAULT '',
			shuffle tinyint(1) unsigned NOT NULL DEFAULT 0,
			swap_sides tinyint(1) unsigned NOT NULL DEFAULT 0,
			author_id bigint(20) unsigned NOT NULL DEFAULT 0,
			card_count int(10) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY author_id (author_id),
			KEY status (status)
		) {$collate};
		CREATE TABLE {$cards} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			author_id bigint(20) unsigned NOT NULL DEFAULT 0,
			front longtext NOT NULL,
			back longtext NOT NULL,
			explanation longtext NOT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY author_id (author_id),
			KEY updated_at (updated_at)
		) {$collate};
		CREATE TABLE {$deck_cards} (
			deck_id bigint(20) unsigned NOT NULL,
			card_id bigint(20) unsigned NOT NULL,
			position int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (deck_id,card_id),
			KEY card_id (card_id)
		) {$collate};
		CREATE TABLE {$terms} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			taxonomy varchar(20) NOT NULL,
			parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
			name varchar(160) NOT NULL,
			description text NOT NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY taxonomy_name (taxonomy,parent_id,name)
		) {$collate};
		CREATE TABLE {$card_terms} (
			card_id bigint(20) unsigned NOT NULL,
			term_id bigint(20) unsigned NOT NULL,
			PRIMARY KEY  (card_id,term_id),
			KEY term_id (term_id)
		) {$collate};
		CREATE TABLE {$progress} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			card_id bigint(20) unsigned NOT NULL,
			ease decimal(4,2) NOT NULL,
			interval_days smallint(5) unsigned NOT NULL DEFAULT 0,
			repetitions smallint(5) unsigned NOT NULL DEFAULT 0,
			lapses smallint(5) unsigned NOT NULL DEFAULT 0,
			mastered tinyint(1) unsigned NOT NULL DEFAULT 0,
			due_on date NOT NULL,
			reviewed_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY user_card (user_id,card_id),
			KEY card_id (card_id)
		) {$collate};
		CREATE TABLE {$days} (
			user_id bigint(20) unsigned NOT NULL,
			studied_on date NOT NULL,
			deck_id bigint(20) unsigned NOT NULL DEFAULT 0,
			cards_reviewed int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (user_id,studied_on,deck_id),
			KEY studied_on (studied_on),
			KEY deck_user (deck_id,user_id)
		) {$collate};";
	}

	/**
	 * Add many rows of whole numbers in a few queries
	 *
	 * One query per row is slow when the database is on another server.
	 *
	 * @since 1.0.0
	 *
	 * @param string  $name    Short table name.
	 * @param array[] $rows    Rows with the same columns, column => number.
	 * @param string  $replace Column to change in rows that exist; by default those stay as they are.
	 */
	public static function insert_numbers( $name, array $rows, $replace = '' ) {
		global $wpdb;

		foreach ( array_chunk( $rows, 500 ) as $chunk ) {
			$columns = array_keys( $chunk[0] );
			$fields  = implode( ', ', array_fill( 0, count( $columns ), '%i' ) );
			$row     = '( ' . implode( ', ', array_fill( 0, count( $columns ), '%d' ) ) . ' )';
			$sql     = "INSERT IGNORE INTO %i ( {$fields} ) VALUES " . implode( ', ', array_fill( 0, count( $chunk ), $row ) );
			$values  = array_merge( [ self::table( $name ) ], $columns, ...array_map( 'array_values', $chunk ) );

			if ( $replace ) {
				$sql     .= ' ON DUPLICATE KEY UPDATE %i = VALUES( %i )';
				$values[] = $replace;
				$values[] = $replace;
			}

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Only placeholders are put together above.
			$wpdb->query( $wpdb->prepare( $sql, $values ) );
		}
	}

	/**
	 * Save several things together: all of them, or none
	 *
	 * Also much faster than saving hundreds of rows one at a time.
	 *
	 * @since 1.0.0
	 *
	 * @param callable $work Does the saving. Returning a WP_Error undoes it.
	 * @return mixed What $work returned.
	 * @throws Throwable Whatever $work threw, after undoing its changes.
	 */
	public static function transaction( callable $work ) {
		global $wpdb;

		$wpdb->query( 'START TRANSACTION' );

		try {
			$result = $work();
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			throw $error;
		}

		if ( is_wp_error( $result ) ) {
			$wpdb->query( 'ROLLBACK' );
		} else {
			$wpdb->query( 'COMMIT' );
		}

		return $result;
	}
}

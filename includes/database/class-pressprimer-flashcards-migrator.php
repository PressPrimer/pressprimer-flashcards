<?php
/**
 * Database migrator
 *
 * Handles database schema creation and version migrations.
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
 * Migrator class
 *
 * Each step pairs a target version with an idempotent callback and the
 * tables and columns it must produce. The stored version only advances
 * once a step's targets are verified, so a failed step is retried on the
 * next load. One request at a time runs the chain: the first loads after
 * an update arrive together, and running dbDelta in each of them logs
 * duplicate column errors. Ported from PressPrimer Certificate.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Migrator {

	/**
	 * Option name for storing database version
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const DB_VERSION_OPTION = 'pressprimer_flashcards_db_version';

	/**
	 * Transient recording that the head step's targets were verified
	 * present for the current DB version (heal_head_step()).
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const HEAD_VERIFIED_TRANSIENT = 'pressprimer_flashcards_db_head_verified';

	/**
	 * Option row that holds the migration lock: the Unix time it was taken
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const LOCK_OPTION = 'pressprimer_flashcards_migration_lock';

	/**
	 * Seconds after which a lock counts as abandoned (its request died
	 * mid-migration) and the next load takes it over
	 *
	 * @since 1.0.0
	 * @var int
	 */
	const LOCK_TIMEOUT = 600;

	/**
	 * Seconds a request waits for another request's migration: the most
	 * it waits, and the lock age past which it doesn't wait at all (the
	 * holder is on a very long step or died, and every load stalling
	 * until LOCK_TIMEOUT would be worse than a load that runs early)
	 *
	 * @since 1.0.0
	 * @var int
	 */
	const LOCK_WAIT = 15;

	/**
	 * The value this request wrote into the lock row, or null when it
	 * holds no lock; release only deletes a row that still carries it
	 *
	 * @since 1.0.0
	 * @var string|null
	 */
	private static $lock_value = null;

	/**
	 * Maybe run migrations
	 *
	 * Checks if the database needs to be updated and runs migrations if
	 * necessary. Safe to call multiple times - only runs when the stored
	 * version is behind PRESSPRIMER_FLASHCARDS_DB_VERSION. Called on activation and on
	 * every load (the retry path for a previously failed step). While
	 * another request holds the migration lock, this load waits for it
	 * (wait_for_lock()) and skips the chain; a later load picks up
	 * anything left.
	 *
	 * @since 1.0.0
	 */
	public static function maybe_migrate() {
		$current_version = get_option( self::DB_VERSION_OPTION, '0' );

		if ( version_compare( $current_version, PRESSPRIMER_FLASHCARDS_DB_VERSION, '>=' ) ) {
			self::heal_head_step();
			return;
		}

		if ( ! self::acquire_lock() ) {
			self::wait_for_lock();
			return;
		}

		try {
			// The options this request loaded can predate a chain another
			// request finished before the lock came free: re-read the
			// stored version from the table.
			$current_version = self::stored_version();

			if ( version_compare( $current_version, PRESSPRIMER_FLASHCARDS_DB_VERSION, '<' ) ) {
				self::run_migrations( $current_version );
			}
		} finally {
			self::release_lock();
		}
	}

	/**
	 * Re-run the chain's head step when its targets are missing
	 *
	 * Covers a table dropped by hand or a partial failure. Steps are
	 * idempotent, so re-running the head step is safe. The version is not
	 * touched. Checked once a day per site.
	 *
	 * @since 1.0.0
	 *
	 * @return bool Whether the head step was re-run.
	 */
	private static function heal_head_step() {
		// One verification per day per site, not per request: the
		// targets are a handful of SHOW TABLES / SHOW COLUMNS queries.
		if ( PRESSPRIMER_FLASHCARDS_DB_VERSION === get_transient( self::HEAD_VERIFIED_TRANSIENT ) ) {
			return false;
		}

		$steps = self::get_migration_steps();
		$head  = end( $steps );

		if ( ! is_array( $head ) || version_compare( (string) $head['version'], PRESSPRIMER_FLASHCARDS_DB_VERSION, '!=' ) ) {
			return false;
		}

		$healed = false;

		if ( ! empty( self::verify_targets( $head['targets'] ) ) ) {
			// Another request is migrating or healing: leave the daily
			// check unstamped so the next load looks again.
			if ( ! self::acquire_lock() ) {
				return false;
			}

			try {
				// It may have healed the step before the lock came free.
				if ( ! empty( self::verify_targets( $head['targets'] ) ) ) {
					call_user_func( $head['callback'] );
					$healed = true;
				}
			} finally {
				self::release_lock();
			}
		}

		if ( empty( self::verify_targets( $head['targets'] ) ) ) {
			set_transient( self::HEAD_VERIFIED_TRANSIENT, PRESSPRIMER_FLASHCARDS_DB_VERSION, DAY_IN_SECONDS );
		}

		return $healed;
	}

	/**
	 * Take the migration lock
	 *
	 * WP_Upgrader::create_lock()'s pattern: INSERT IGNORE into the options
	 * table, whose unique option_name lets exactly one request create the
	 * row (add_option() upserts, so two requests would both "win"). A
	 * lock older than LOCK_TIMEOUT belongs to a request that died, and is
	 * taken over with a compare-and-swap UPDATE so two requests can't
	 * both claim it. The row is written directly and never read through
	 * get_option(), so no options cache sits between requests and the
	 * row; it is not autoloaded.
	 *
	 * @since 1.0.0
	 *
	 * @return bool Whether this request now holds the lock.
	 */
	private static function acquire_lock() {
		global $wpdb;

		$now = (string) time();

		$created = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO %i ( option_name, option_value, autoload ) VALUES ( %s, %s, 'off' )",
				$wpdb->options,
				self::LOCK_OPTION,
				$now
			)
		);

		if ( ! $created ) {
			$locked_at = $wpdb->get_var(
				$wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::LOCK_OPTION )
			);

			// Released in between (the holder just finished), or still
			// fresh: leave the work to the holder or the next load.
			if ( null === $locked_at || (int) $locked_at > (int) $now - self::LOCK_TIMEOUT ) {
				return false;
			}

			$taken = $wpdb->query(
				$wpdb->prepare(
					'UPDATE %i SET option_value = %s WHERE option_name = %s AND option_value = %s',
					$wpdb->options,
					$now,
					self::LOCK_OPTION,
					$locked_at
				)
			);

			if ( 1 !== (int) $taken ) {
				return false;
			}
		}

		self::$lock_value = $now;

		return true;
	}

	/**
	 * Release the migration lock
	 *
	 * Deletes the row only while it still carries this request's value,
	 * so a request whose lock was taken over as abandoned can't release
	 * the new holder's lock.
	 *
	 * @since 1.0.0
	 */
	private static function release_lock() {
		global $wpdb;

		if ( null === self::$lock_value ) {
			return;
		}

		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE option_name = %s AND option_value = %s',
				$wpdb->options,
				self::LOCK_OPTION,
				self::$lock_value
			)
		);

		self::$lock_value = null;
	}

	/**
	 * Wait for another request's migration to finish
	 *
	 * Polls the lock row until it is gone, for at most LOCK_WAIT seconds,
	 * and not at all once the lock is LOCK_WAIT seconds old.
	 *
	 * @since 1.0.0
	 */
	private static function wait_for_lock() {
		global $wpdb;

		$deadline = microtime( true ) + self::LOCK_WAIT;

		do {
			$locked_at = $wpdb->get_var(
				$wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::LOCK_OPTION )
			);

			if ( null === $locked_at || time() - (int) $locked_at >= self::LOCK_WAIT ) {
				return;
			}

			usleep( 200000 );
		} while ( microtime( true ) < $deadline );
	}

	/**
	 * Read the stored DB version from the options table
	 *
	 * Bypasses the options cache, which holds the value this request
	 * loaded at startup.
	 *
	 * @since 1.0.0
	 *
	 * @return string Stored version, '0' when none.
	 */
	private static function stored_version() {
		global $wpdb;

		$stored = $wpdb->get_var(
			$wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::DB_VERSION_OPTION )
		);

		return null === $stored ? '0' : (string) $stored;
	}

	/**
	 * Run the migration chain
	 *
	 * Executes pending steps in order, verifying each step's targets before
	 * advancing the stored version. Aborts (without advancing) on the first
	 * step whose targets fail the presence check.
	 *
	 * @since 1.0.0
	 *
	 * @param string $from_version Version migrating from.
	 */
	private static function run_migrations( $from_version ) {
		$current = $from_version;

		foreach ( self::get_migration_steps() as $step ) {
			// Skip steps already applied.
			if ( version_compare( $current, $step['version'], '>=' ) ) {
				continue;
			}

			// Run the (idempotent) step.
			call_user_func( $step['callback'] );

			// Verify the tables/columns this step produces BEFORE advancing
			// the version.
			$missing = self::verify_targets( $step['targets'] );

			if ( ! empty( $missing ) ) {
				// Do not advance. The chain retries from $current (this same
				// step) on the next load.
				return;
			}

			// Step verified: advance the stored DB version to this step.
			$current = $step['version'];
			update_option( self::DB_VERSION_OPTION, $current );
		}

		// The chain reached the head with its targets just verified:
		// stamp the daily head check so the next load skips it.
		if ( version_compare( $current, PRESSPRIMER_FLASHCARDS_DB_VERSION, '>=' ) ) {
			set_transient( self::HEAD_VERIFIED_TRANSIENT, PRESSPRIMER_FLASHCARDS_DB_VERSION, DAY_IN_SECONDS );
		}
	}

	/**
	 * Get the ordered migration chain
	 *
	 * Each step: 'version' (target), 'callback' (idempotent), 'targets'
	 * (map of unprefixed table name => required columns; an empty array
	 * means table presence only). A column is listed either by name
	 * (presence) or as name => type prefix (the column must exist
	 * AND its SHOW COLUMNS type must start with that prefix, compared
	 * case-insensitively). A new schema version appends a step here.
	 *
	 * @since 1.0.0
	 *
	 * @return array[] Ordered steps.
	 */
	private static function get_migration_steps() {
		return [
			[
				'version'  => '1.0.0',
				'callback' => [ __CLASS__, 'migrate_to_1_0_0' ],
				'targets'  => array_fill_keys( PressPrimer_Flashcards_Schema::get_table_names(), [] ),
			],
		];
	}

	/**
	 * Migration step 1.0.0: create the initial schema
	 *
	 * Runs dbDelta over the full schema. Idempotent.
	 *
	 * @since 1.0.0
	 */
	public static function migrate_to_1_0_0() {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( PressPrimer_Flashcards_Schema::get_schema() );
	}

	/**
	 * Verify that a step's target tables (and columns) exist
	 *
	 * Existence of each table, of each named column, and - for columns
	 * listed as name => type prefix - that the column's SHOW COLUMNS type
	 * starts with the prefix (case-insensitive). Not a full definition
	 * comparison.
	 *
	 * @since 1.0.0
	 *
	 * @param array $targets Map of unprefixed table name => required columns.
	 * @return string[] Missing items ('table', 'table.column', or
	 *                  'table.column:expected-type'), empty when all present.
	 */
	private static function verify_targets( $targets ) {
		global $wpdb;

		$missing = [];

		foreach ( $targets as $table => $columns ) {
			$full_table = $wpdb->prefix . $table;

			$found = $wpdb->get_var(
				$wpdb->prepare( 'SHOW TABLES LIKE %s', $full_table )
			);

			if ( $found !== $full_table ) {
				$missing[] = $table;
				continue;
			}

			if ( empty( $columns ) ) {
				continue;
			}

			$types = [];

			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $full_table ) ) as $row ) {
				$row = (array) $row;

				if ( isset( $row['Field'] ) ) {
					$types[ (string) $row['Field'] ] = isset( $row['Type'] ) ? strtolower( (string) $row['Type'] ) : '';
				}
			}

			foreach ( $columns as $key => $value ) {
				$column   = is_int( $key ) ? (string) $value : (string) $key;
				$expected = is_int( $key ) ? '' : strtolower( (string) $value );

				if ( ! isset( $types[ $column ] ) ) {
					$missing[] = $table . '.' . $column;
					continue;
				}

				if ( '' !== $expected && 0 !== strpos( $types[ $column ], $expected ) ) {
					$missing[] = $table . '.' . $column . ':' . $expected;
				}
			}
		}

		return $missing;
	}
}

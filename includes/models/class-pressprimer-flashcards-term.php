<?php
/**
 * Category and tag model
 *
 * @package PressPrimer_Flashcards
 * @subpackage Models
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Term class
 *
 * Categories can have a parent; tags are a flat list. Both group cards, and
 * everyone who writes cards shares them. Terms are returned as typed arrays.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Term {

	/**
	 * Kinds of terms
	 *
	 * @since 1.0.0
	 * @var string[]
	 */
	const TAXONOMIES = [ 'category', 'tag' ];

	/**
	 * Separates the levels in a category's path
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const PATH_SEPARATOR = ' > ';

	/**
	 * Every term by taxonomy, loaded once per request
	 *
	 * @since 1.0.0
	 * @var array<string,array<int,array>>
	 */
	private static $loaded = [];

	/**
	 * Get a term
	 *
	 * @since 1.0.0
	 *
	 * @param int $id Term id.
	 * @return array|null
	 */
	public static function get( $id ) {
		foreach ( self::TAXONOMIES as $taxonomy ) {
			$terms = self::get_all( $taxonomy );

			if ( isset( $terms[ $id ] ) ) {
				return $terms[ $id ];
			}
		}

		return null;
	}

	/**
	 * Get every term of a kind
	 *
	 * Categories come in tree order, with their path and depth.
	 *
	 * @since 1.0.0
	 *
	 * @param string $taxonomy category or tag.
	 * @return array<int,array> Term id => term.
	 */
	public static function get_all( $taxonomy ) {
		global $wpdb;

		if ( isset( self::$loaded[ $taxonomy ] ) ) {
			return self::$loaded[ $taxonomy ];
		}

		$rows = (array) $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE taxonomy = %s ORDER BY name ASC, id ASC', PressPrimer_Flashcards_Schema::table( 'terms' ), $taxonomy ),
			ARRAY_A
		);

		$by_parent = [];

		foreach ( $rows as $row ) {
			$by_parent[ (int) $row['parent_id'] ][] = $row;
		}

		$terms = [];

		self::add_level( $by_parent, 0, '', 0, $terms );
		self::$loaded[ $taxonomy ] = $terms;

		return $terms;
	}

	/**
	 * Add one level of the tree, and the levels below it
	 *
	 * @since 1.0.0
	 *
	 * @param array[] $by_parent Rows by parent id.
	 * @param int     $parent_id Parent id.
	 * @param string  $path      Path of the parent, with a separator.
	 * @param int     $depth     Depth of this level.
	 * @param array[] $terms     Terms so far.
	 */
	private static function add_level( array $by_parent, $parent_id, $path, $depth, array &$terms ) {
		foreach ( $by_parent[ $parent_id ] ?? [] as $row ) {
			$id           = (int) $row['id'];
			$terms[ $id ] = [
				'id'          => $id,
				'taxonomy'    => $row['taxonomy'],
				'parent_id'   => (int) $row['parent_id'],
				'name'        => $row['name'],
				'description' => $row['description'],
				'created_by'  => (int) $row['created_by'],
				'path'        => $path . $row['name'],
				'depth'       => $depth,
			];

			self::add_level( $by_parent, $id, $path . $row['name'] . self::PATH_SEPARATOR, $depth + 1, $terms );
		}
	}

	/**
	 * A category with everything below it
	 *
	 * @since 1.0.0
	 *
	 * @param int $id Term id.
	 * @return int[]
	 */
	public static function get_branch( $id ) {
		$term = self::get( $id );

		if ( ! $term ) {
			return [];
		}

		$branch = [ $id ];

		// In tree order, so a parent always comes before its children.
		foreach ( self::get_all( $term['taxonomy'] ) as $other ) {
			if ( in_array( $other['parent_id'], $branch, true ) ) {
				$branch[] = $other['id'];
			}
		}

		return $branch;
	}

	/**
	 * How many cards each term has
	 *
	 * @since 1.0.0
	 *
	 * @param int $author_id Only this author's cards; 0 for all.
	 * @return array<int,int> Term id => cards.
	 */
	public static function get_card_counts( $author_id = 0 ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT ct.term_id, COUNT(*) AS cards FROM %i ct INNER JOIN %i c ON c.id = ct.card_id
				WHERE ( 0 = %d OR c.author_id = %d ) GROUP BY ct.term_id',
				PressPrimer_Flashcards_Schema::table( 'card_terms' ),
				PressPrimer_Flashcards_Schema::table( 'cards' ),
				$author_id,
				$author_id
			),
			ARRAY_A
		);

		return array_map( 'intval', array_column( (array) $rows, 'cards', 'term_id' ) );
	}

	/**
	 * Create or change a term
	 *
	 * @since 1.0.0
	 *
	 * @param array $data { id, taxonomy, name, parent_id, description }; without an id, a new term.
	 * @return array|WP_Error The saved term.
	 */
	public static function save( array $data ) {
		global $wpdb;

		$id        = absint( $data['id'] ?? 0 );
		$existing  = $id ? self::get( $id ) : null;
		$taxonomy  = $existing ? $existing['taxonomy'] : (string) ( $data['taxonomy'] ?? '' );
		$name      = self::clean_name( $taxonomy, $data['name'] ?? '' );
		$parent_id = 'category' === $taxonomy ? absint( $data['parent_id'] ?? 0 ) : 0;
		$parent    = $parent_id ? self::get( $parent_id ) : null;

		if ( '' === $name || ! in_array( $taxonomy, self::TAXONOMIES, true ) || ( $id && ! $existing ) ) {
			return new WP_Error( 'pressprimer_flashcards_missing_name', __( 'Enter a name.', 'pressprimer-flashcards' ), [ 'status' => 400 ] );
		}

		if ( $parent_id && ( ! $parent || 'category' !== $parent['taxonomy'] || in_array( $parent_id, $id ? self::get_branch( $id ) : [], true ) ) ) {
			return new WP_Error( 'pressprimer_flashcards_wrong_parent', __( 'Choose another parent category.', 'pressprimer-flashcards' ), [ 'status' => 400 ] );
		}

		$same = self::find( $taxonomy, $parent_id, $name );

		if ( $same && $same !== $id ) {
			return new WP_Error( 'pressprimer_flashcards_name_taken', __( 'This name is already in use.', 'pressprimer-flashcards' ), [ 'status' => 400 ] );
		}

		$fields = [
			'taxonomy'    => $taxonomy,
			'parent_id'   => $parent_id,
			'name'        => $name,
			'description' => PressPrimer_Flashcards_Deck::plain_text( sanitize_textarea_field( (string) ( $data['description'] ?? '' ) ) ),
		];
		$table  = PressPrimer_Flashcards_Schema::table( 'terms' );

		if ( $id ) {
			$saved = $wpdb->update( $table, $fields, [ 'id' => $id ] );
		} else {
			$saved = $wpdb->insert(
				$table,
				$fields + [
					'created_by' => get_current_user_id(),
					'created_at' => current_time( 'mysql', true ),
				]
			);
			$id    = $wpdb->insert_id;
		}

		self::$loaded = [];

		return false === $saved
			? new WP_Error( 'pressprimer_flashcards_not_saved', __( 'This could not be saved.', 'pressprimer-flashcards' ), [ 'status' => 500 ] )
			: self::get( $id );
	}

	/**
	 * Delete a term; its cards stay
	 *
	 * Categories below it move up one level. Where that level already has one
	 * of the same name, the two become one.
	 *
	 * @since 1.0.0
	 *
	 * @param int $id Term id.
	 */
	public static function delete( $id ) {
		global $wpdb;

		$term = self::get( $id );

		if ( ! $term ) {
			return;
		}

		$terms      = PressPrimer_Flashcards_Schema::table( 'terms' );
		$card_terms = PressPrimer_Flashcards_Schema::table( 'card_terms' );
		$children   = wp_list_filter( self::get_all( $term['taxonomy'] ), [ 'parent_id' => $id ] );

		$wpdb->delete( $card_terms, [ 'term_id' => $id ] );
		$wpdb->delete( $terms, [ 'id' => $id ] );
		self::$loaded = [];

		foreach ( $children as $child ) {
			self::move( $child, $term['parent_id'] );
		}

		self::$loaded = [];
	}

	/**
	 * Move a category under another parent, joining one of the same name
	 *
	 * @since 1.0.0
	 *
	 * @param array $term      Category.
	 * @param int   $parent_id New parent; 0 for the top level.
	 */
	private static function move( array $term, $parent_id ) {
		global $wpdb;

		$terms = PressPrimer_Flashcards_Schema::table( 'terms' );
		$same  = self::find( $term['taxonomy'], $parent_id, $term['name'] );

		if ( ! $same || $same === $term['id'] ) {
			$wpdb->update( $terms, [ 'parent_id' => $parent_id ], [ 'id' => $term['id'] ] );
			return;
		}

		$children   = $wpdb->get_results( $wpdb->prepare( 'SELECT id, taxonomy, name FROM %i WHERE parent_id = %d', $terms, $term['id'] ), ARRAY_A );
		$card_terms = PressPrimer_Flashcards_Schema::table( 'card_terms' );

		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i ( card_id, term_id ) SELECT card_id, %d FROM %i WHERE term_id = %d', $card_terms, $same, $card_terms, $term['id'] ) );
		$wpdb->delete( $card_terms, [ 'term_id' => $term['id'] ] );
		$wpdb->delete( $terms, [ 'id' => $term['id'] ] );

		foreach ( (array) $children as $child ) {
			$child['id'] = (int) $child['id'];
			self::move( $child, $same );
		}
	}

	/**
	 * Term ids for what a card was given
	 *
	 * A whole number is an existing term. Text is a name, or a path such as
	 * "Biology > Cells", which is created when it is new.
	 *
	 * @since 1.0.0
	 *
	 * @param string $taxonomy category or tag.
	 * @param mixed  $values   List of ids and names.
	 * @return int[]
	 */
	public static function resolve( $taxonomy, $values ) {
		$ids = [];

		foreach ( is_array( $values ) ? $values : explode( ',', is_scalar( $values ) ? (string) $values : '' ) as $value ) {
			if ( is_int( $value ) ) {
				$term = self::get( $value );
				$id   = $term && $taxonomy === $term['taxonomy'] ? $value : 0;
			} else {
				$id = is_scalar( $value ) ? self::find_or_create( $taxonomy, (string) $value ) : 0;
			}

			if ( $id ) {
				$ids[] = $id;
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Find a term by name or path, creating what is missing
	 *
	 * @since 1.0.0
	 *
	 * @param string $taxonomy category or tag.
	 * @param string $path     Name, or for categories a path.
	 * @return int Term id; 0 when the name is empty.
	 */
	private static function find_or_create( $taxonomy, $path ) {
		$id = 0;

		foreach ( 'category' === $taxonomy ? explode( '>', $path ) : [ $path ] as $part ) {
			$name = self::clean_name( $taxonomy, $part );

			if ( '' === $name ) {
				continue;
			}

			$found = self::find( $taxonomy, $id, $name );

			if ( ! $found ) {
				$saved = self::save(
					[
						'taxonomy'  => $taxonomy,
						'parent_id' => $id,
						'name'      => $name,
					]
				);
				// Someone else may have just added the same one.
				$found = is_wp_error( $saved ) ? self::find( $taxonomy, $id, $name ) : $saved['id'];
			}

			if ( ! $found ) {
				return 0;
			}

			$id = $found;
		}

		return $id;
	}

	/**
	 * Find a term by its name, ignoring case as the database does
	 *
	 * @since 1.0.0
	 *
	 * @param string $taxonomy  category or tag.
	 * @param int    $parent_id Parent id.
	 * @param string $name      Clean name.
	 * @return int Term id, or 0.
	 */
	private static function find( $taxonomy, $parent_id, $name ) {
		global $wpdb;

		// An import names the same few terms hundreds of times.
		foreach ( self::get_all( $taxonomy ) as $term ) {
			if ( $term['name'] === $name && $term['parent_id'] === $parent_id ) {
				return $term['id'];
			}
		}

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE taxonomy = %s AND parent_id = %d AND name = %s',
				PressPrimer_Flashcards_Schema::table( 'terms' ),
				$taxonomy,
				$parent_id,
				$name
			)
		);
	}

	/**
	 * A name without what separates names in lists and paths
	 *
	 * @since 1.0.0
	 *
	 * @param string $taxonomy category or tag.
	 * @param mixed  $name     Raw name.
	 * @return string
	 */
	private static function clean_name( $taxonomy, $name ) {
		$name = is_scalar( $name ) ? PressPrimer_Flashcards_Deck::plain_text( sanitize_text_field( (string) $name ) ) : '';
		$name = str_replace( 'category' === $taxonomy ? [ ',', '>' ] : ',', ' ', $name );

		return trim( mb_substr( trim( $name ), 0, 160 ) );
	}

	/**
	 * Terms of several cards
	 *
	 * @since 1.0.0
	 *
	 * @param int[] $card_ids Card ids.
	 * @return array<int,array> Card id => { categories: int[], tags: string[] }.
	 */
	public static function get_for_cards( array $card_ids ) {
		global $wpdb;

		$found = array_fill_keys(
			$card_ids,
			[
				'categories' => [],
				'tags'       => [],
			]
		);

		// In batches, so that a very large deck does not make a huge query.
		foreach ( array_chunk( $card_ids, 1000 ) as $chunk ) {
			// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- One %d for each id.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT ct.card_id, t.id, t.taxonomy, t.name FROM %i ct INNER JOIN %i t ON t.id = ct.term_id
					WHERE ct.card_id IN ( ' . implode( ', ', array_fill( 0, count( $chunk ), '%d' ) ) . ' ) ORDER BY t.name ASC',
					array_merge( [ PressPrimer_Flashcards_Schema::table( 'card_terms' ), PressPrimer_Flashcards_Schema::table( 'terms' ) ], $chunk )
				),
				ARRAY_A
			);
			// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

			foreach ( (array) $rows as $row ) {
				if ( 'category' === $row['taxonomy'] ) {
					$found[ (int) $row['card_id'] ]['categories'][] = (int) $row['id'];
				} else {
					$found[ (int) $row['card_id'] ]['tags'][] = $row['name'];
				}
			}
		}

		return $found;
	}

	/**
	 * Replace a card's categories or tags
	 *
	 * @since 1.0.0
	 *
	 * @param int    $card_id  Card id.
	 * @param string $taxonomy category or tag.
	 * @param int[]  $term_ids Term ids from resolve().
	 */
	public static function set_for_card( $card_id, $taxonomy, array $term_ids ) {
		global $wpdb;

		$card_terms = PressPrimer_Flashcards_Schema::table( 'card_terms' );
		$current    = array_map(
			'intval',
			(array) $wpdb->get_col(
				$wpdb->prepare(
					'SELECT ct.term_id FROM %i ct INNER JOIN %i t ON t.id = ct.term_id WHERE ct.card_id = %d AND t.taxonomy = %s',
					$card_terms,
					PressPrimer_Flashcards_Schema::table( 'terms' ),
					$card_id,
					$taxonomy
				)
			)
		);

		foreach ( array_diff( $current, $term_ids ) as $term_id ) {
			$wpdb->delete(
				$card_terms,
				[
					'card_id' => $card_id,
					'term_id' => $term_id,
				]
			);
		}

		foreach ( array_diff( $term_ids, $current ) as $term_id ) {
			self::add_to_card( $card_id, $term_id );
		}
	}

	/**
	 * Give a card one more term
	 *
	 * @since 1.0.0
	 *
	 * @param int $card_id Card id.
	 * @param int $term_id Term id.
	 */
	public static function add_to_card( $card_id, $term_id ) {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i ( card_id, term_id ) VALUES ( %d, %d )', PressPrimer_Flashcards_Schema::table( 'card_terms' ), $card_id, $term_id ) );
	}
}

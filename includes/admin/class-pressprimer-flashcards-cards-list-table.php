<?php
/**
 * Card library list
 *
 * @package PressPrimer_Flashcards
 * @subpackage Admin
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Cards list table class
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Cards_List_Table extends WP_List_Table {

	const PER_PAGE = 20;

	/**
	 * The decks of the cards on this page
	 *
	 * @since 1.0.0
	 * @var array<int,array[]>
	 */
	private $decks = [];

	/**
	 * Constructor
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		parent::__construct(
			[
				'singular' => 'card',
				'plural'   => 'cards',
				'ajax'     => false,
			]
		);
	}

	/**
	 * Columns
	 *
	 * @since 1.0.0
	 *
	 * @return array<string,string>
	 */
	public function get_columns() {
		$columns = [
			'cb'         => '<input type="checkbox" />',
			'front'      => __( 'Front', 'pressprimer-flashcards' ),
			'back'       => __( 'Back', 'pressprimer-flashcards' ),
			'categories' => __( 'Categories', 'pressprimer-flashcards' ),
			'tags'       => __( 'Tags', 'pressprimer-flashcards' ),
			'decks'      => __( 'Decks', 'pressprimer-flashcards' ),
			'author'     => __( 'Author', 'pressprimer-flashcards' ),
			'updated_at' => __( 'Last Updated', 'pressprimer-flashcards' ),
		];

		if ( ! current_user_can( PressPrimer_Flashcards_Capabilities::MANAGE_ALL ) ) {
			unset( $columns['author'] );
		}

		return $columns;
	}

	/**
	 * Sortable columns
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return [
			'front'      => [ 'front', false ],
			'decks'      => [ 'decks', true ],
			'updated_at' => [ 'updated_at', true ],
		];
	}

	/**
	 * Bulk actions
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		$actions    = [ 'delete' => __( 'Delete permanently', 'pressprimer-flashcards' ) ];
		$categories = [];

		foreach ( PressPrimer_Flashcards_Term::get_all( 'category' ) as $term ) {
			$categories[ 'category_' . $term['id'] ] = $term['path'];
		}

		if ( $categories ) {
			$actions[ __( 'Add to category', 'pressprimer-flashcards' ) ] = $categories;
		}

		return $actions;
	}

	/**
	 * A filter in the address
	 *
	 * @since 1.0.0
	 *
	 * @param string $key Name.
	 * @return string
	 */
	private function get_filter( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filters.
		return isset( $_REQUEST[ $key ] ) && is_scalar( $_REQUEST[ $key ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $key ] ) ) : '';
	}

	/**
	 * Load the cards for this page
	 *
	 * @since 1.0.0
	 */
	public function prepare_items() {
		$cards = PressPrimer_Flashcards_Card::query(
			[
				'author_id' => PressPrimer_Flashcards_Capabilities::get_author_scope(),
				'search'    => PressPrimer_Flashcards_Deck::plain_text( $this->get_filter( 's' ) ),
				'category'  => absint( $this->get_filter( 'category' ) ),
				'tag'       => absint( $this->get_filter( 'tag' ) ),
				'deck_id'   => (int) $this->get_filter( 'in_deck' ),
				'orderby'   => $this->get_filter( 'orderby' ),
				'order'     => $this->get_filter( 'order' ),
				'page'      => $this->get_pagenum(),
				'per_page'  => self::PER_PAGE,
			]
		);

		cache_users( array_column( $cards['items'], 'author_id' ) );

		$this->decks = PressPrimer_Flashcards_Card::get_decks( array_column( $cards['items'], 'id' ) );
		$this->items = $cards['items'];
		$this->set_pagination_args(
			[
				'total_items' => $cards['total'],
				'per_page'    => self::PER_PAGE,
			]
		);
		$this->_column_headers = [ $this->get_columns(), [], $this->get_sortable_columns(), 'front' ];
	}

	/**
	 * Shown when there are no cards
	 *
	 * @since 1.0.0
	 */
	public function no_items() {
		esc_html_e( 'No cards found. Click "Add New" to write one, or change the filters above.', 'pressprimer-flashcards' );
	}

	/**
	 * Category, tag and deck filters
	 *
	 * @since 1.0.0
	 *
	 * @param string $which top or bottom.
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}

		$menus = [
			'category' => [ __( 'Filter by category', 'pressprimer-flashcards' ), __( 'All categories', 'pressprimer-flashcards' ) ],
			'tag'      => [ __( 'Filter by tag', 'pressprimer-flashcards' ), __( 'All tags', 'pressprimer-flashcards' ) ],
		];

		echo '<div class="alignleft actions">';

		foreach ( $menus as $taxonomy => list( $label, $all ) ) {
			echo '<label class="screen-reader-text" for="pressprimer-flashcards-filter-' . esc_attr( $taxonomy ) . '">' . esc_html( $label ) . '</label>';
			echo '<select id="pressprimer-flashcards-filter-' . esc_attr( $taxonomy ) . '" name="' . esc_attr( $taxonomy ) . '"><option value="">' . esc_html( $all ) . '</option>';
			PressPrimer_Flashcards_Admin_Terms::render_options( $taxonomy, absint( $this->get_filter( $taxonomy ) ) );
			echo '</select>';
		}

		$deck_id = (int) $this->get_filter( 'in_deck' );
		$deck    = $deck_id > 0 ? PressPrimer_Flashcards_Deck::get( $deck_id ) : null;

		echo '<label class="screen-reader-text" for="pressprimer-flashcards-filter-deck">' . esc_html__( 'Filter by deck', 'pressprimer-flashcards' ) . '</label>';
		echo '<select id="pressprimer-flashcards-filter-deck" name="in_deck"><option value="">' . esc_html__( 'In any deck or none', 'pressprimer-flashcards' ) . '</option>';
		echo '<option value="-1"' . selected( $deck_id, -1, false ) . '>' . esc_html__( 'Not in a deck', 'pressprimer-flashcards' ) . '</option>';

		// The deck list links here with its own deck chosen.
		if ( $deck && PressPrimer_Flashcards_Capabilities::can_edit_deck( $deck ) ) {
			echo '<option value="' . (int) $deck_id . '" selected>' . esc_html( $deck['title'] ) . '</option>';
		}

		echo '</select>';
		submit_button( __( 'Filter', 'pressprimer-flashcards' ), '', 'filter_action', false );
		echo '</div>';
	}

	/**
	 * Checkbox column
	 *
	 * @since 1.0.0
	 *
	 * @param array $card Card.
	 * @return string
	 */
	protected function column_cb( $card ) {
		/* translators: %s: card front */
		return '<label class="screen-reader-text" for="card-' . (int) $card['id'] . '">' . esc_html( sprintf( __( 'Select %s', 'pressprimer-flashcards' ), PressPrimer_Flashcards_Card::excerpt( $card['front'] ) ) ) . '</label><input type="checkbox" id="card-' . (int) $card['id'] . '" name="cards[]" value="' . (int) $card['id'] . '" />';
	}

	/**
	 * Front column with its actions
	 *
	 * @since 1.0.0
	 *
	 * @param array $card Card.
	 * @return string
	 */
	protected function column_front( $card ) {
		$front  = PressPrimer_Flashcards_Card::excerpt( $card['front'] );
		$edit   = PressPrimer_Flashcards_Admin::get_card_url( $card['id'] );
		$delete = wp_nonce_url( add_query_arg( 'action', 'delete', $edit ), 'pressprimer_flashcards_delete_card_' . $card['id'] );

		return '<strong><a class="row-title" data-math href="' . esc_url( $edit ) . '">' . esc_html( $front ) . '</a></strong>' . $this->row_actions(
			[
				'edit'   => '<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'pressprimer-flashcards' ) . '</a>',
				'delete' => '<a class="submitdelete" data-delete-card="' . esc_attr( $front ) . '" href="' . esc_url( $delete ) . '">' . esc_html__( 'Delete', 'pressprimer-flashcards' ) . '</a>',
			]
		);
	}

	/**
	 * Every other column
	 *
	 * @since 1.0.0
	 *
	 * @param array  $card   Card.
	 * @param string $column Column name.
	 * @return string
	 */
	protected function column_default( $card, $column ) {
		switch ( $column ) {
			case 'back':
				return '<span data-math>' . esc_html( PressPrimer_Flashcards_Card::excerpt( $card['back'] ) ) . '</span>';

			case 'categories':
				$paths = array_intersect_key( array_column( PressPrimer_Flashcards_Term::get_all( 'category' ), 'path', 'id' ), array_flip( $card['categories'] ) );
				return $paths ? esc_html( implode( ', ', $paths ) ) : '-';

			case 'tags':
				return $card['tags'] ? esc_html( implode( ', ', $card['tags'] ) ) : '-';

			case 'decks':
				$links = [];

				foreach ( $this->decks[ $card['id'] ] as $deck ) {
					if ( PressPrimer_Flashcards_Capabilities::can_edit_deck( $deck ) ) {
						$links[] = '<a href="' . esc_url( PressPrimer_Flashcards_Admin::get_deck_url( $deck['id'] ) ) . '">' . esc_html( $deck['title'] ) . '</a>';
					}
				}

				return $links ? implode( ', ', $links ) : '-';

			case 'author':
				$author = get_userdata( $card['author_id'] );
				return esc_html( $author ? $author->display_name : '-' );

			case 'updated_at':
				return esc_html( wp_date( get_option( 'date_format' ), strtotime( $card['updated_at'] . ' UTC' ) ) );
		}

		return '';
	}
}

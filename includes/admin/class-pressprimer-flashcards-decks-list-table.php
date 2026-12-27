<?php
/**
 * Decks list table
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
 * Decks list table class
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Decks_List_Table extends WP_List_Table {

	const PER_PAGE = 20;

	/**
	 * Constructor
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		parent::__construct(
			[
				'singular' => 'deck',
				'plural'   => 'decks',
				'ajax'     => false,
			]
		);
	}

	/**
	 * Status names
	 *
	 * @since 1.0.0
	 *
	 * @return array<string,string>
	 */
	public static function get_statuses() {
		return [
			'draft'     => __( 'Draft', 'pressprimer-flashcards' ),
			'published' => __( 'Published', 'pressprimer-flashcards' ),
			'private'   => __( 'Private', 'pressprimer-flashcards' ),
		];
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
			'title'      => __( 'Title', 'pressprimer-flashcards' ),
			'status'     => __( 'Status', 'pressprimer-flashcards' ),
			'card_count' => __( 'Cards', 'pressprimer-flashcards' ),
			'shortcode'  => __( 'Shortcode', 'pressprimer-flashcards' ),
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
			'title'      => [ 'title', false ],
			'status'     => [ 'status', false ],
			'card_count' => [ 'card_count', true ],
			'updated_at' => [ 'updated_at', true ],
		];
	}

	/**
	 * Bulk actions
	 *
	 * @since 1.0.0
	 *
	 * @return array<string,string>
	 */
	protected function get_bulk_actions() {
		return [ 'delete' => __( 'Delete permanently', 'pressprimer-flashcards' ) ];
	}

	/**
	 * Load the decks for this page
	 *
	 * @since 1.0.0
	 */
	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters.
		$status = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : '';
		$search = isset( $_REQUEST['s'] ) ? PressPrimer_Flashcards_Deck::plain_text( sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) ) : '';
		$sort   = isset( $_REQUEST['orderby'] ) ? sanitize_key( wp_unslash( $_REQUEST['orderby'] ) ) : '';
		$order  = isset( $_REQUEST['order'] ) ? sanitize_key( wp_unslash( $_REQUEST['order'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$decks = PressPrimer_Flashcards_Deck::query(
			[
				'author_id' => PressPrimer_Flashcards_Capabilities::get_author_scope(),
				'status'    => $status,
				'search'    => $search,
				'orderby'   => $sort,
				'order'     => $order,
				'page'      => $this->get_pagenum(),
				'per_page'  => self::PER_PAGE,
			]
		);

		cache_users( array_column( $decks['items'], 'author_id' ) );

		$this->items = $decks['items'];
		$this->set_pagination_args(
			[
				'total_items' => $decks['total'],
				'per_page'    => self::PER_PAGE,
			]
		);
		$this->_column_headers = [ $this->get_columns(), [], $this->get_sortable_columns(), 'title' ];
	}

	/**
	 * Shown when there are no decks
	 *
	 * @since 1.0.0
	 */
	public function no_items() {
		esc_html_e( 'No decks found. Click "Add New" to make one, or change the filters above.', 'pressprimer-flashcards' );
	}

	/**
	 * Status filter
	 *
	 * @since 1.0.0
	 *
	 * @param string $which top or bottom.
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter.
		$current = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : '';

		echo '<div class="alignleft actions"><label class="screen-reader-text" for="pressprimer-flashcards-filter-status">' . esc_html__( 'Filter by status', 'pressprimer-flashcards' ) . '</label>';
		echo '<select id="pressprimer-flashcards-filter-status" name="status"><option value="">' . esc_html__( 'All statuses', 'pressprimer-flashcards' ) . '</option>';

		foreach ( self::get_statuses() as $status => $label ) {
			echo '<option value="' . esc_attr( $status ) . '"' . selected( $current, $status, false ) . '>' . esc_html( $label ) . '</option>';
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
	 * @param array $deck Deck.
	 * @return string
	 */
	protected function column_cb( $deck ) {
		/* translators: %s: deck title */
		return '<label class="screen-reader-text" for="deck-' . (int) $deck['id'] . '">' . esc_html( sprintf( __( 'Select %s', 'pressprimer-flashcards' ), $deck['title'] ) ) . '</label><input type="checkbox" id="deck-' . (int) $deck['id'] . '" name="decks[]" value="' . (int) $deck['id'] . '" />';
	}

	/**
	 * Title column with its actions
	 *
	 * @since 1.0.0
	 *
	 * @param array $deck Deck.
	 * @return string
	 */
	protected function column_title( $deck ) {
		$edit    = PressPrimer_Flashcards_Admin::get_deck_url( $deck['id'] );
		$actions = [ 'edit' => '<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'pressprimer-flashcards' ) . '</a>' ];

		foreach (
			[
				'duplicate' => __( 'Duplicate', 'pressprimer-flashcards' ),
				'export'    => __( 'Export CSV', 'pressprimer-flashcards' ),
				'delete'    => __( 'Delete', 'pressprimer-flashcards' ),
			] as $action => $label
		) {
			if ( 'export' === $action ) {
				// The browser builds the file, so there is no address to visit.
				if ( $deck['card_count'] ) {
					$actions[ $action ] = '<button type="button" class="button-link" data-export-deck="' . (int) $deck['id'] . '">' . esc_html( $label ) . '</button>';
				}
				continue;
			}

			$url = wp_nonce_url( add_query_arg( 'action', $action, remove_query_arg( 'action', $edit ) ), 'pressprimer_flashcards_' . $action . '_' . $deck['id'] );

			$actions[ $action ] = '<a href="' . esc_url( $url ) . '"' . ( 'delete' === $action ? ' class="submitdelete" data-delete-deck="' . esc_attr( $deck['title'] ) . '"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}

		return '<strong><a class="row-title" href="' . esc_url( $edit ) . '">' . esc_html( $deck['title'] ) . '</a></strong>' . $this->row_actions( $actions );
	}

	/**
	 * Every other column
	 *
	 * @since 1.0.0
	 *
	 * @param array  $deck   Deck.
	 * @param string $column Column name.
	 * @return string
	 */
	protected function column_default( $deck, $column ) {
		switch ( $column ) {
			case 'status':
				return '<span class="pressprimer-flashcards-status pressprimer-flashcards-status--' . esc_attr( $deck['status'] ) . '">' . esc_html( self::get_statuses()[ $deck['status'] ] ?? $deck['status'] ) . '</span>';

			case 'card_count':
				$url = add_query_arg(
					[
						'page'    => PressPrimer_Flashcards_Admin::CARDS_PAGE,
						'in_deck' => $deck['id'],
					],
					admin_url( 'admin.php' )
				);
				return '<a href="' . esc_url( $url ) . '">' . esc_html( number_format_i18n( $deck['card_count'] ) ) . '</a>';

			case 'shortcode':
				return '<code>[pressprimer_flashcards_deck id="' . (int) $deck['id'] . '"]</code>';

			case 'author':
				$author = get_userdata( $deck['author_id'] );
				return esc_html( $author ? $author->display_name : '-' );

			case 'updated_at':
				return esc_html( wp_date( get_option( 'date_format' ), strtotime( $deck['updated_at'] . ' UTC' ) ) );
		}

		return '';
	}
}

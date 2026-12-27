<?php
/**
 * Category and tag list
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
 * Terms list table class
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Terms_List_Table extends WP_List_Table {

	const PER_PAGE = 50;

	/**
	 * Category or tag
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private $taxonomy;

	/**
	 * Constructor
	 *
	 * @since 1.0.0
	 *
	 * @param string $taxonomy category or tag.
	 */
	public function __construct( $taxonomy ) {
		$this->taxonomy = $taxonomy;

		parent::__construct(
			[
				'singular' => 'term',
				'plural'   => 'terms',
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
		return [
			'cb'          => '<input type="checkbox" />',
			'name'        => __( 'Name', 'pressprimer-flashcards' ),
			'description' => __( 'Description', 'pressprimer-flashcards' ),
			'cards'       => __( 'Cards', 'pressprimer-flashcards' ),
		];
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
			'name'  => [ 'name', false ],
			'cards' => [ 'cards', true ],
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
		return [ 'delete' => __( 'Delete', 'pressprimer-flashcards' ) ];
	}

	/**
	 * Load the terms for this page
	 *
	 * @since 1.0.0
	 */
	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters.
		$search = isset( $_REQUEST['s'] ) ? PressPrimer_Flashcards_Deck::plain_text( sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) ) : '';
		$sort   = isset( $_REQUEST['orderby'] ) ? sanitize_key( wp_unslash( $_REQUEST['orderby'] ) ) : '';
		$desc   = isset( $_REQUEST['order'] ) && 'desc' === $_REQUEST['order'];
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$counts = PressPrimer_Flashcards_Term::get_card_counts( PressPrimer_Flashcards_Capabilities::get_author_scope() );
		$terms  = [];

		foreach ( PressPrimer_Flashcards_Term::get_all( $this->taxonomy ) as $term ) {
			if ( '' === $search || false !== mb_stripos( $term['name'], $search ) ) {
				$terms[] = $term + [ 'cards' => $counts[ $term['id'] ] ?? 0 ];
			}
		}

		// Without a choice, categories stay in tree order.
		if ( in_array( $sort, [ 'name', 'cards' ], true ) ) {
			$terms = wp_list_sort( $terms, $sort, $desc ? 'DESC' : 'ASC' );
		}

		$this->items = array_slice( $terms, ( $this->get_pagenum() - 1 ) * self::PER_PAGE, self::PER_PAGE );
		$this->set_pagination_args(
			[
				'total_items' => count( $terms ),
				'per_page'    => self::PER_PAGE,
			]
		);
		$this->_column_headers = [ $this->get_columns(), [], $this->get_sortable_columns(), 'name' ];
	}

	/**
	 * Shown when there are none
	 *
	 * @since 1.0.0
	 */
	public function no_items() {
		if ( 'category' === $this->taxonomy ) {
			esc_html_e( 'No categories found.', 'pressprimer-flashcards' );
		} else {
			esc_html_e( 'No tags found.', 'pressprimer-flashcards' );
		}
	}

	/**
	 * Checkbox column
	 *
	 * @since 1.0.0
	 *
	 * @param array $term Term.
	 * @return string
	 */
	protected function column_cb( $term ) {
		if ( ! PressPrimer_Flashcards_Capabilities::can_edit_term( $term ) ) {
			return '';
		}

		/* translators: %s: category or tag name */
		return '<label class="screen-reader-text" for="term-' . (int) $term['id'] . '">' . esc_html( sprintf( __( 'Select %s', 'pressprimer-flashcards' ), $term['name'] ) ) . '</label><input type="checkbox" id="term-' . (int) $term['id'] . '" name="terms[]" value="' . (int) $term['id'] . '" />';
	}

	/**
	 * Name column with its actions
	 *
	 * @since 1.0.0
	 *
	 * @param array $term Term.
	 * @return string
	 */
	protected function column_name( $term ) {
		$name = esc_html( str_repeat( '— ', $term['depth'] ) . $term['name'] );

		// Shared, so people can use each other's but not change them.
		if ( ! PressPrimer_Flashcards_Capabilities::can_edit_term( $term ) ) {
			return '<strong>' . $name . '</strong>';
		}

		$args    = [ 'term' => $term['id'] ];
		$edit    = PressPrimer_Flashcards_Admin_Terms::get_url( $this->taxonomy, [ 'action' => 'edit' ] + $args );
		$delete  = wp_nonce_url( PressPrimer_Flashcards_Admin_Terms::get_url( $this->taxonomy, [ 'action' => 'delete' ] + $args ), 'pressprimer_flashcards_delete_term_' . $term['id'] );
		$confirm = __( 'Delete this? Its cards stay in your library.', 'pressprimer-flashcards' );

		return '<strong><a class="row-title" href="' . esc_url( $edit ) . '">' . $name . '</a></strong>' . $this->row_actions(
			[
				'edit'   => '<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'pressprimer-flashcards' ) . '</a>',
				'delete' => '<a class="submitdelete" href="' . esc_url( $delete ) . '" onclick="return confirm( \'' . esc_js( $confirm ) . '\' )">' . esc_html__( 'Delete', 'pressprimer-flashcards' ) . '</a>',
			]
		);
	}

	/**
	 * Every other column
	 *
	 * @since 1.0.0
	 *
	 * @param array  $term   Term.
	 * @param string $column Column name.
	 * @return string
	 */
	protected function column_default( $term, $column ) {
		if ( 'cards' === $column ) {
			$url = add_query_arg(
				[
					'page'          => PressPrimer_Flashcards_Admin::CARDS_PAGE,
					$this->taxonomy => $term['id'],
				],
				admin_url( 'admin.php' )
			);

			return '<a href="' . esc_url( $url ) . '">' . esc_html( number_format_i18n( $term['cards'] ) ) . '</a>';
		}

		return esc_html( $term[ $column ] ?? '' );
	}
}

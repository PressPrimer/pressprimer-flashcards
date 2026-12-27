<?php
/**
 * Categories and Tags screens
 *
 * @package PressPrimer_Flashcards
 * @subpackage Admin
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin terms class
 *
 * A form next to a list, like WordPress's own category screen.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Admin_Terms {

	const PAGES = [
		'category' => 'pressprimer-flashcards-categories',
		'tag'      => 'pressprimer-flashcards-tags',
	];

	/**
	 * Which screen this is: category or tag
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private $taxonomy;

	/**
	 * Why the form could not be saved
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private $problem = '';

	/**
	 * Constructor
	 *
	 * @since 1.0.0
	 *
	 * @param string $taxonomy category or tag.
	 */
	public function __construct( $taxonomy ) {
		$this->taxonomy = $taxonomy;
	}

	/**
	 * Address of a screen
	 *
	 * @since 1.0.0
	 *
	 * @param string $taxonomy category or tag.
	 * @param array  $args     More query arguments.
	 * @return string
	 */
	public static function get_url( $taxonomy, array $args = [] ) {
		return add_query_arg( [ 'page' => self::PAGES[ $taxonomy ] ] + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Words for each screen
	 *
	 * @since 1.0.0
	 *
	 * @return array<string,string>
	 */
	private function get_labels() {
		return 'category' === $this->taxonomy
			? [
				'title'  => __( 'Categories', 'pressprimer-flashcards' ),
				'add'    => __( 'Add New Category', 'pressprimer-flashcards' ),
				'edit'   => __( 'Edit Category', 'pressprimer-flashcards' ),
				'update' => __( 'Update Category', 'pressprimer-flashcards' ),
				'intro'  => __( 'Categories group your cards by subject. Use them to find cards for a new deck and to compare results in reports.', 'pressprimer-flashcards' ),
			]
			: [
				'title'  => __( 'Tags', 'pressprimer-flashcards' ),
				'add'    => __( 'Add New Tag', 'pressprimer-flashcards' ),
				'edit'   => __( 'Edit Tag', 'pressprimer-flashcards' ),
				'update' => __( 'Update Tag', 'pressprimer-flashcards' ),
				'intro'  => __( 'Tags are short labels for details that cut across categories, such as a chapter or a skill. You can also type new tags while you write cards.', 'pressprimer-flashcards' ),
			];
	}

	/**
	 * Save or delete, then return to the list
	 *
	 * Runs before the screen prints anything.
	 *
	 * @since 1.0.0
	 */
	public function handle_actions() {
		if ( isset( $_POST['pressprimer_flashcards_term'] ) ) {
			check_admin_referer( 'pressprimer_flashcards_save_term' );

			$values = map_deep( wp_unslash( (array) $_POST['pressprimer_flashcards_term'] ), 'sanitize_textarea_field' );
			$term   = PressPrimer_Flashcards_Term::get( absint( $values['id'] ?? 0 ) );

			if ( ! empty( $values['id'] ) && ( ! $term || ! PressPrimer_Flashcards_Capabilities::can_edit_term( $term ) ) ) {
				wp_die( esc_html__( 'You can’t change this.', 'pressprimer-flashcards' ), '', [ 'response' => 403 ] );
			}

			$saved = PressPrimer_Flashcards_Term::save( [ 'taxonomy' => $this->taxonomy ] + $values );

			if ( is_wp_error( $saved ) ) {
				$this->problem = $saved->get_error_message();
				return;
			}

			$this->go_back( $term ? 'updated' : 'added', 1 );
		}

		$action = PressPrimer_Flashcards_Admin::get_action();

		if ( 'delete' !== $action ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Checked below, once the kind of request is known.
		$id  = isset( $_REQUEST['term'] ) ? absint( $_REQUEST['term'] ) : 0;
		$ids = isset( $_REQUEST['terms'] ) ? array_map( 'absint', (array) wp_unslash( $_REQUEST['terms'] ) ) : [];
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( $id ) {
			check_admin_referer( 'pressprimer_flashcards_delete_term_' . $id );
			$ids = [ $id ];
		} else {
			check_admin_referer( 'bulk-terms' );
		}

		$done = 0;

		foreach ( $ids as $id ) {
			$term = PressPrimer_Flashcards_Term::get( $id );

			if ( $term && PressPrimer_Flashcards_Capabilities::can_edit_term( $term ) ) {
				PressPrimer_Flashcards_Term::delete( $id );
				++$done;
			}
		}

		$this->go_back( 'deleted', $done );
	}

	/**
	 * Return to the list with a message
	 *
	 * @since 1.0.0
	 *
	 * @param string $done  What happened.
	 * @param int    $count How many.
	 */
	private function go_back( $done, $count ) {
		wp_safe_redirect( self::get_url( $this->taxonomy, compact( 'done', 'count' ) ) );
		exit;
	}

	/**
	 * Print the screen
	 *
	 * @since 1.0.0
	 */
	public function render() {
		$labels = $this->get_labels();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
		$term = 'edit' === PressPrimer_Flashcards_Admin::get_action() && isset( $_GET['term'] ) ? PressPrimer_Flashcards_Term::get( absint( $_GET['term'] ) ) : null;

		if ( $term && ( $this->taxonomy !== $term['taxonomy'] || ! PressPrimer_Flashcards_Capabilities::can_edit_term( $term ) ) ) {
			$term = null;
		}

		echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html( $term ? $labels['edit'] : $labels['title'] ) . '</h1><hr class="wp-header-end">';
		$this->render_notice();

		if ( $term ) {
			echo '<div class="form-wrap pressprimer-flashcards-term-form">';
			$this->render_form( $term );
			echo '</div></div>';
			return;
		}

		$table = new PressPrimer_Flashcards_Terms_List_Table( $this->taxonomy );
		$table->prepare_items();

		echo '<p>' . esc_html( $labels['intro'] ) . '</p>';
		echo '<form method="get" class="search-form"><input type="hidden" name="page" value="' . esc_attr( self::PAGES[ $this->taxonomy ] ) . '">';
		$table->search_box( 'category' === $this->taxonomy ? __( 'Search Categories', 'pressprimer-flashcards' ) : __( 'Search Tags', 'pressprimer-flashcards' ), 'pressprimer-flashcards-terms' );
		echo '</form><div id="col-container" class="wp-clearfix"><div id="col-left"><div class="col-wrap"><div class="form-wrap"><h2>' . esc_html( $labels['add'] ) . '</h2>';
		$this->render_form();
		echo '</div></div></div><div id="col-right"><div class="col-wrap"><form method="post">';
		$table->display();
		echo '</form></div></div></div></div>';
	}

	/**
	 * Print the form for a new or existing term
	 *
	 * @since 1.0.0
	 *
	 * @param array|null $term Term to edit.
	 */
	private function render_form( $term = null ) {
		$labels = $this->get_labels();
		$values = $term ? $term : [];

		if ( '' !== $this->problem ) {
			// What was typed comes back, so nothing has to be typed again.
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- handle_actions() checked it.
			$values = map_deep( wp_unslash( (array) ( $_POST['pressprimer_flashcards_term'] ?? [] ) ), 'sanitize_textarea_field' ) + $values;
		}

		$args = $term ? [
			'action' => 'edit',
			'term'   => $term['id'],
		] : [];

		echo '<form method="post" action="' . esc_url( self::get_url( $this->taxonomy, $args ) ) . '">';
		wp_nonce_field( 'pressprimer_flashcards_save_term' );
		echo '<input type="hidden" name="pressprimer_flashcards_term[id]" value="' . (int) ( $term['id'] ?? 0 ) . '">';
		echo '<div class="form-field form-required"><label for="pressprimer-flashcards-term-name">' . esc_html__( 'Name', 'pressprimer-flashcards' ) . '</label>';
		echo '<input type="text" id="pressprimer-flashcards-term-name" name="pressprimer_flashcards_term[name]" maxlength="160" required value="' . esc_attr( $values['name'] ?? '' ) . '"></div>';

		if ( 'category' === $this->taxonomy ) {
			echo '<div class="form-field"><label for="pressprimer-flashcards-term-parent">' . esc_html__( 'Parent Category', 'pressprimer-flashcards' ) . '</label>';
			echo '<select id="pressprimer-flashcards-term-parent" name="pressprimer_flashcards_term[parent_id]"><option value="0">' . esc_html__( 'None', 'pressprimer-flashcards' ) . '</option>';
			self::render_options( 'category', absint( $values['parent_id'] ?? 0 ), $term ? PressPrimer_Flashcards_Term::get_branch( $term['id'] ) : [] );
			echo '</select><p>' . esc_html__( 'Optional. For example, Cells could sit under Biology.', 'pressprimer-flashcards' ) . '</p></div>';
		}

		echo '<div class="form-field"><label for="pressprimer-flashcards-term-description">' . esc_html__( 'Description', 'pressprimer-flashcards' ) . '</label>';
		echo '<textarea id="pressprimer-flashcards-term-description" name="pressprimer_flashcards_term[description]" rows="4">' . esc_textarea( $values['description'] ?? '' ) . '</textarea>';
		echo '<p>' . esc_html__( 'Optional. Only people who write cards see it.', 'pressprimer-flashcards' ) . '</p></div><p class="submit">';
		submit_button( $term ? $labels['update'] : $labels['add'], 'primary', 'save', false );

		if ( $term ) {
			echo ' <a class="button" href="' . esc_url( self::get_url( $this->taxonomy ) ) . '">' . esc_html__( 'Cancel', 'pressprimer-flashcards' ) . '</a>';
		}

		echo '</p></form>';
	}

	/**
	 * Print the options of a category or tag menu
	 *
	 * @since 1.0.0
	 *
	 * @param string $taxonomy category or tag.
	 * @param int    $selected Selected term.
	 * @param int[]  $except   Terms to leave out.
	 */
	public static function render_options( $taxonomy, $selected = 0, array $except = [] ) {
		foreach ( PressPrimer_Flashcards_Term::get_all( $taxonomy ) as $term ) {
			if ( ! in_array( $term['id'], $except, true ) ) {
				echo '<option value="' . (int) $term['id'] . '"' . selected( $selected, $term['id'], false ) . '>' . esc_html( str_repeat( "\u{00a0}\u{00a0}\u{00a0}", $term['depth'] ) . $term['name'] ) . '</option>';
			}
		}
	}

	/**
	 * Say what the last action did, or why it failed
	 *
	 * @since 1.0.0
	 */
	private function render_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only chooses a message.
		$done  = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		$count = isset( $_GET['count'] ) ? absint( $_GET['count'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$messages = [
			'added'   => 'category' === $this->taxonomy ? __( 'Category added.', 'pressprimer-flashcards' ) : __( 'Tag added.', 'pressprimer-flashcards' ),
			'updated' => 'category' === $this->taxonomy ? __( 'Category updated.', 'pressprimer-flashcards' ) : __( 'Tag updated.', 'pressprimer-flashcards' ),
			'deleted' => 'category' === $this->taxonomy
				/* translators: %s: number of categories */
				? sprintf( _n( '%s category deleted. Its cards are still in your library.', '%s categories deleted. Their cards are still in your library.', $count, 'pressprimer-flashcards' ), number_format_i18n( $count ) )
				/* translators: %s: number of tags */
				: sprintf( _n( '%s tag deleted. Its cards are still in your library.', '%s tags deleted. Their cards are still in your library.', $count, 'pressprimer-flashcards' ), number_format_i18n( $count ) ),
		];

		if ( '' === $this->problem && ( ! $count || ! isset( $messages[ $done ] ) ) ) {
			return;
		}

		wp_admin_notice(
			esc_html( '' !== $this->problem ? $this->problem : $messages[ $done ] ),
			[
				'type'        => '' !== $this->problem ? 'error' : 'success',
				'dismissible' => true,
			]
		);
	}
}

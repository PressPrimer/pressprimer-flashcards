<?php
/**
 * Admin menu and screens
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
 * Admin class
 *
 * Adds the menu and prints a container per screen; React renders the rest.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Admin {

	const HANDLE        = 'pressprimer-flashcards-admin';
	const MAIN_PAGE     = 'pressprimer-flashcards';
	const DECKS_PAGE    = 'pressprimer-flashcards-decks';
	const REPORTS_PAGE  = 'pressprimer-flashcards-reports';
	const SETTINGS_PAGE = 'pressprimer-flashcards-settings';

	/**
	 * Screen names by page hook
	 *
	 * @since 1.0.0
	 * @var array<string,string>
	 */
	private $screens = [];

	/**
	 * Register hooks
	 *
	 * @since 1.0.0
	 */
	public function init() {
		add_action( 'admin_menu', [ $this, 'add_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
		add_filter( 'plugin_action_links_' . PRESSPRIMER_FLASHCARDS_PLUGIN_BASENAME, [ $this, 'add_action_links' ] );
	}

	/**
	 * Add the menu
	 *
	 * @since 1.0.0
	 */
	public function add_menu() {
		// Administrators hold both deck capabilities unless a site changed them.
		$author_cap = current_user_can( PressPrimer_Flashcards_Capabilities::MANAGE_ALL )
			? PressPrimer_Flashcards_Capabilities::MANAGE_ALL
			: PressPrimer_Flashcards_Capabilities::MANAGE_OWN;

		$name = __( 'Flashcards', 'pressprimer-flashcards' );
		$hook = add_menu_page(
			$name,
			$name,
			$author_cap,
			self::MAIN_PAGE,
			[ $this, 'render' ],
			$this->get_menu_icon(),
			33 // Below PressPrimer Quiz (30), Assignment (31) and Certificate (32).
		);

		$this->screens[ $hook ] = 'dashboard';

		// The first submenu replaces the repeated top-level link.
		$pages = [
			'dashboard' => [ self::MAIN_PAGE, __( 'Dashboard', 'pressprimer-flashcards' ), $author_cap ],
			'decks'     => [ self::DECKS_PAGE, __( 'Decks', 'pressprimer-flashcards' ), $author_cap ],
			'reports'   => [ self::REPORTS_PAGE, __( 'Reports', 'pressprimer-flashcards' ), $author_cap ],
			'settings'  => [ self::SETTINGS_PAGE, __( 'Settings', 'pressprimer-flashcards' ), PressPrimer_Flashcards_Capabilities::MANAGE_SETTINGS ],
		];

		foreach ( $pages as $screen => list( $slug, $label, $capability ) ) {
			$hook = add_submenu_page( self::MAIN_PAGE, $label, $label, $capability, $slug, [ $this, 'decks' === $screen ? 'render_decks' : 'render' ] );

			if ( $hook ) {
				$this->screens[ $hook ] = $screen;

				if ( 'decks' === $screen ) {
					add_action( 'load-' . $hook, [ $this, 'handle_deck_actions' ] );
				}
			}
		}
	}

	/**
	 * Address of a deck's editor
	 *
	 * @since 1.0.0
	 *
	 * @param int $deck_id Deck id; 0 for a new deck.
	 * @return string
	 */
	public static function get_deck_url( $deck_id = 0 ) {
		return admin_url( 'admin.php?page=' . self::DECKS_PAGE . ( $deck_id ? '&action=edit&deck=' . absint( $deck_id ) : '&action=new' ) );
	}

	/**
	 * The action in the address, such as edit
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private function get_action() {
		// Filtering must never run a bulk action left selected in the menu.
		if ( ! empty( $_REQUEST['filter_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checks for presence.
			return '';
		}

		foreach ( [ 'action', 'action2' ] as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Changes check their own nonce.
			$action = isset( $_REQUEST[ $key ] ) ? sanitize_key( wp_unslash( $_REQUEST[ $key ] ) ) : '';

			if ( ! in_array( $action, [ '', '-1' ], true ) ) {
				return $action;
			}
		}

		return '';
	}

	/**
	 * Duplicate or delete decks from the list, then return to it
	 *
	 * @since 1.0.0
	 */
	public function handle_deck_actions() {
		$action = $this->get_action();

		if ( ! in_array( $action, [ 'duplicate', 'delete' ], true ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Checked below, once the kind of request is known.
		$deck_id = isset( $_REQUEST['deck'] ) ? absint( $_REQUEST['deck'] ) : 0;
		$ids     = isset( $_REQUEST['decks'] ) ? array_map( 'absint', (array) wp_unslash( $_REQUEST['decks'] ) ) : [];
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( $deck_id ) {
			check_admin_referer( 'pressprimer_flashcards_' . $action . '_' . $deck_id );
			$ids = [ $deck_id ];
		} else {
			check_admin_referer( 'bulk-decks' );
		}

		$done = 0;

		foreach ( $ids as $id ) {
			$deck = PressPrimer_Flashcards_Deck::get( $id );

			if ( ! $deck || ! PressPrimer_Flashcards_Capabilities::can_edit_deck( $deck ) ) {
				continue;
			}

			if ( 'delete' === $action ) {
				PressPrimer_Flashcards_Deck::delete( $id );
				++$done;
			} elseif ( ! is_wp_error( PressPrimer_Flashcards_Deck::duplicate( $deck, get_current_user_id() ) ) ) {
				++$done;
			}
		}

		wp_safe_redirect(
			add_query_arg(
				[
					'page'  => self::DECKS_PAGE,
					'done'  => $action,
					'count' => $done,
				],
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Print the deck list, or the container for the editor
	 *
	 * @since 1.0.0
	 */
	public function render_decks() {
		if ( in_array( $this->get_action(), [ 'new', 'edit' ], true ) ) {
			$this->render();
			return;
		}

		$table = new PressPrimer_Flashcards_Decks_List_Table();
		$table->prepare_items();

		echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Decks', 'pressprimer-flashcards' ) . '</h1> <a href="' . esc_url( self::get_deck_url() ) . '" class="page-title-action">' . esc_html__( 'Add New', 'pressprimer-flashcards' ) . '</a><hr class="wp-header-end"><div id="pressprimer-flashcards-prompt"></div>';
		$this->render_deck_notice();
		echo '<form method="get" id="pressprimer-flashcards-decks"><input type="hidden" name="page" value="' . esc_attr( self::DECKS_PAGE ) . '">';
		$table->search_box( __( 'Search Decks', 'pressprimer-flashcards' ), 'pressprimer-flashcards-decks' );
		$table->display();
		echo '</form><div id="pressprimer-flashcards-admin"></div></div>';
	}

	/**
	 * Say what the last action did
	 *
	 * @since 1.0.0
	 */
	private function render_deck_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only chooses a message.
		$done  = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		$count = isset( $_GET['count'] ) ? absint( $_GET['count'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! $count || ! in_array( $done, [ 'delete', 'duplicate' ], true ) ) {
			return;
		}

		$text = 'delete' === $done
			/* translators: %s: number of decks */
			? _n( '%s deck deleted.', '%s decks deleted.', $count, 'pressprimer-flashcards' )
			/* translators: %s: number of decks */
			: _n( '%s deck duplicated. The copy is a draft.', '%s decks duplicated. The copies are drafts.', $count, 'pressprimer-flashcards' );

		wp_admin_notice(
			esc_html( sprintf( $text, number_format_i18n( $count ) ) ),
			[
				'type'        => 'success',
				'dismissible' => true,
			]
		);
	}

	/**
	 * Print the container React renders into
	 *
	 * @since 1.0.0
	 */
	public function render() {
		// The heading is where WordPress puts other plugins' notices.
		echo '<div class="wrap pressprimer-flashcards-wrap"><h1 class="screen-reader-text">' . esc_html( get_admin_page_title() ) . '</h1><hr class="wp-header-end"><div id="pressprimer-flashcards-prompt"></div><div id="pressprimer-flashcards-admin"></div></div>';
	}

	/**
	 * Load the admin app on this plugin's screens
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook Current page hook.
	 */
	public function enqueue( $hook ) {
		$asset_file = PRESSPRIMER_FLASHCARDS_PLUGIN_DIR . 'build/admin.asset.php';

		if ( ! isset( $this->screens[ $hook ] ) || ! file_exists( $asset_file ) ) {
			return;
		}

		$asset      = require $asset_file;
		$can_upload = current_user_can( 'upload_files' );
		$screen     = $this->screens[ $hook ];
		$user_id    = get_current_user_id();

		if ( 'decks' === $screen ) {
			$screen = in_array( $this->get_action(), [ 'new', 'edit' ], true ) ? 'editor' : 'decks';
		}

		if ( 'editor' === $screen && $can_upload ) {
			wp_enqueue_media();
		}

		wp_enqueue_style( self::HANDLE . '-reset', PRESSPRIMER_FLASHCARDS_PLUGIN_URL . 'assets/css/admin-reset.css', [], PRESSPRIMER_FLASHCARDS_VERSION );
		wp_enqueue_style( self::HANDLE, PRESSPRIMER_FLASHCARDS_PLUGIN_URL . 'build/admin.css', [], $asset['version'] );
		wp_style_add_data( self::HANDLE, 'rtl', 'replace' );
		wp_enqueue_script( self::HANDLE, PRESSPRIMER_FLASHCARDS_PLUGIN_URL . 'build/admin.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( self::HANDLE, 'pressprimer-flashcards' );

		// The card preview uses the player's own components and styles.
		wp_localize_script( self::HANDLE, 'pressprimer_flashcards_player', PressPrimer_Flashcards_Frontend::get_script_config() );
		wp_localize_script(
			self::HANDLE,
			'pressprimer_flashcards_admin',
			[
				'screen'      => $screen,
				'canUpload'   => $can_upload ? '1' : '',
				'theme'       => PressPrimer_Flashcards_Settings::get( 'default_theme' ),
				'settings'    => current_user_can( PressPrimer_Flashcards_Capabilities::MANAGE_SETTINGS ) ? wp_json_encode( PressPrimer_Flashcards_Settings::all() ) : '',
				'images'      => PRESSPRIMER_FLASHCARDS_PLUGIN_URL . 'assets/images/',
				'urls'        => [
					'dashboard' => admin_url( 'admin.php?page=' . self::MAIN_PAGE ),
					'decks'     => admin_url( 'admin.php?page=' . self::DECKS_PAGE ),
					'newDeck'   => self::get_deck_url(),
					'reports'   => admin_url( 'admin.php?page=' . self::REPORTS_PAGE ),
					'settings'  => admin_url( 'admin.php?page=' . self::SETTINGS_PAGE ),
				],
				'tourStep'    => PressPrimer_Flashcards_Onboarding::get_step(),
				'prompt'      => PressPrimer_Flashcards_Prompts::get( $user_id, $screen ),
				'canAddPages' => current_user_can( 'publish_pages' ) ? '1' : '',
				'askEmail'    => [
					'wizard'         => PressPrimer_Flashcards_Email_Optin::is_eligible( $user_id, 'wizard' ) ? '1' : '',
					'dashboard-card' => PressPrimer_Flashcards_Email_Optin::is_eligible( $user_id, 'dashboard-card' ) ? '1' : '',
				],
			]
		);
	}

	/**
	 * Add links to the plugin's row on the Plugins screen
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public function add_action_links( $links ) {
		if ( current_user_can( PressPrimer_Flashcards_Capabilities::MANAGE_SETTINGS ) ) {
			array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SETTINGS_PAGE ) ) . '">' . esc_html__( 'Settings', 'pressprimer-flashcards' ) . '</a>' );
		}

		return $links;
	}

	/**
	 * The menu icon: two stacked cards
	 *
	 * @since 1.0.0
	 *
	 * @return string Data URI.
	 */
	private function get_menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="black"><path d="M6 2h10a2 2 0 0 1 2 2v7a2 2 0 0 1-1 1.7V6a2 2 0 0 0-2-2H4.300A2 2 0 0 1 6 2z"/><path fill-rule="evenodd" d="M4 5.500h10a2 2 0 0 1 2 2V16a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7.500a2 2 0 0 1 2-2zM5 9v1.500h8V9zm0 3.500V14h5v-1.500z"/></svg>';

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- add_menu_page() needs an SVG as a base64 data URI.
		return 'data:image/svg+xml;base64,' . base64_encode( $svg );
	}
}

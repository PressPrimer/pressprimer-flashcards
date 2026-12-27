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
	const DECKS_PAGE    = 'pressprimer-flashcards';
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

		$hook = add_menu_page(
			__( 'Flashcards', 'pressprimer-flashcards' ),
			__( 'Flashcards', 'pressprimer-flashcards' ),
			$author_cap,
			self::DECKS_PAGE,
			[ $this, 'render' ],
			$this->get_menu_icon(),
			33 // Below PressPrimer Quiz (30), Assignment (31) and Certificate (32).
		);

		$this->screens[ $hook ] = 'decks';

		// The first submenu replaces the repeated top-level link.
		add_submenu_page( self::DECKS_PAGE, __( 'Decks', 'pressprimer-flashcards' ), __( 'Decks', 'pressprimer-flashcards' ), $author_cap, self::DECKS_PAGE, [ $this, 'render' ] );

		$hook = add_submenu_page(
			self::DECKS_PAGE,
			__( 'Flashcards Settings', 'pressprimer-flashcards' ),
			__( 'Settings', 'pressprimer-flashcards' ),
			PressPrimer_Flashcards_Capabilities::MANAGE_SETTINGS,
			self::SETTINGS_PAGE,
			[ $this, 'render' ]
		);

		if ( $hook ) {
			$this->screens[ $hook ] = 'settings';
		}
	}

	/**
	 * Print the container React renders into
	 *
	 * @since 1.0.0
	 */
	public function render() {
		// The heading is where WordPress puts other plugins' notices.
		echo '<div class="wrap pressprimer-flashcards-wrap"><h1 class="screen-reader-text">' . esc_html( get_admin_page_title() ) . '</h1><hr class="wp-header-end"><div id="pressprimer-flashcards-admin"></div></div>';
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

		if ( 'decks' === $this->screens[ $hook ] && $can_upload ) {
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
				'screen'      => $this->screens[ $hook ],
				'canUpload'   => $can_upload ? '1' : '',
				'showAuthors' => current_user_can( PressPrimer_Flashcards_Capabilities::MANAGE_ALL ) ? '1' : '',
				'theme'       => PressPrimer_Flashcards_Settings::get( 'default_theme' ),
				'settings'    => current_user_can( PressPrimer_Flashcards_Capabilities::MANAGE_SETTINGS ) ? wp_json_encode( PressPrimer_Flashcards_Settings::all() ) : '',
				'mascot'      => PRESSPRIMER_FLASHCARDS_PLUGIN_URL . 'assets/images/construction-mascot.png',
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

<?php
/**
 * Capabilities handler
 *
 * @package PressPrimer_Flashcards
 * @subpackage Utilities
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Capabilities class
 *
 * Administrators manage every deck and the settings. Teacher roles from
 * PressPrimer Quiz and the supported LMS plugins manage their own decks.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Capabilities {

	/**
	 * Manage every deck
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const MANAGE_ALL = 'pressprimer_flashcards_manage_all';

	/**
	 * Create decks and manage your own
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const MANAGE_OWN = 'pressprimer_flashcards_manage_own';

	/**
	 * Manage plugin settings
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const MANAGE_SETTINGS = 'pressprimer_flashcards_manage_settings';

	/**
	 * Option listing the roles that already received their capabilities
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const GRANTED_OPTION = 'pressprimer_flashcards_granted_roles';

	/**
	 * Grant each role its capabilities, once
	 *
	 * Runs on every load because an LMS can be installed later. A role is
	 * only granted once, so a site owner who removes a capability from a
	 * role does not see it come back.
	 *
	 * @since 1.0.0
	 */
	public static function setup() {
		$granted = (array) get_option( self::GRANTED_OPTION, [] );
		$before  = count( $granted );

		foreach ( self::get_role_capabilities() as $role_name => $capabilities ) {
			if ( in_array( $role_name, $granted, true ) ) {
				continue;
			}

			$role = get_role( $role_name );

			if ( ! $role ) {
				continue;
			}

			foreach ( $capabilities as $capability ) {
				$role->add_cap( $capability );
			}

			$granted[] = $role_name;
		}

		if ( count( $granted ) !== $before ) {
			update_option( self::GRANTED_OPTION, $granted );
		}
	}

	/**
	 * Capabilities per role
	 *
	 * @since 1.0.0
	 *
	 * @return array<string,string[]>
	 */
	private static function get_role_capabilities() {
		$roles = [
			'administrator' => [ self::MANAGE_ALL, self::MANAGE_OWN, self::MANAGE_SETTINGS ],
		];

		$teacher_roles = [
			'pressprimer_quiz_teacher',
			'group_leader',          // LearnDash.
			'instructor',            // LifterLMS.
			'instructors_assistant', // LifterLMS.
			'tutor_instructor',      // Tutor LMS.
			'lp_teacher',            // LearnPress.
		];

		foreach ( $teacher_roles as $role_name ) {
			$roles[ $role_name ] = [ self::MANAGE_OWN ];
		}

		return $roles;
	}

	/**
	 * Whether the current user can create decks
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function can_author() {
		return current_user_can( self::MANAGE_OWN ) || current_user_can( self::MANAGE_ALL );
	}

	/**
	 * Whether the current user can edit a deck
	 *
	 * @since 1.0.0
	 *
	 * @param array $deck Deck from PressPrimer_Flashcards_Deck.
	 * @return bool
	 */
	public static function can_edit_deck( array $deck ) {
		if ( current_user_can( self::MANAGE_ALL ) ) {
			return true;
		}

		return current_user_can( self::MANAGE_OWN )
			&& get_current_user_id() > 0
			&& get_current_user_id() === $deck['author_id'];
	}

	/**
	 * Whether the current visitor can study a deck
	 *
	 * Published decks are open to everyone, guests included. Drafts and
	 * private decks are only for people who can edit them.
	 *
	 * @since 1.0.0
	 *
	 * @param array $deck Deck from PressPrimer_Flashcards_Deck.
	 * @return bool
	 */
	public static function can_study_deck( array $deck ) {
		return 'published' === $deck['status'] || self::can_edit_deck( $deck );
	}
}

<?php
/**
 * Decks in LMS lessons
 *
 * @package PressPrimer_Flashcards
 * @subpackage Services
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lessons class
 *
 * Each lesson can have one deck and a rule for what completes it. When the
 * learner has done what the rule asks for, that is remembered and the LMS
 * is asked to complete the lesson. Until then the LMS's own button is held
 * back.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Lessons {

	/**
	 * Post meta keys
	 *
	 * The underscore keeps them out of the Custom Fields box.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const META_DECK       = '_pressprimer_flashcards_deck';
	const META_COMPLETION = '_pressprimer_flashcards_completion';

	/**
	 * Start of the user meta keys that hold which deck was finished
	 *
	 * Followed by the site and lesson ids: user meta is shared by a network.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const META_FINISHED = 'pressprimer_flashcards_lesson_';

	/**
	 * What completes a lesson: a study session, every card studied at least
	 * once, or nothing in the deck
	 *
	 * Without spaced practice a session has every card, so the first two are
	 * the same.
	 *
	 * @since 1.0.0
	 * @var string[]
	 */
	const COMPLETIONS = [ 'session', 'all', 'none' ];

	const HANDLE = 'pressprimer-flashcards-lesson';
	const NONCE  = 'pressprimer_flashcards_lesson_nonce';

	/**
	 * Integrations of the LMS plugins that are running
	 *
	 * @since 1.0.0
	 * @var PressPrimer_Flashcards_LMS[]
	 */
	private static $active = [];

	/**
	 * Lessons whose deck is already on this page
	 *
	 * @since 1.0.0
	 * @var bool[]
	 */
	private static $rendered = [];

	/**
	 * Start the integrations of the LMS plugins that are running
	 *
	 * @since 1.0.0
	 */
	public static function init() {
		/**
		 * Filters the LMS integrations.
		 *
		 * @since 1.0.0
		 *
		 * @param PressPrimer_Flashcards_LMS[] $integrations Integrations; ones whose LMS is not active are skipped.
		 */
		$integrations = apply_filters(
			'pressprimer_flashcards_lms_integrations',
			[
				new PressPrimer_Flashcards_LearnDash(),
				new PressPrimer_Flashcards_LifterLMS(),
				new PressPrimer_Flashcards_TutorLMS(),
				new PressPrimer_Flashcards_LearnPress(),
			]
		);

		self::$active = [];

		foreach ( $integrations as $lms ) {
			if ( $lms instanceof PressPrimer_Flashcards_LMS && $lms->is_active() ) {
				self::$active[] = $lms;
				$lms->add_hooks();
			}
		}

		if ( self::$active ) {
			add_action( 'add_meta_boxes', [ __CLASS__, 'add_meta_box' ] );
			add_action( 'save_post', [ __CLASS__, 'save_meta_box' ] );
		}
	}

	/**
	 * The LMS a lesson belongs to
	 *
	 * LifterLMS and Tutor LMS both call their post type "lesson". When both
	 * run, the one that has the lesson in a course is meant.
	 *
	 * @since 1.0.0
	 *
	 * @param int $lesson_id Lesson id.
	 * @return PressPrimer_Flashcards_LMS|null
	 */
	private static function get_lms( $lesson_id ) {
		$post_type = get_post_type( $lesson_id );
		$matches   = array_values(
			array_filter(
				self::$active,
				static function ( $lms ) use ( $post_type ) {
					return in_array( $post_type, $lms->get_post_types(), true );
				}
			)
		);

		foreach ( count( $matches ) > 1 ? $matches : [] as $lms ) {
			if ( $lms->get_course_ids( $lesson_id ) ) {
				return $lms;
			}
		}

		return $matches[0] ?? null;
	}

	/**
	 * Whether a post is a lesson that can have a deck
	 *
	 * @since 1.0.0
	 *
	 * @param int $post_id Post id.
	 * @return bool
	 */
	public static function is_lesson( $post_id ) {
		return null !== self::get_lms( $post_id );
	}

	/**
	 * The deck chosen for a lesson
	 *
	 * @since 1.0.0
	 *
	 * @param int $lesson_id Lesson id.
	 * @return array|null Null when there is none, or it was deleted.
	 */
	public static function get_deck( $lesson_id ) {
		$deck_id = absint( get_post_meta( $lesson_id, self::META_DECK, true ) );

		return $deck_id ? PressPrimer_Flashcards_Deck::get( $deck_id ) : null;
	}

	/**
	 * What completes a lesson
	 *
	 * @since 1.0.0
	 *
	 * @param int $lesson_id Lesson id.
	 * @return string One of COMPLETIONS.
	 */
	public static function get_completion( $lesson_id ) {
		$completion = get_post_meta( $lesson_id, self::META_COMPLETION, true );

		return in_array( $completion, self::COMPLETIONS, true ) ? $completion : 'session';
	}

	/**
	 * Save a lesson's setting
	 *
	 * Like the block, a lesson can use any published deck, and the user's
	 * own that are not published yet.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $lesson_id  Lesson id.
	 * @param int    $deck_id    Deck id; 0 for none.
	 * @param string $completion One of COMPLETIONS.
	 * @return true|WP_Error
	 */
	public static function save( $lesson_id, $deck_id, $completion ) {
		if ( ! $deck_id ) {
			delete_post_meta( $lesson_id, self::META_DECK );
			delete_post_meta( $lesson_id, self::META_COMPLETION );
			return true;
		}

		if ( absint( get_post_meta( $lesson_id, self::META_DECK, true ) ) !== $deck_id ) {
			$deck = PressPrimer_Flashcards_Deck::get( $deck_id );

			if ( ! $deck || ! PressPrimer_Flashcards_Capabilities::can_study_deck( $deck ) ) {
				return new WP_Error( 'pressprimer_flashcards_not_found', __( 'Deck not found.', 'pressprimer-flashcards' ), [ 'status' => 404 ] );
			}
		}

		update_post_meta( $lesson_id, self::META_DECK, $deck_id );
		update_post_meta( $lesson_id, self::META_COMPLETION, in_array( $completion, self::COMPLETIONS, true ) ? $completion : 'session' );

		return true;
	}

	/**
	 * A lesson's setting, for the fields in src/lesson
	 *
	 * @since 1.0.0
	 *
	 * @param int $lesson_id Lesson id.
	 * @return array
	 */
	public static function get_setting( $lesson_id ) {
		$deck = self::get_deck( $lesson_id );

		return [
			'deck'       => $deck ? $deck['id'] : 0,
			'title'      => $deck ? $deck['title'] : '',
			'status'     => $deck ? $deck['status'] : '',
			'completion' => self::get_completion( $lesson_id ),
		];
	}

	/**
	 * Add the setting to the lesson editor
	 *
	 * The block editor shows it in its sidebar.
	 *
	 * @since 1.0.0
	 */
	public static function add_meta_box() {
		foreach ( self::$active as $lms ) {
			add_meta_box( self::HANDLE, __( 'PressPrimer Flashcards', 'pressprimer-flashcards' ), [ __CLASS__, 'render_meta_box' ], $lms->get_post_types(), 'side' );
		}
	}

	/**
	 * Print the meta box
	 *
	 * The hidden inputs are what gets saved; src/lesson fills them.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Post $post Lesson.
	 */
	public static function render_meta_box( $post ) {
		$setting = self::get_setting( $post->ID );

		wp_nonce_field( self::NONCE, self::NONCE );
		printf(
			'<input type="hidden" name="pressprimer_flashcards_deck" value="%1$d"><input type="hidden" name="pressprimer_flashcards_completion" value="%2$s"><div id="pressprimer-flashcards-lesson-box"></div>',
			absint( $setting['deck'] ),
			esc_attr( $setting['completion'] )
		);
		self::enqueue_editor( [ 'setting' => $setting ] );
	}

	/**
	 * Load the fields for a lesson's setting
	 *
	 * @since 1.0.0
	 *
	 * @param array $data Data for the script.
	 */
	public static function enqueue_editor( array $data ) {
		$asset_file = PRESSPRIMER_FLASHCARDS_PLUGIN_DIR . 'build/lesson.asset.php';

		if ( ! file_exists( $asset_file ) ) {
			return;
		}

		$asset = require $asset_file;

		wp_enqueue_style( 'wp-components' );
		wp_enqueue_script( self::HANDLE, PRESSPRIMER_FLASHCARDS_PLUGIN_URL . 'build/lesson.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( self::HANDLE, 'pressprimer-flashcards' );
		wp_add_inline_script( self::HANDLE, 'window.pressprimer_flashcards_lesson = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}

	/**
	 * Save the meta box
	 *
	 * @since 1.0.0
	 *
	 * @param int $post_id Post id.
	 */
	public static function save_meta_box( $post_id ) {
		if ( ! isset( $_POST[ self::NONCE ], $_POST['pressprimer_flashcards_deck'], $_POST['pressprimer_flashcards_completion'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE )
			|| ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
			// Saving one post can save others; the form is only about this one.
			|| ! isset( $_POST['post_ID'] ) || absint( wp_unslash( $_POST['post_ID'] ) ) !== $post_id
			|| ! current_user_can( 'edit_post', $post_id )
			|| ! self::is_lesson( $post_id )
		) {
			return;
		}

		self::save( $post_id, absint( wp_unslash( $_POST['pressprimer_flashcards_deck'] ) ), sanitize_key( wp_unslash( $_POST['pressprimer_flashcards_completion'] ) ) );
	}

	/**
	 * Render a lesson's deck, once per page
	 *
	 * @since 1.0.0
	 *
	 * @param int $lesson_id Lesson id.
	 * @param int $course_id Course it is shown in, when known.
	 * @return string
	 */
	public static function render( $lesson_id, $course_id = 0 ) {
		$deck = isset( self::$rendered[ $lesson_id ] ) ? null : self::get_deck( $lesson_id );

		if ( ! $deck ) {
			return '';
		}

		self::$rendered[ $lesson_id ] = true;

		return PressPrimer_Flashcards_Frontend::render_deck( $deck['id'], '', $lesson_id, $course_id );
	}

	/**
	 * Whether a learner still has to finish the deck to complete a lesson
	 *
	 * Never when it can't be done: the deck was deleted, is not published or
	 * has no cards.
	 *
	 * @since 1.0.0
	 *
	 * @param PressPrimer_Flashcards_LMS $lms       The LMS that asks.
	 * @param int                        $lesson_id Lesson id.
	 * @param int                        $user_id   Learner.
	 * @return bool
	 */
	public static function is_blocked( $lms, $lesson_id, $user_id ) {
		if ( ! $lesson_id || ! $user_id || self::get_lms( $lesson_id ) !== $lms ) {
			return false;
		}

		$deck = self::get_required_deck( $lesson_id );

		if ( ! $deck || self::has_finished( $user_id, $lesson_id, $deck['id'] ) ) {
			return false;
		}

		// Completed before the deck was added.
		$course_id = $lms->find_course( $user_id, $lesson_id );

		return ! $course_id || ! $lms->is_complete( $user_id, $lesson_id, $course_id );
	}

	/**
	 * The deck a learner has to finish to complete a lesson
	 *
	 * @since 1.0.0
	 *
	 * @param int $lesson_id Lesson id.
	 * @return array|null
	 */
	private static function get_required_deck( $lesson_id ) {
		$deck = self::get_deck( $lesson_id );

		return $deck && 'published' === $deck['status'] && $deck['card_count'] > 0 && 'none' !== self::get_completion( $lesson_id ) ? $deck : null;
	}

	/**
	 * User meta key for a lesson
	 *
	 * @since 1.0.0
	 *
	 * @param int $lesson_id Lesson id.
	 * @return string
	 */
	private static function get_finished_key( $lesson_id ) {
		return self::META_FINISHED . get_current_blog_id() . '_' . $lesson_id;
	}

	/**
	 * Whether a learner finished a lesson's deck
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id   Learner.
	 * @param int $lesson_id Lesson id.
	 * @param int $deck_id   The lesson's deck now.
	 * @return bool
	 */
	private static function has_finished( $user_id, $lesson_id, $deck_id ) {
		return absint( get_user_meta( $user_id, self::get_finished_key( $lesson_id ), true ) ) === $deck_id;
	}

	/**
	 * Where a learner stands in a lesson, for the player
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id   Learner.
	 * @param int    $lesson_id Lesson id.
	 * @param int    $course_id Course the learner came from, when known.
	 * @param int    $deck_id   Deck being studied.
	 * @param string $today     Learner's date as Y-m-d.
	 * @return array|null Null when the deck completes nothing for this visitor.
	 */
	public static function get_state( $user_id, $lesson_id, $course_id, $deck_id, $today ) {
		$lms  = $user_id && $lesson_id ? self::get_lms( $lesson_id ) : null;
		$deck = $lms ? self::get_required_deck( $lesson_id ) : null;

		if ( ! $deck || $deck['id'] !== $deck_id ) {
			return null;
		}

		$course_id = $lms->find_course( $user_id, $lesson_id, $course_id );

		if ( ! $course_id ) {
			return null;
		}

		$due_on     = array_column( PressPrimer_Flashcards_Progress::get_for_deck( $user_id, $deck_id ), 'due_on' );
		$left       = count( PressPrimer_Flashcards_Card::get_ids( $deck_id ) ) - count( $due_on );
		$completion = self::get_completion( $lesson_id );
		$mode       = PressPrimer_Flashcards_Deck::get_study_mode( $deck );

		if ( 'cards' === $mode ) {
			$left  = 0;
			$ready = PressPrimer_Flashcards_Progress::get_reviewed( $user_id, $deck_id, $today ) >= $deck['card_count'];
		} else {
			// Nothing left to study that would complete it.
			$ready = 0 === $left && ( 'check' === $mode || 'all' === $completion || min( $due_on ) > $today );
		}

		return [
			'course'     => $course_id,
			'completion' => $completion,
			'complete'   => $lms->is_complete( $user_id, $lesson_id, $course_id ),
			// The deck is done, but the LMS may ask for more.
			'finished'   => self::has_finished( $user_id, $lesson_id, $deck_id ),
			// Cards never answered.
			'left'       => $left,
			'ready'      => $ready,
		];
	}

	/**
	 * Complete a lesson after the learner studied its deck
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id   Learner.
	 * @param int    $lesson_id Lesson id.
	 * @param int    $course_id Course the learner came from, when known.
	 * @param string $today     Learner's date as Y-m-d.
	 * @return array|WP_Error State as in get_state().
	 */
	public static function finish( $user_id, $lesson_id, $course_id, $today ) {
		$deck  = self::get_deck( $lesson_id );
		$state = $deck ? self::get_state( $user_id, $lesson_id, $course_id, $deck['id'], $today ) : null;

		if ( ! $state ) {
			return new WP_Error( 'pressprimer_flashcards_not_found', __( 'Lesson not found.', 'pressprimer-flashcards' ), [ 'status' => 404 ] );
		}

		if ( $state['complete'] ) {
			return $state;
		}

		if ( 'spaced' !== PressPrimer_Flashcards_Deck::get_study_mode( $deck ) ) {
			$done = $state['ready'];
		} elseif ( 'all' === $state['completion'] ) {
			$done = 0 === $state['left'];
		} else {
			$due_on = array_column( PressPrimer_Flashcards_Progress::get_for_deck( $user_id, $deck['id'] ), 'due_on' );
			// A session ends when nothing is due. Only cards from before today
			// count, because it may have gone on past midnight.
			$done = $due_on && min( $due_on ) >= $today;
		}

		if ( $done ) {
			// First, because the LMS asks is_blocked().
			update_user_meta( $user_id, self::get_finished_key( $lesson_id ), $deck['id'] );

			$lms = self::get_lms( $lesson_id );
			$lms->complete( $user_id, $lesson_id, $state['course'] );
			$state['finished'] = true;
			$state['complete'] = $lms->is_complete( $user_id, $lesson_id, $state['course'] );

			/**
			 * Fires when a learner has finished the deck in a lesson.
			 *
			 * @since 1.0.0
			 *
			 * @param int  $user_id   Learner.
			 * @param int  $lesson_id Lesson id.
			 * @param int  $course_id Course id.
			 * @param int  $deck_id   Deck id.
			 * @param bool $complete  Whether the LMS completed the lesson.
			 */
			do_action( 'pressprimer_flashcards_lesson_deck_finished', $user_id, $lesson_id, $state['course'], $deck['id'], $state['complete'] );
		}

		return $state;
	}

	/**
	 * Lessons on this site whose deck a user finished
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User id.
	 * @return int[]
	 */
	public static function get_finished( $user_id ) {
		$prefix = self::get_finished_key( 0 );
		$prefix = substr( $prefix, 0, -1 );
		$ids    = [];

		foreach ( array_keys( (array) get_user_meta( $user_id ) ) as $key ) {
			if ( 0 === strpos( $key, $prefix ) ) {
				$ids[] = absint( substr( $key, strlen( $prefix ) ) );
			}
		}

		return $ids;
	}

	/**
	 * Forget which lessons' decks a user finished
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User id.
	 * @return bool Whether there were any.
	 */
	public static function delete_for_user( $user_id ) {
		$ids = self::get_finished( $user_id );

		foreach ( $ids as $lesson_id ) {
			delete_user_meta( $user_id, self::get_finished_key( $lesson_id ) );
		}

		return (bool) $ids;
	}
}

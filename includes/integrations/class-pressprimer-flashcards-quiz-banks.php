<?php
/**
 * PressPrimer Quiz banks
 *
 * @package PressPrimer_Flashcards
 * @subpackage Integrations
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Quiz banks class
 *
 * Turns the questions of a PressPrimer Quiz bank into cards. The cards are
 * copies: nothing connects them to Quiz afterwards.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Quiz_Banks {

	/**
	 * Questions per request
	 *
	 * @since 1.0.0
	 * @var int
	 */
	const PER_PAGE = 100;

	/**
	 * Post meta with which Quiz marks the questions an image belongs to
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const IMAGE_META = '_ppq_question_id';

	/**
	 * Images Quiz let go of during this request
	 *
	 * @since 1.0.0
	 * @var bool[]
	 */
	private static $released = [];

	/**
	 * Keep Quiz from deleting images that cards use
	 *
	 * @since 1.0.0
	 */
	public static function init() {
		if ( self::is_active() ) {
			add_action( 'deleted_post_meta', [ __CLASS__, 'note_released_image' ], 10, 3 );
			add_filter( 'pre_delete_attachment', [ __CLASS__, 'keep_used_image' ], 10, 2 );
		}
	}

	/**
	 * Whether Quiz is running
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	private static function is_active() {
		return defined( 'PRESSPRIMER_QUIZ_VERSION' ) && class_exists( 'PressPrimer_Quiz_Bank' );
	}

	/**
	 * Whether the current user can copy from banks
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function can_use() {
		return self::is_active()
			&& PressPrimer_Flashcards_Capabilities::can_author()
			&& ( current_user_can( 'pressprimer_quiz_manage_own' ) || current_user_can( 'pressprimer_quiz_manage_all' ) );
	}

	/**
	 * Banks the current user can see in Quiz, also ones shared with them
	 *
	 * @since 1.0.0
	 *
	 * @return array[] { id, name, questions }
	 */
	public static function get_banks() {
		$banks = [];

		foreach ( PressPrimer_Quiz_Bank::get_all() as $bank ) {
			if ( $bank->can_access() ) {
				$banks[] = [
					'id'        => (int) $bank->id,
					'name'      => (string) $bank->name,
					'questions' => (int) $bank->question_count,
				];
			}
		}

		return $banks;
	}

	/**
	 * Read one page of a bank as cards
	 *
	 * @since 1.0.0
	 *
	 * @param int $bank_id Bank id.
	 * @param int $page    Page number.
	 * @return array|WP_Error { cards, more }
	 */
	public static function get_cards( $bank_id, $page ) {
		$bank = PressPrimer_Quiz_Bank::get( $bank_id );

		if ( ! $bank || ! $bank->can_access() ) {
			return new WP_Error( 'pressprimer_flashcards_not_found', __( 'Question bank not found.', 'pressprimer-flashcards' ), [ 'status' => 404 ] );
		}

		$questions = $bank->get_questions(
			[
				'order_by' => 'id',
				'order'    => 'ASC',
				'limit'    => self::PER_PAGE,
				'offset'   => ( max( 1, $page ) - 1 ) * self::PER_PAGE,
			]
		);

		return [
			'cards' => array_values( array_filter( array_map( [ __CLASS__, 'to_card' ], $questions ) ) ),
			'more'  => count( $questions ) === self::PER_PAGE,
		];
	}

	/**
	 * Turn a question into a card
	 *
	 * @since 1.0.0
	 *
	 * @param PressPrimer_Quiz_Question $question Question.
	 * @return array|null Null when there is no text or right answer to use.
	 */
	private static function to_card( $question ) {
		$revision = $question->get_current_revision();

		if ( ! $revision ) {
			return null;
		}

		$front    = (string) $revision->stem;
		$correct  = array_values( $revision->get_correct_answers() );
		$feedback = array_merge( array_column( $correct, 'feedback' ), [ (string) $revision->feedback_correct ] );

		if ( 'tf' === $question->type ) {
			$front = self::join( [ $front, __( 'True or false?', 'pressprimer-flashcards' ) ] );
		}

		$card = PressPrimer_Flashcards_Card::sanitize(
			[
				'front'       => $front,
				'back'        => self::to_list( array_column( $correct, 'text' ) ),
				'explanation' => self::join( array_unique( array_filter( array_map( 'trim', array_map( 'strval', $feedback ) ) ) ) ),
			]
		);

		if ( is_wp_error( PressPrimer_Flashcards_Card::check( $card ) ) ) {
			return null;
		}

		return $card + [
			// Not for true or false: the front already says it.
			'choices'    => 'tf' === $question->type ? '' : PressPrimer_Flashcards_Card::sanitize( [ 'front' => self::to_list( array_column( $revision->get_answers(), 'text' ) ) ] )['front'],
			'categories' => self::get_paths( $question->get_categories() ),
			'tags'       => array_map( 'strval', array_column( $question->get_tags(), 'name' ) ),
		];
	}

	/**
	 * One text as it is, several as a list
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $texts HTML.
	 * @return string
	 */
	private static function to_list( array $texts ) {
		if ( count( $texts ) < 2 ) {
			return (string) reset( $texts );
		}

		return '<ul><li>' . implode( '</li><li>', $texts ) . '</li></ul>';
	}

	/**
	 * Put texts below each other
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $texts HTML.
	 * @return string
	 */
	private static function join( array $texts ) {
		if ( count( $texts ) < 2 ) {
			return (string) reset( $texts );
		}

		return implode(
			'',
			array_map(
				static function ( $text ) {
					return preg_match( '/<(p|ul|ol|pre|blockquote|div)\b/i', $text ) ? $text : '<p>' . $text . '</p>';
				},
				$texts
			)
		);
	}

	/**
	 * Categories as paths, such as "Biology > Cells"
	 *
	 * @since 1.0.0
	 *
	 * @param PressPrimer_Quiz_Category[] $categories Categories.
	 * @return string[]
	 */
	private static function get_paths( array $categories ) {
		$paths = [];

		foreach ( $categories as $category ) {
			$names = [];
			$seen  = [];

			while ( $category && ! isset( $seen[ $category->id ] ) ) {
				$seen[ $category->id ] = true;
				array_unshift( $names, str_replace( [ '>', ',' ], ' ', (string) $category->name ) );
				$category = $category->parent_id ? PressPrimer_Quiz_Category::get( $category->parent_id ) : null;
			}

			$paths[] = implode( ' > ', $names );
		}

		return $paths;
	}

	/**
	 * Remember that Quiz let go of an image
	 *
	 * Quiz does that just before it deletes a question's image. Someone who
	 * deletes the image in the Media Library is not stopped.
	 *
	 * @since 1.0.0
	 *
	 * @param int[]  $meta_ids Meta ids.
	 * @param int    $post_id  Attachment id.
	 * @param string $meta_key Meta key.
	 */
	public static function note_released_image( $meta_ids, $post_id, $meta_key ) {
		if ( self::IMAGE_META === $meta_key ) {
			self::$released[ (int) $post_id ] = true;
		}
	}

	/**
	 * Keep an image that Quiz wants to delete while a card shows it
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Post|false|null $delete Null to go on.
	 * @param WP_Post            $post   Attachment.
	 * @return WP_Post|false|null
	 */
	public static function keep_used_image( $delete, $post ) {
		global $wpdb;

		$file = isset( self::$released[ $post->ID ] ) ? (string) get_post_meta( $post->ID, '_wp_attached_file', true ) : '';

		if ( null !== $delete || '' === $file ) {
			return $delete;
		}

		// Without the extension, so that smaller sizes are found too.
		$like = '%' . $wpdb->esc_like( preg_replace( '/(-scaled)?\.\w+$/', '', $file ) ) . '%';
		$used = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE front LIKE %s OR back LIKE %s OR explanation LIKE %s LIMIT 1',
				PressPrimer_Flashcards_Schema::table( 'cards' ),
				$like,
				$like,
				$like
			)
		);

		return $used ? false : null;
	}
}

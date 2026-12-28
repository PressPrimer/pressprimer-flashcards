<?php
/**
 * Blocks
 *
 * @package PressPrimer_Flashcards
 * @subpackage Blocks
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Blocks class
 *
 * Every block has a matching shortcode with the same options.
 *
 * @since 1.0.0
 */
class PressPrimer_Flashcards_Blocks {

	/**
	 * Register the blocks
	 *
	 * Called on init.
	 *
	 * @since 1.0.0
	 */
	public static function init() {
		$blocks = [
			'deck'     => static function ( $attributes ) {
				return self::wrap( PressPrimer_Flashcards_Frontend::render_deck( absint( $attributes['deckId'] ), $attributes['theme'] ) );
			},
			'my-decks' => static function ( $attributes ) {
				return self::wrap( PressPrimer_Flashcards_Frontend::render_my_decks( $attributes['theme'], $attributes['decks'] ) );
			},
		];

		foreach ( $blocks as $name => $render ) {
			$block = register_block_type(
				PRESSPRIMER_FLASHCARDS_PLUGIN_DIR . 'blocks/' . $name,
				[ 'render_callback' => $render ]
			);

			if ( $block && $block->editor_script_handles ) {
				wp_set_script_translations( $block->editor_script_handles[0], 'pressprimer-flashcards' );
			}
		}
	}

	/**
	 * Put the block wrapper around rendered output
	 *
	 * @since 1.0.0
	 *
	 * @param string $content Escaped output.
	 * @return string
	 */
	private static function wrap( $content ) {
		return '' === $content ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $content . '</div>';
	}
}

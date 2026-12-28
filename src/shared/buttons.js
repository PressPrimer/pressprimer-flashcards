import { __ } from '@wordpress/i18n';

/**
 * The usual text of the answer buttons. Keys match
 * PressPrimer_Flashcards_Deck::BUTTONS.
 */
export const buttonTexts = () => ( {
	missed: __( 'Missed it', 'pressprimer-flashcards' ),
	got: __( 'Got it', 'pressprimer-flashcards' ),
	again: __( 'Again', 'pressprimer-flashcards' ),
	hard: __( 'Hard', 'pressprimer-flashcards' ),
	good: __( 'Good', 'pressprimer-flashcards' ),
	easy: __( 'Easy', 'pressprimer-flashcards' ),
} );

// The buttons of each study mode.
export const BUTTONS = {
	cards: [],
	check: [ 'missed', 'got' ],
	spaced: [ 'again', 'hard', 'good', 'easy' ],
};

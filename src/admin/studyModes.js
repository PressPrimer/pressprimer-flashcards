import { __ } from '@wordpress/i18n';

/**
 * Ways to study a deck. The same ones as PressPrimer_Flashcards_Deck::STUDY_MODES.
 */
export const studyModes = () => [
	{
		value: 'cards',
		label: __( 'Cards only', 'pressprimer-flashcards' ),
		help: __(
			'Learners flip through the cards. Nothing to answer and no schedule.',
			'pressprimer-flashcards'
		),
	},
	{
		value: 'check',
		label: __( 'Right or wrong', 'pressprimer-flashcards' ),
		help: __(
			'After each answer, learners choose Got it or Missed it. They see a score at the end and can go over the ones they missed.',
			'pressprimer-flashcards'
		),
	},
	{
		value: 'spaced',
		label: __( 'Spaced practice', 'pressprimer-flashcards' ),
		help: __(
			'Learners rate each card Again, Hard, Good or Easy. The rating decides when the card comes back, from the same session to months later.',
			'pressprimer-flashcards'
		),
	},
];

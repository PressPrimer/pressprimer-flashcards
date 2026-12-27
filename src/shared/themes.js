import { __ } from '@wordpress/i18n';

/**
 * Card themes. Ids match PressPrimer_Flashcards_Frontend::get_themes().
 */
export const themes = () => [
	{ value: 'clean', label: __( 'Clean', 'pressprimer-flashcards' ) },
	{ value: 'midnight', label: __( 'Midnight', 'pressprimer-flashcards' ) },
	{ value: 'chalk', label: __( 'Chalkboard', 'pressprimer-flashcards' ) },
	{ value: 'bloom', label: __( 'Bloom', 'pressprimer-flashcards' ) },
	{ value: 'bold', label: __( 'Bold', 'pressprimer-flashcards' ) },
	{ value: 'papercut', label: __( 'Papercut', 'pressprimer-flashcards' ) },
	{ value: 'riso', label: __( 'Riso print', 'pressprimer-flashcards' ) },
];

import { __ } from '@wordpress/i18n';

/**
 * Card themes. Ids match PressPrimer_Flashcards_Frontend::get_themes().
 */
export const themes = () => [
	{ value: 'clean', label: __( 'Clean', 'pressprimer-flashcards' ) },
	{ value: 'index', label: __( 'Index card', 'pressprimer-flashcards' ) },
	{ value: 'midnight', label: __( 'Midnight', 'pressprimer-flashcards' ) },
	{ value: 'chalk', label: __( 'Chalkboard', 'pressprimer-flashcards' ) },
	{ value: 'bloom', label: __( 'Bloom', 'pressprimer-flashcards' ) },
	{ value: 'bold', label: __( 'Bold', 'pressprimer-flashcards' ) },
];

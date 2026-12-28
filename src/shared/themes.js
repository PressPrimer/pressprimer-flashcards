import { __ } from '@wordpress/i18n';

/**
 * Card themes. Ids match PressPrimer_Flashcards_Frontend::get_themes().
 */
export const themes = () => [
	{ value: 'clean', label: __( 'Clean', 'pressprimer-flashcards' ) },
	{ value: 'midnight', label: __( 'Midnight', 'pressprimer-flashcards' ) },
	{ value: 'atelier', label: __( 'Atelier', 'pressprimer-flashcards' ) },
	{ value: 'studio', label: __( 'Studio', 'pressprimer-flashcards' ) },
	{ value: 'chalk', label: __( 'Chalkboard', 'pressprimer-flashcards' ) },
	{
		value: 'selvedge',
		label: __( 'Selvedge Menagerie', 'pressprimer-flashcards' ),
	},
	{ value: 'bold', label: __( 'Bold', 'pressprimer-flashcards' ) },
	{ value: 'riso', label: __( 'Riso print', 'pressprimer-flashcards' ) },
];

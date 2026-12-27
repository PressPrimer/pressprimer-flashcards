import { __ } from '@wordpress/i18n';

export const statuses = () => [
	{
		value: 'draft',
		label: __( 'Draft', 'pressprimer-flashcards' ),
		help: __(
			'Visitors can’t see this deck yet.',
			'pressprimer-flashcards'
		),
	},
	{
		value: 'published',
		label: __( 'Published', 'pressprimer-flashcards' ),
		help: __(
			'Anyone can study this deck where you place it.',
			'pressprimer-flashcards'
		),
	},
	{
		value: 'private',
		label: __( 'Private', 'pressprimer-flashcards' ),
		help: __(
			'Only you and people who manage all decks can study it.',
			'pressprimer-flashcards'
		),
	},
];

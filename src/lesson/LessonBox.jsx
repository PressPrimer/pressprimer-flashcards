import apiFetch from '@wordpress/api-fetch';
import { ComboboxControl, SelectControl } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * Choose a lesson's deck and what completes the lesson.
 *
 * @param {Object}   props
 * @param {Object}   props.setting  { deck, title, status, completion }
 * @param {Function} props.onChange Told the new setting.
 */
export default function LessonBox( { setting, onChange } ) {
	const [ value, setValue ] = useState( setting );
	const [ decks, setDecks ] = useState( null );
	const [ search, setSearch ] = useState( '' );

	useEffect( () => {
		const timer = setTimeout(
			() => {
				apiFetch( {
					path: `/pressprimer-flashcards/v1/deck-options?search=${ encodeURIComponent(
						search
					) }`,
				} ).then( setDecks, () => setDecks( [] ) );
			},
			search ? 250 : 0
		);

		return () => clearTimeout( timer );
	}, [ search ] );

	const change = ( values ) => {
		const next = { ...value, ...values };

		setValue( next );
		onChange( next );
	};

	const options = ( decks || [] ).map( ( { id, title } ) => ( {
		value: id,
		label: title,
	} ) );

	// The search only finds some decks, and only published ones.
	if (
		value.deck &&
		! options.some( ( { value: id } ) => id === value.deck )
	) {
		options.unshift( { value: value.deck, label: value.title } );
	}

	return (
		<div style={ { display: 'grid', gap: 16 } }>
			<ComboboxControl
				label={ __( 'Deck', 'pressprimer-flashcards' ) }
				value={ value.deck || null }
				options={ options }
				onFilterValueChange={ setSearch }
				onChange={ ( id ) =>
					change( {
						deck: Number( id ) || 0,
						title:
							options.find( ( option ) => option.value === id )
								?.label || '',
						status: 'published',
					} )
				}
				help={
					decks && ! decks.length && ! search
						? __(
								'No published decks yet. Publish a deck to use it here.',
								'pressprimer-flashcards'
						  )
						: __(
								'Shown at the end of the lesson.',
								'pressprimer-flashcards'
						  )
				}
			/>
			{ value.deck > 0 && value.status !== 'published' && (
				<p>
					{ __(
						'This deck is not published, so learners don’t see it.',
						'pressprimer-flashcards'
					) }
				</p>
			) }
			{ value.deck > 0 && (
				<SelectControl
					label={ __(
						'To complete the lesson',
						'pressprimer-flashcards'
					) }
					value={ value.completion }
					options={ [
						{
							value: 'session',
							label: __(
								'Finish one study session',
								'pressprimer-flashcards'
							),
						},
						{
							value: 'all',
							label: __(
								'Study every card at least once',
								'pressprimer-flashcards'
							),
						},
						{
							value: 'none',
							label: __(
								'Flashcards are optional',
								'pressprimer-flashcards'
							),
						},
					] }
					help={
						value.completion === 'none'
							? __(
									'Learners complete the lesson the usual way.',
									'pressprimer-flashcards'
							  )
							: __(
									'The lesson is then marked complete automatically. Until then, learners can’t mark it complete.',
									'pressprimer-flashcards'
							  )
					}
					onChange={ ( completion ) => change( { completion } ) }
				/>
			) }
		</div>
	);
}

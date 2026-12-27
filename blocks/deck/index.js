import apiFetch from '@wordpress/api-fetch';
import { registerBlockType } from '@wordpress/blocks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	ComboboxControl,
	PanelBody,
	Placeholder,
	SelectControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { themes } from '../../src/shared/themes';
import metadata from './block.json';

function Edit( { attributes: { deckId, theme }, setAttributes } ) {
	const [ decks, setDecks ] = useState( null );
	const [ search, setSearch ] = useState( '' );

	useEffect( () => {
		const timer = setTimeout( () => {
			apiFetch( {
				path: `/pressprimer-flashcards/v1/deck-options?search=${ encodeURIComponent(
					search
				) }`,
			} )
				.then( setDecks )
				.catch( () => setDecks( [] ) );
		}, 250 );

		return () => clearTimeout( timer );
	}, [ search ] );

	const picker = (
		<ComboboxControl
			label={ __( 'Deck', 'pressprimer-flashcards' ) }
			value={ deckId || null }
			options={ ( decks || [] ).map( ( { id, title } ) => ( {
				value: id,
				label: title,
			} ) ) }
			onFilterValueChange={ setSearch }
			onChange={ ( value ) =>
				setAttributes( { deckId: Number( value ) || 0 } )
			}
			help={
				decks && ! decks.length && ! search
					? __(
							'No published decks yet. Publish a deck to use it here.',
							'pressprimer-flashcards'
					  )
					: undefined
			}
		/>
	);
	const chosen = ( decks || [] ).find( ( { id } ) => id === deckId );

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody
					title={ __( 'Flashcards', 'pressprimer-flashcards' ) }
				>
					{ deckId > 0 && (
						<div style={ { marginBottom: 16 } }>{ picker }</div>
					) }
					<SelectControl
						label={ __( 'Theme', 'pressprimer-flashcards' ) }
						value={ theme }
						options={ [
							{
								value: '',
								label: __(
									'Use the deck’s theme',
									'pressprimer-flashcards'
								),
							},
							...themes(),
						] }
						onChange={ ( value ) =>
							setAttributes( { theme: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<Placeholder
				icon="index-card"
				label={
					chosen
						? chosen.title
						: __( 'Flashcard Deck', 'pressprimer-flashcards' )
				}
				instructions={
					deckId
						? __(
								'Visitors study the deck here. Preview the page to try it.',
								'pressprimer-flashcards'
						  )
						: __(
								'Choose a published deck.',
								'pressprimer-flashcards'
						  )
				}
			>
				{ ! deckId && picker }
			</Placeholder>
		</div>
	);
}

registerBlockType( metadata.name, { edit: Edit, save: () => null } );

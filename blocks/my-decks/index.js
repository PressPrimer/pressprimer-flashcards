import apiFetch from '@wordpress/api-fetch';
import { registerBlockType } from '@wordpress/blocks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	Button,
	ComboboxControl,
	PanelBody,
	Placeholder,
	SelectControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';
import { themes } from '../../src/shared/themes';
import metadata from './block.json';

const fetchDecks = ( query ) =>
	apiFetch( {
		path: addQueryArgs( '/pressprimer-flashcards/v1/deck-options', query ),
	} ).catch( () => [] );

function Edit( { attributes: { decks, theme }, setAttributes } ) {
	const [ found, setFound ] = useState( [] );
	const [ titles, setTitles ] = useState( {} );
	const [ search, setSearch ] = useState( '' );

	const learnTitles = ( list ) =>
		setTitles( ( known ) => ( {
			...known,
			...Object.fromEntries(
				list.map( ( { id, title } ) => [ id, title ] )
			),
		} ) );

	useEffect( () => {
		const timer = setTimeout( async () => {
			const list = await fetchDecks( { search } );

			setFound( list );
			learnTitles( list );
		}, 250 );

		return () => clearTimeout( timer );
	}, [ search ] );

	// Saved decks can be outside the first search results.
	useEffect( () => {
		if ( decks.length ) {
			fetchDecks( { include: decks.join() } ).then( learnTitles );
		}
		// Only when the editor opens; later choices come from the search.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	const title = ( id ) =>
		titles[ id ] ||
		sprintf(
			/* translators: %d: deck id */
			__( 'Deck %d (not published)', 'pressprimer-flashcards' ),
			id
		);

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody
					title={ __( 'Flashcards', 'pressprimer-flashcards' ) }
				>
					<ComboboxControl
						label={ __(
							'Decks to show',
							'pressprimer-flashcards'
						) }
						value={ null }
						options={ found
							.filter( ( { id } ) => ! decks.includes( id ) )
							.map( ( deck ) => ( {
								value: deck.id,
								label: deck.title,
							} ) ) }
						onFilterValueChange={ setSearch }
						onChange={ ( value ) =>
							value &&
							setAttributes( {
								decks: [ ...decks, Number( value ) ],
							} )
						}
						help={ __(
							'Everyone sees the decks you add, in this order. With none, each learner sees the decks they have started.',
							'pressprimer-flashcards'
						) }
					/>
					<ul>
						{ decks.map( ( id ) => (
							<li
								key={ id }
								style={ {
									display: 'flex',
									alignItems: 'center',
									justifyContent: 'space-between',
								} }
							>
								{ title( id ) }
								<Button
									icon="no-alt"
									size="small"
									label={ sprintf(
										/* translators: %s: deck title */
										__(
											'Remove %s',
											'pressprimer-flashcards'
										),
										title( id )
									) }
									onClick={ () =>
										setAttributes( {
											decks: decks.filter(
												( deck ) => deck !== id
											),
										} )
									}
								/>
							</li>
						) ) }
					</ul>
					<SelectControl
						label={ __( 'Theme', 'pressprimer-flashcards' ) }
						value={ theme }
						options={ [
							{
								value: '',
								label: __(
									'Default',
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
				icon="portfolio"
				label={ __( 'My Flashcard Decks', 'pressprimer-flashcards' ) }
				instructions={
					decks.length
						? decks.map( title ).join( ', ' )
						: __(
								'Each learner sees the decks they have started. To show certain decks to everyone, add them in the block settings.',
								'pressprimer-flashcards'
						  )
				}
			/>
		</div>
	);
}

registerBlockType( metadata.name, { edit: Edit, save: () => null } );

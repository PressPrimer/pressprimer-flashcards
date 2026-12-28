import { useCallback, useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import Frame from './Frame';
import Player from './Player';
import Ring from './Ring';
import config, { request, timezone } from './api';
import { localToday, streakLength } from './dates';
import { readStore } from './guest-store';

/**
 * The guest's own summary, in the same shape as the server's.
 */
function guestSummary() {
	const { decks, days } = readStore( config.siteId );
	const today = localToday();

	return {
		streak: streakLength( days, today ),
		decks: Object.entries( decks ).map( ( [ id, deck ] ) => {
			const saved = Object.values( deck.cards );

			return {
				id: Number( id ),
				title: deck.title,
				cards: deck.total,
				mode: deck.mode,
				due: saved.filter( ( { due_on: due } ) => due <= today ).length,
				mastered: saved.filter( ( { mastered } ) => mastered ).length,
			};
		} ),
	};
}

/**
 * Decks with the learner's progress and what is due.
 *
 * @param {Object}   props
 * @param {string}   props.theme  Theme id.
 * @param {Object[]} props.chosen Decks to list. When empty, the ones the
 *                                learner has started.
 */
export default function MyDecks( { theme, chosen } ) {
	const [ summary, setSummary ] = useState( null );
	const [ failed, setFailed ] = useState( false );
	const [ open, setOpen ] = useState( 0 );

	const load = useCallback( async () => {
		setFailed( false );

		if ( ! config.nonce ) {
			setSummary( guestSummary() );
			return;
		}

		try {
			setSummary(
				await request( '/study/summary', {
					query: { timezone: timezone() },
				} )
			);
		} catch ( error ) {
			setFailed( true );
		}
	}, [] );

	useEffect( () => {
		if ( ! open ) {
			load();
		}
	}, [ load, open ] );

	if ( open ) {
		return (
			<Player
				deckId={ open }
				theme={ theme }
				onBack={ () => setOpen( 0 ) }
			/>
		);
	}

	const decks = ! chosen.length
		? summary?.decks
		: chosen.map( ( deck ) => {
				const started = summary?.decks.find(
					( { id } ) => id === deck.id
				);

				return started
					? { ...started, ...deck }
					: { ...deck, due: 0, mastered: 0, isNew: true };
		  } );

	return (
		<Frame theme={ theme }>
			<div className="my-decks">
				<div className="my-decks-head">
					<h2>
						{ chosen.length
							? __( 'Flashcard decks', 'pressprimer-flashcards' )
							: __( 'My decks', 'pressprimer-flashcards' ) }
					</h2>
					{ summary && summary.streak > 1 && (
						<p className="streak">
							{ sprintf(
								/* translators: %d: number of days in a row */
								__(
									'%d days in a row',
									'pressprimer-flashcards'
								),
								summary.streak
							) }
						</p>
					) }
				</div>
				{ failed && (
					<div className="message" role="alert">
						<p>
							{ __(
								'Your decks could not be loaded.',
								'pressprimer-flashcards'
							) }
						</p>
						<button className="primary" onClick={ load }>
							{ __( 'Try again', 'pressprimer-flashcards' ) }
						</button>
					</div>
				) }
				{ summary && ! failed && decks.length === 0 && (
					<p>
						{ __(
							'Decks appear here once you start studying them.',
							'pressprimer-flashcards'
						) }
					</p>
				) }
				{ summary && ! failed && (
					<ul>
						{ decks.map( ( deck ) => (
							<li key={ deck.id }>
								<button
									className="deck-row"
									onClick={ () => setOpen( deck.id ) }
								>
									{ deck.mode === 'cards' ? (
										<span />
									) : (
										<Ring
											value={ deck.mastered }
											total={ deck.cards }
										/>
									) }
									<span className="deck-name">
										<strong>{ deck.title }</strong>
										<span>
											{ sprintf(
												/* translators: %d: number of cards */
												_n(
													'%d card',
													'%d cards',
													deck.cards,
													'pressprimer-flashcards'
												),
												deck.cards
											) }
										</span>
									</span>
									{ deck.isNew && (
										<span className="due">
											{ __(
												'Not started',
												'pressprimer-flashcards'
											) }
										</span>
									) }
									{ ! deck.isNew && deck.mode === 'check' && (
										<span className="due">
											{ sprintf(
												/* translators: 1: cards they know, 2: cards in the deck */
												__(
													'You know %1$d of %2$d',
													'pressprimer-flashcards'
												),
												deck.mastered,
												deck.cards
											) }
										</span>
									) }
									{ ! deck.isNew &&
										deck.mode === 'spaced' && (
											<span
												className="due"
												data-due={
													deck.due > 0 || undefined
												}
											>
												{ deck.due > 0
													? sprintf(
															/* translators: %d: number of cards */
															__(
																'%d due',
																'pressprimer-flashcards'
															),
															deck.due
													  )
													: __(
															'Caught up',
															'pressprimer-flashcards'
													  ) }
											</span>
										) }
								</button>
							</li>
						) ) }
					</ul>
				) }
			</div>
		</Frame>
	);
}

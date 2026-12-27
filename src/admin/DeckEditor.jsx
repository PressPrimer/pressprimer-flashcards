import {
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	Button,
	ColorPicker,
	Input,
	Select,
	Spin,
	Typography,
	message,
} from 'antd';
import {
	ArrowLeftOutlined,
	DownloadOutlined,
	ImportOutlined,
} from '@ant-design/icons';
import AddManyModal from './AddManyModal';
import CardPreview from './CardPreview';
import CardRow, { fieldId } from './CardRow';
import { BATCH, api, boot, shortcode } from './api';
import { downloadCsv } from './csv';
import { statuses } from './statuses';
import { toPlain } from './text';
import ThemePicker from './ThemePicker';

const DECK_DELAY = 700;

let lastKey = 0;
const toRow = ( card ) => ( {
	front: '',
	back: '',
	tags: [],
	...card,
	key: `card${ ++lastKey }`,
	// Edits since the last save: the row is saved when these match.
	version: 0,
	saved: 0,
	problem: '',
} );
const isEmpty = ( card ) => ! card.id && ! card.front && ! card.back;
// At once, so the next letter someone types lands in the right field.
const focusNow = ( id ) => document.getElementById( id )?.focus();
// After React has moved or removed a row.
const focusOn = ( id ) => window.requestAnimationFrame( () => focusNow( id ) );

/**
 * Edit one deck. Everything saves by itself, one request at a time, so cards
 * reach the server in the order they were written.
 *
 * @param {Object}   props
 * @param {number}   props.deckId  Deck id.
 * @param {Function} props.onState Told what is saved: id, title, cards, status.
 */
export default function DeckEditor( { deckId, onState } ) {
	const [ deck, setDeck ] = useState( null );
	const [ failed, setFailed ] = useState( '' );
	const [ cards, setCardState ] = useState( [] );
	const [ active, setActive ] = useState( '' );
	const [ query, setQuery ] = useState( '' );
	const [ addingMany, setAddingMany ] = useState( false );
	const [ jobs, setJobs ] = useState( 0 );
	const [ deckProblem, setDeckProblem ] = useState( '' );
	const current = useRef( [] );
	const changes = useRef( {} );
	const timer = useRef();
	const chain = useRef( Promise.resolve() );

	const setCards = useCallback( ( update ) => {
		const next = update( current.current );
		const last = next[ next.length - 1 ];

		// There is always an empty card at the end to type in.
		current.current =
			last && isEmpty( last ) ? next : [ ...next, toRow( {} ) ];
		setCardState( current.current );
	}, [] );

	const patch = useCallback(
		( key, values ) =>
			setCards( ( list ) =>
				list.map( ( card ) =>
					card.key === key ? { ...card, ...values } : card
				)
			),
		[ setCards ]
	);

	const enqueue = useCallback( ( job ) => {
		setJobs( ( count ) => count + 1 );

		const result = chain.current.then( job );

		chain.current = result
			.catch( () => {} )
			.then( () => setJobs( ( count ) => count - 1 ) );

		return result;
	}, [] );

	const load = useCallback( async () => {
		setFailed( '' );

		try {
			const { cards: list, ...data } = await api( `/decks/${ deckId }` );

			setCards( () => list.map( toRow ) );
			setDeck( data );
		} catch ( error ) {
			setFailed( error.message );
		}
	}, [ deckId, setCards ] );

	useEffect( () => {
		load();
	}, [ load ] );

	const loaded = Boolean( deck );

	// A new deck is ready to type in.
	useEffect( () => {
		if ( loaded && isEmpty( current.current[ 0 ] ) ) {
			focusNow( fieldId( current.current[ 0 ].key, 'front' ) );
		}
	}, [ loaded ] );

	const saveOrder = useCallback(
		() =>
			enqueue( () =>
				api( `/decks/${ deckId }/order`, 'PUT', {
					ids: current.current
						.map( ( { id } ) => id )
						.filter( Boolean ),
				} )
			).catch( ( error ) => message.error( error.message ) ),
		[ deckId, enqueue ]
	);

	const saveCard = useCallback(
		( key ) => {
			const find = () =>
				current.current.find( ( card ) => card.key === key );
			const card = find();

			if ( ! card || isEmpty( card ) || card.version === card.saved ) {
				return;
			}

			if ( ! card.front || ! card.back ) {
				patch( key, {
					failed: false,
					problem: card.front
						? __(
								'Add a back to save this card.',
								'pressprimer-flashcards'
						  )
						: __(
								'Add a front to save this card.',
								'pressprimer-flashcards'
						  ),
				} );
				return;
			}

			enqueue( async () => {
				// Read again: it may have changed, or been deleted, while waiting.
				const { id, front, back, tags, version, saved } = find() || {};

				if ( ! front || ! back || version === saved ) {
					return;
				}

				try {
					if ( id ) {
						await api( `/cards/${ id }`, 'PUT', {
							front,
							back,
							tags,
						} );
						patch( key, { saved: version, problem: '' } );
						return;
					}

					const [ created ] = await api(
						`/decks/${ deckId }/cards`,
						'POST',
						{ cards: [ { front, back, tags } ] }
					);

					patch( key, {
						id: created.id,
						saved: version,
						problem: '',
					} );

					const known = current.current.filter( ( item ) => item.id );

					// The server adds to the end; this card may sit earlier.
					if ( known[ known.length - 1 ].key !== key ) {
						saveOrder();
					}
				} catch ( error ) {
					patch( key, {
						failed: true,
						problem: sprintf(
							/* translators: %s: reason */
							__( 'Not saved. %s', 'pressprimer-flashcards' ),
							error.message
						),
					} );
				}
			} );
		},
		[ deckId, enqueue, patch, saveOrder ]
	);

	const actions = useMemo( () => {
		const indexOf = ( key ) =>
			current.current.findIndex( ( card ) => card.key === key );
		const move = ( from, to ) => {
			const last = current.current.length - 1;

			// The empty card stays last.
			if ( from < 0 || to < 0 || from === to || to >= last ) {
				return false;
			}

			setCards( ( list ) => {
				const next = [ ...list ];

				next.splice( to, 0, ...next.splice( from, 1 ) );

				return next;
			} );
			saveOrder();

			return true;
		};

		return {
			edit: ( key, values ) => {
				const card = current.current[ indexOf( key ) ];

				if ( card ) {
					patch( key, {
						...values,
						version: card.version + 1,
						problem: '',
					} );
				}
			},
			save: saveCard,
			focus: setActive,
			goTo: ( key, side ) => focusNow( fieldId( key, side ) ),
			goToNext: ( key ) => {
				// A search may hide the cards in between.
				const next = current.current
					.slice( indexOf( key ) + 1 )
					.find( ( card ) =>
						document.getElementById( fieldId( card.key, 'front' ) )
					);

				if ( next ) {
					focusNow( fieldId( next.key, 'front' ) );
				}
			},
			moveBy: ( key, step ) => {
				if ( move( indexOf( key ), indexOf( key ) + step ) ) {
					focusOn( fieldId( key, 'move' ) );
				}
			},
			moveTo: ( key, target ) =>
				move( indexOf( key ), indexOf( target ) ),
			remove: ( key ) => {
				const index = indexOf( key );
				const removed = current.current[ index ];

				setCards( ( list ) =>
					list.filter( ( card ) => card.key !== key )
				);
				focusOn(
					fieldId(
						current.current[
							Math.min( index, current.current.length - 1 )
						].key,
						'front'
					)
				);

				if ( removed.id ) {
					enqueue( () =>
						api( `/cards/${ removed.id }`, 'DELETE' )
					).catch( ( error ) => {
						message.error( error.message );
						setCards( ( list ) => [
							...list.slice( 0, index ),
							removed,
							...list.slice( index ),
						] );
					} );
				}
			},
		};
	}, [ enqueue, patch, saveCard, saveOrder, setCards ] );

	const saveDeck = useCallback( () => {
		clearTimeout( timer.current );

		if (
			! Object.keys( changes.current ).length ||
			changes.current.title?.trim() === ''
		) {
			return;
		}

		const sent = changes.current;

		changes.current = {};
		enqueue( () => api( `/decks/${ deckId }`, 'PUT', sent ) ).then(
			() => setDeckProblem( '' ),
			( error ) => {
				// Keep them for the next try, under anything newer.
				changes.current = { ...sent, ...changes.current };
				setDeckProblem( error.message );
			}
		);
	}, [ deckId, enqueue ] );

	const changeDeck = ( values ) => {
		setDeck( { ...deck, ...values } );
		changes.current = { ...changes.current, ...values };
		clearTimeout( timer.current );
		timer.current = setTimeout( saveDeck, DECK_DELAY );
	};

	const addMany = async ( list ) => {
		let added = 0;

		try {
			while ( added < list.length ) {
				const batch = list.slice( added, added + BATCH );
				const created = await enqueue( () =>
					api( `/decks/${ deckId }/cards`, 'POST', { cards: batch } )
				);

				added += batch.length;
				setCards( ( all ) => {
					const at = isEmpty( all[ all.length - 1 ] )
						? all.length - 1
						: all.length;

					return [
						...all.slice( 0, at ),
						...created.map( toRow ),
						...all.slice( at ),
					];
				} );
			}
		} catch ( error ) {
			message.error(
				sprintf(
					/* translators: 1: cards added, 2: cards in the list, 3: reason */
					__(
						'%1$d of %2$d cards were added. %3$s',
						'pressprimer-flashcards'
					),
					added,
					list.length,
					error.message
				)
			);

			return false;
		}

		message.success(
			sprintf(
				/* translators: %d: number of cards */
				_n(
					'%d card added.',
					'%d cards added.',
					added,
					'pressprimer-flashcards'
				),
				added
			)
		);

		return true;
	};

	const written = cards.filter( ( card ) => ! isEmpty( card ) );
	const unsaved =
		written.some( ( card ) => card.version !== card.saved ) ||
		Boolean( deckProblem ) ||
		( deck && ! deck.title.trim() );
	const busy =
		jobs > 0 || unsaved || Object.keys( changes.current ).length > 0;
	const blocked = useRef( false );

	blocked.current = busy;

	useEffect( () => {
		const warn = ( event ) => {
			if (
				blocked.current ||
				Object.keys( changes.current ).length > 0
			) {
				event.preventDefault();
				event.returnValue = '';
			}
		};

		window.addEventListener( 'beforeunload', warn );

		return () => {
			window.removeEventListener( 'beforeunload', warn );
		};
	}, [] );

	const savedCards = cards.filter( ( { id } ) => id ).length;
	const settled = loaded && jobs === 0 && ! deckProblem;

	useEffect( () => {
		if ( settled ) {
			onState( {
				id: deckId,
				title: deck.title,
				cards: savedCards,
				status: Object.keys( changes.current ).length
					? ''
					: deck.status,
			} );
		}
	}, [ settled, savedCards, deckId, deck, onState ] );

	if ( failed ) {
		return (
			<div className="pressprimer-flashcards-panel" role="alert">
				<p>{ failed }</p>
				<Button href={ boot.urls.decks }>
					{ __( 'All Decks', 'pressprimer-flashcards' ) }
				</Button>
			</div>
		);
	}

	if ( ! deck ) {
		return (
			<div className="pressprimer-flashcards-panel">
				<Spin />
			</div>
		);
	}

	const leave = async () => {
		saveDeck();
		// Saves can queue more saves, such as a card's place in the deck.
		for ( let waited; waited !== chain.current;  ) {
			waited = chain.current;
			await waited;
		}

		const problem = current.current.find(
			( card ) => ! isEmpty( card ) && card.version !== card.saved
		);

		if ( ! deck.title.trim() ) {
			message.error(
				__( 'Give the deck a title.', 'pressprimer-flashcards' )
			);
			document.getElementById( 'pressprimer-flashcards-title' ).focus();
		} else if (
			problem &&
			( problem.problem || ! problem.front || ! problem.back )
		) {
			message.error(
				__(
					'One card isn’t saved yet. Finish it or delete it first.',
					'pressprimer-flashcards'
				)
			);
			focusOn( fieldId( problem.key, problem.front ? 'back' : 'front' ) );
		} else if ( ! Object.keys( changes.current ).length ) {
			window.location.assign( boot.urls.decks );
		}
	};

	const words = query.trim().toLowerCase();
	const shown = words
		? written.filter( ( card ) =>
				`${ toPlain( card.front ) } ${ toPlain(
					card.back
				) } ${ card.tags.join( ' ' ) }`
					.toLowerCase()
					.includes( words )
		  )
		: cards;
	const focused = cards.find( ( card ) => card.key === active );
	const sample = focused && ! isEmpty( focused ) ? focused : written[ 0 ];
	const preview = sample || {
		key: 'sample',
		front: __( 'Question', 'pressprimer-flashcards' ),
		back: __( 'Answer', 'pressprimer-flashcards' ),
	};
	const state = () => {
		if ( jobs > 0 ) {
			return __( 'Saving…', 'pressprimer-flashcards' );
		}
		return busy
			? __( 'Not saved yet', 'pressprimer-flashcards' )
			: __( 'Saved', 'pressprimer-flashcards' );
	};

	return (
		<div className="pressprimer-flashcards-editor">
			<div className="pressprimer-flashcards-topbar">
				<Button
					icon={ <ArrowLeftOutlined aria-hidden="true" /> }
					onClick={ leave }
				>
					{ __( 'All Decks', 'pressprimer-flashcards' ) }
				</Button>
				<span role="status" data-busy={ busy || undefined }>
					{ state() }
				</span>
			</div>

			<main>
				<Input
					id="pressprimer-flashcards-title"
					className="pressprimer-flashcards-title"
					size="large"
					value={ deck.title }
					maxLength={ 200 }
					status={ deck.title.trim() ? '' : 'error' }
					aria-label={ __( 'Deck title', 'pressprimer-flashcards' ) }
					placeholder={ __( 'Deck title', 'pressprimer-flashcards' ) }
					onChange={ ( event ) =>
						changeDeck( { title: event.target.value } )
					}
					onBlur={ saveDeck }
				/>
				{ ! deck.title.trim() && (
					<p className="pressprimer-flashcards-problem" role="alert">
						{ __(
							'Give the deck a title.',
							'pressprimer-flashcards'
						) }
					</p>
				) }
				{ deckProblem && (
					<p className="pressprimer-flashcards-problem" role="alert">
						{ deckProblem }{ ' ' }
						<Button size="small" onClick={ saveDeck }>
							{ __( 'Try again', 'pressprimer-flashcards' ) }
						</Button>
					</p>
				) }

				<div className="pressprimer-flashcards-cardbar">
					<h2>
						{ sprintf(
							/* translators: %d: number of cards */
							_n(
								'%d card',
								'%d cards',
								written.length,
								'pressprimer-flashcards'
							),
							written.length
						) }
					</h2>
					{ written.length > 5 && (
						<Input.Search
							allowClear
							value={ query }
							placeholder={ __(
								'Find a card',
								'pressprimer-flashcards'
							) }
							aria-label={ __(
								'Find a card',
								'pressprimer-flashcards'
							) }
							onChange={ ( event ) =>
								setQuery( event.target.value )
							}
						/>
					) }
					<Button
						icon={ <ImportOutlined aria-hidden="true" /> }
						onClick={ () => setAddingMany( true ) }
					>
						{ __( 'Add Many Cards', 'pressprimer-flashcards' ) }
					</Button>
					<Button
						icon={ <DownloadOutlined aria-hidden="true" /> }
						disabled={ ! written.length }
						onClick={ () =>
							downloadCsv( {
								...deck,
								cards: written.filter(
									( { front, back } ) => front && back
								),
							} )
						}
					>
						{ __( 'Export CSV', 'pressprimer-flashcards' ) }
					</Button>
				</div>
				<p className="pressprimer-flashcards-hint">
					{ __(
						'Press Enter to go to the back, and Enter again for the next card. Shift+Enter starts a new line.',
						'pressprimer-flashcards'
					) }
				</p>

				<ol className="pressprimer-flashcards-rows">
					{ shown.map( ( card ) => (
						<CardRow
							key={ card.key }
							card={ card }
							number={ cards.indexOf( card ) + 1 }
							actions={ actions }
						/>
					) ) }
				</ol>
				{ words && ! shown.length && (
					<p>{ __( 'No cards match.', 'pressprimer-flashcards' ) }</p>
				) }
			</main>

			<aside>
				<div
					className="pressprimer-flashcards-panel"
					id="pressprimer-flashcards-details"
				>
					<label htmlFor="pressprimer-flashcards-status">
						{ __( 'Status', 'pressprimer-flashcards' ) }
					</label>
					<Select
						id="pressprimer-flashcards-status"
						value={ deck.status }
						options={ statuses().map( ( { value, label } ) => ( {
							value,
							label,
						} ) ) }
						onChange={ ( status ) => changeDeck( { status } ) }
					/>
					<p>
						{
							statuses().find(
								( { value } ) => value === deck.status
							).help
						}
					</p>
					<label htmlFor="pressprimer-flashcards-description">
						{ __( 'Description', 'pressprimer-flashcards' ) }
					</label>
					<Input.TextArea
						id="pressprimer-flashcards-description"
						autoSize={ { minRows: 2, maxRows: 8 } }
						value={ deck.description }
						onChange={ ( event ) =>
							changeDeck( { description: event.target.value } )
						}
						onBlur={ saveDeck }
					/>
					<span className="pressprimer-flashcards-label">
						{ __( 'Shortcode', 'pressprimer-flashcards' ) }
					</span>
					<Typography.Text code copyable>
						{ shortcode( deckId ) }
					</Typography.Text>
				</div>

				<div
					className="pressprimer-flashcards-panel"
					id="pressprimer-flashcards-look"
				>
					<CardPreview
						theme={ deck.theme || boot.theme }
						accent={ deck.accent }
						card={ preview }
						tint={ Math.max( 0, cards.indexOf( sample ) ) % 4 }
					/>
					<ThemePicker
						value={ deck.theme }
						fallback={ boot.theme }
						onChange={ ( theme ) => changeDeck( { theme } ) }
					/>
					<div className="pressprimer-flashcards-inline">
						<span>
							{ __( 'Accent color', 'pressprimer-flashcards' ) }
						</span>
						<ColorPicker
							disabledAlpha
							allowClear
							value={ deck.accent || null }
							onChangeComplete={ ( color ) =>
								changeDeck( {
									accent: color.cleared
										? ''
										: color.toHexString().slice( 0, 7 ),
								} )
							}
							onClear={ () => changeDeck( { accent: '' } ) }
						/>
						{ ! deck.accent && (
							<span className="pressprimer-flashcards-muted">
								{ __(
									'From the theme',
									'pressprimer-flashcards'
								) }
							</span>
						) }
					</div>
				</div>
			</aside>

			{ addingMany && (
				<AddManyModal
					existing={ written }
					onAdd={ addMany }
					onClose={ () => setAddingMany( false ) }
				/>
			) }
		</div>
	);
}

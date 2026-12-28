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
	Switch,
	Typography,
	message,
} from 'antd';
import {
	AppstoreAddOutlined,
	DownloadOutlined,
	ImportOutlined,
	QuestionCircleOutlined,
	ThunderboltOutlined,
} from '@ant-design/icons';
import AddManyModal from './AddManyModal';
import AiModal from './AiModal';
import ButtonLabels from './ButtonLabels';
import { fieldId, nextKeys } from './CardFields';
import CardPreview from './CardPreview';
import CardRow from './CardRow';
import EditorHeader, { EditorButtons } from './EditorHeader';
import LibraryModal from './LibraryModal';
import QuizBankModal from './QuizBankModal';
import {
	BATCH,
	NO_TERMS,
	api,
	boot,
	deckUrl,
	getTerms,
	shortcode,
} from './api';
import ExportModal from './ExportModal';
import { downloadDeck } from './files';
import Help, { WithHelp } from './Help';
import { statuses } from './statuses';
import { studyModes } from './studyModes';
import { toPlain } from './text';
import ThemePicker from './ThemePicker';
import { useUnsaved } from './unsaved';
import { swapSides } from '../player/session';
import { BUTTONS } from '../shared/buttons';

// A longer deck opens as a list, so it is easy to look over.
const OPEN_CARDS = 25;
const NEW_DECK = {
	title: '',
	description: '',
	status: 'draft',
	theme: '',
	accent: '',
	study_mode: '',
	button_labels: {},
	shuffle: false,
	swap_sides: false,
};

const findMode = ( mode ) =>
	studyModes().find( ( { value } ) => value === mode );

let lastKey = 0;
const toRow = ( card ) => ( {
	front: '',
	back: '',
	explanation: '',
	categories: [],
	tags: [],
	decks: 0,
	in_decks: [],
	editable: true,
	open: true,
	// Whether the server has it in this deck.
	linked: false,
	...card,
	key: `card${ ++lastKey }`,
	// Edits since the last save: the row is saved when these match.
	version: 0,
	saved: 0,
	problem: '',
} );
const isEmpty = ( card ) =>
	! card.id && ! card.front && ! card.back && ! card.explanation;
const isChanged = ( card ) => ! card.linked || card.version !== card.saved;
// At once, so the next letter someone types lands in the right field.
const focusNow = ( id ) => document.getElementById( id )?.focus();
// After React has moved or removed a row.
const focusOn = ( id ) => window.requestAnimationFrame( () => focusNow( id ) );

/**
 * Create or edit a deck. Nothing is saved until someone clicks Save Deck.
 *
 * @param {Object}   props
 * @param {number}   props.deckId  Deck id; 0 for a new deck.
 * @param {Function} props.onState Told what is on screen: id, title, cards,
 *                                 status, and whether all of it is saved.
 */
export default function DeckEditor( { deckId: startId, onState } ) {
	const [ deckId, setDeckId ] = useState( startId );
	const [ deck, setDeck ] = useState( startId ? null : NEW_DECK );
	const [ failed, setFailed ] = useState( '' );
	const [ cards, setCardState ] = useState( [] );
	const [ terms, setTerms ] = useState( NO_TERMS );
	const [ active, setActive ] = useState( '' );
	const [ query, setQuery ] = useState( '' );
	const [ adding, setAdding ] = useState( '' );
	const [ ai, setAi ] = useState( () => JSON.parse( boot.ai ) );
	const [ problem, setProblem ] = useState( '' );
	const [ untitled, setUntitled ] = useState( false );
	const [ saving, setSaving ] = useState( false );
	const [ dirty, setDirty ] = useState( false );
	const [ leave, question ] = useUnsaved( dirty );
	const current = useRef( [] );
	const removed = useRef( [] );
	// Counts changes, so one made during a save isn't taken for saved.
	const revision = useRef( 0 );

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

	const touch = useCallback( () => {
		revision.current++;
		setDirty( true );
	}, [] );

	useEffect( () => {
		getTerms().then( setTerms, () => {} );

		if ( ! startId ) {
			setCards( () => [] );
			return;
		}

		api( `/decks/${ startId }` ).then(
			( { cards: list, ...data } ) => {
				setCards( () =>
					list.map( ( card ) =>
						toRow( {
							...card,
							linked: true,
							open: list.length <= OPEN_CARDS,
						} )
					)
				);
				setDeck( data );
			},
			( error ) => setFailed( error.message )
		);
	}, [ startId, setCards ] );

	// A new deck is ready to type in.
	useEffect( () => {
		if ( ! startId ) {
			focusNow( 'pressprimer-flashcards-title' );
		}
	}, [ startId ] );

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
			touch();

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
					touch();
				}
			},
			focus: setActive,
			toggle: ( key ) =>
				patch( key, {
					open: ! current.current[ indexOf( key ) ].open,
				} ),
			goTo: ( key, side ) => focusNow( fieldId( key, side ) ),
			goToNext: ( key ) => {
				// Cards in between may be collapsed or hidden by a search.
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
				const { id, linked } = current.current[ index ];

				if ( linked ) {
					removed.current.push( id );
				}

				setCards( ( list ) =>
					list.filter( ( card ) => card.key !== key )
				);
				touch();

				const next =
					current.current[
						Math.min( index, current.current.length - 1 )
					];

				focusOn(
					fieldId( next.key, isEmpty( next ) ? 'front' : 'move' )
				);
			},
		};
	}, [ patch, setCards, touch ] );

	const written = useMemo(
		() => cards.filter( ( card ) => ! isEmpty( card ) ),
		[ cards ]
	);

	useEffect( () => {
		if ( deck ) {
			onState( {
				id: deckId,
				title: deck.title.trim(),
				cards: written.filter( ( { front, back } ) => front && back )
					.length,
				status: deck.status,
				saved: ! dirty,
			} );
		}
	}, [ deckId, deck, written, dirty, onState ] );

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

	const changeDeck = ( values ) => {
		setDeck( { ...deck, ...values } );
		touch();
	};

	const add = ( list ) => {
		setCards( ( all ) => {
			const at = all.length - 1;

			return [
				...all.slice( 0, at ),
				...list.map( ( card ) =>
					toRow( { ...card, open: list.length <= OPEN_CARDS } )
				),
				...all.slice( at ),
			];
		} );
		touch();
		message.success(
			sprintf(
				/* translators: %d: number of cards */
				_n(
					'%d card added. Save the deck to keep it.',
					'%d cards added. Save the deck to keep them.',
					list.length,
					'pressprimer-flashcards'
				),
				list.length
			)
		);
	};

	/**
	 * Whether everything needed is there. If not, go to what is missing.
	 */
	const isComplete = () => {
		if ( ! deck.title.trim() ) {
			setUntitled( true );
			focusNow( 'pressprimer-flashcards-title' );
			return false;
		}

		const unfinished = current.current.find(
			( card ) => ! isEmpty( card ) && ! ( card.front && card.back )
		);

		if ( unfinished ) {
			setQuery( '' );
			patch( unfinished.key, {
				open: true,
				problem: unfinished.front
					? __(
							'Add a back to this card, or remove it.',
							'pressprimer-flashcards'
					  )
					: __(
							'Add a front to this card, or remove it.',
							'pressprimer-flashcards'
					  ),
			} );
			focusOn(
				fieldId( unfinished.key, unfinished.front ? 'back' : 'front' )
			);
			return false;
		}

		return true;
	};

	const saveCards = async ( id ) => {
		const rows = current.current.filter(
			( card ) => ! isEmpty( card ) && isChanged( card )
		);

		for ( let start = 0; start < rows.length; start += BATCH ) {
			const batch = rows.slice( start, start + BATCH );
			const saved = await api( `/decks/${ id }/cards`, 'POST', {
				cards: batch.map( ( card ) => ( {
					...( card.id && { id: card.id } ),
					// Chosen from the library and not changed: only add it.
					...( ( ! card.id || card.version !== card.saved ) && {
						front: card.front,
						back: card.back,
						explanation: card.explanation,
						categories: card.categories,
						tags: card.tags,
					} ),
				} ) ),
			} );
			const results = new Map(
				batch.map( ( { key, version }, index ) => [
					key,
					{ version, card: saved[ index ] },
				] )
			);

			setCards( ( list ) =>
				list.map( ( row ) => {
					const result = results.get( row.key );

					if ( ! result ) {
						return row;
					}

					const { card, version } = result;

					return {
						...row,
						id: card.id,
						linked: true,
						saved: version,
						decks: card.decks,
						in_decks: card.in_decks,
						// New names have ids now.
						...( row.version === version && {
							categories: card.categories,
							tags: card.tags,
						} ),
					};
				} )
			);
		}
	};

	const save = async () => {
		if ( saving || ! isComplete() ) {
			return;
		}

		const started = revision.current;

		setSaving( true );
		setProblem( '' );

		try {
			const fields = Object.fromEntries(
				Object.keys( NEW_DECK ).map( ( key ) => [ key, deck[ key ] ] )
			);
			const { id } = await api(
				deckId ? `/decks/${ deckId }` : '/decks',
				deckId ? 'PUT' : 'POST',
				fields
			);

			if ( ! deckId ) {
				window.history.replaceState( {}, '', deckUrl( id ) );
				setDeckId( id );
			}

			const gone = [ ...removed.current ];

			if ( gone.length ) {
				await api( `/decks/${ id }/cards`, 'DELETE', { ids: gone } );
				removed.current = removed.current.slice( gone.length );
			}

			await saveCards( id );
			await api( `/decks/${ id }/order`, 'PUT', {
				ids: current.current
					.filter( ( card ) => card.linked )
					.map( ( card ) => card.id ),
			} );

			if ( revision.current === started ) {
				setDirty( false );
			}

			getTerms().then( setTerms, () => {} );
			message.success( __( 'Deck saved.', 'pressprimer-flashcards' ) );
		} catch ( error ) {
			setProblem(
				sprintf(
					/* translators: %s: reason */
					__(
						'Not everything was saved. %s',
						'pressprimer-flashcards'
					),
					error.message
				)
			);
			window.scrollTo( 0, 0 );
		}

		setSaving( false );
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
	const mode = deck.study_mode || boot.studyMode;
	const anyOpen = written.some( ( { open } ) => open );
	const buttons = {
		label: __( 'Save Deck', 'pressprimer-flashcards' ),
		saving,
		onSave: save,
		onCancel: () => leave( boot.urls.decks ),
	};

	return (
		<div className="pressprimer-flashcards-editor">
			{ question }
			<EditorHeader
				title={
					deckId
						? __( 'Edit Deck', 'pressprimer-flashcards' )
						: __( 'Create New Deck', 'pressprimer-flashcards' )
				}
				{ ...buttons }
			/>

			<main>
				{ problem && (
					<div
						className="notice notice-error inline pressprimer-flashcards-notice"
						role="alert"
					>
						<p>{ problem }</p>
					</div>
				) }
				<div
					className="pressprimer-flashcards-panel pressprimer-flashcards-form"
					id="pressprimer-flashcards-basics"
				>
					<label htmlFor="pressprimer-flashcards-title">
						{ __( 'Title', 'pressprimer-flashcards' ) }{ ' ' }
						<span aria-hidden="true">*</span>
					</label>
					<Input
						id="pressprimer-flashcards-title"
						value={ deck.title }
						maxLength={ 200 }
						required
						status={ untitled ? 'error' : '' }
						placeholder={ __(
							'Enter deck title',
							'pressprimer-flashcards'
						) }
						onChange={ ( event ) => {
							setUntitled( false );
							changeDeck( { title: event.target.value } );
						} }
					/>
					{ untitled && (
						<p
							className="pressprimer-flashcards-problem"
							role="alert"
						>
							{ __(
								'Give the deck a title.',
								'pressprimer-flashcards'
							) }
						</p>
					) }
					<WithHelp
						about={ __( 'Description', 'pressprimer-flashcards' ) }
						text={ __(
							'Learners see this on the deck’s start screen. Say what the deck covers and who it is for.',
							'pressprimer-flashcards'
						) }
					>
						<label htmlFor="pressprimer-flashcards-description">
							{ __( 'Description', 'pressprimer-flashcards' ) }
						</label>
					</WithHelp>
					<Input.TextArea
						id="pressprimer-flashcards-description"
						autoSize={ { minRows: 3, maxRows: 10 } }
						value={ deck.description }
						placeholder={ __(
							'Shown to learners before they start (optional)',
							'pressprimer-flashcards'
						) }
						onChange={ ( event ) =>
							changeDeck( { description: event.target.value } )
						}
					/>
				</div>

				<div
					className="pressprimer-flashcards-panel"
					id="pressprimer-flashcards-cardlist"
				>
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
							<Help
								about={ __(
									'Adding cards',
									'pressprimer-flashcards'
								) }
								text={ __(
									'Type cards below, reuse ones from your library, or add many at once from a list or file. A card can be in several decks. Editing it changes it in all of them.',
									'pressprimer-flashcards'
								) }
							/>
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
							icon={ <AppstoreAddOutlined aria-hidden="true" /> }
							onClick={ () => setAdding( 'library' ) }
						>
							{ __(
								'Add from Library',
								'pressprimer-flashcards'
							) }
						</Button>
						<Button
							icon={ <ImportOutlined aria-hidden="true" /> }
							onClick={ () => setAdding( 'many' ) }
						>
							{ __( 'Add Many Cards', 'pressprimer-flashcards' ) }
						</Button>
						{ boot.quizBanks && (
							<Button
								icon={
									<QuestionCircleOutlined aria-hidden="true" />
								}
								onClick={ () => setAdding( 'quiz' ) }
							>
								{ __(
									'Add from Quiz Bank',
									'pressprimer-flashcards'
								) }
							</Button>
						) }
						{ ai && (
							<Button
								icon={
									<ThunderboltOutlined aria-hidden="true" />
								}
								disabled={ ! ai.ready }
								onClick={ () => setAdding( 'ai' ) }
							>
								{ __(
									'Draft with AI',
									'pressprimer-flashcards'
								) }
							</Button>
						) }
						<Button
							icon={ <DownloadOutlined aria-hidden="true" /> }
							disabled={ ! written.length }
							onClick={ () => setAdding( 'export' ) }
						>
							{ __( 'Export', 'pressprimer-flashcards' ) }
						</Button>
					</div>
					{ ai && ! ai.ready && (
						<p className="pressprimer-flashcards-muted">
							{ __(
								'To draft cards with AI, add an OpenAI or Anthropic API key.',
								'pressprimer-flashcards'
							) }{ ' ' }
							<a
								href={ `${ boot.urls.settings }&tab=integrations` }
							>
								{ __( 'Add a Key', 'pressprimer-flashcards' ) }
							</a>
						</p>
					) }
					<div className="pressprimer-flashcards-hint">
						<span>
							{ sprintf(
								/* translators: %s: keys, such as Ctrl + Enter */
								__(
									'Enter starts a new line. %s goes from the front to the back, then to the next card.',
									'pressprimer-flashcards'
								),
								nextKeys()
							) }
						</span>
						{ written.length > 1 && (
							<Button
								type="link"
								size="small"
								onClick={ () =>
									setCards( ( list ) =>
										list.map( ( card ) =>
											isEmpty( card )
												? card
												: { ...card, open: ! anyOpen }
										)
									)
								}
							>
								{ anyOpen
									? __(
											'Collapse All',
											'pressprimer-flashcards'
									  )
									: __(
											'Expand All',
											'pressprimer-flashcards'
									  ) }
							</Button>
						) }
					</div>

					<ol className="pressprimer-flashcards-rows">
						{ shown.map( ( card ) => (
							<CardRow
								key={ card.key }
								card={ card }
								number={ cards.indexOf( card ) + 1 }
								live={
									card.key === active ||
									card === cards[ cards.length - 1 ]
								}
								deckId={ deckId }
								terms={ terms }
								actions={ actions }
							/>
						) ) }
					</ol>
					{ words && ! shown.length && (
						<p>
							{ __(
								'No cards match.',
								'pressprimer-flashcards'
							) }
						</p>
					) }
				</div>
				<footer>
					<EditorButtons { ...buttons } />
				</footer>
			</main>

			<aside>
				<div
					className="pressprimer-flashcards-panel"
					id="pressprimer-flashcards-details"
				>
					<WithHelp
						about={ __( 'Status', 'pressprimer-flashcards' ) }
						text={ __(
							'Only published decks can be studied by everyone. Pages that show a deck stay empty for visitors until you publish it.',
							'pressprimer-flashcards'
						) }
					>
						<label htmlFor="pressprimer-flashcards-status">
							{ __( 'Status', 'pressprimer-flashcards' ) }
						</label>
					</WithHelp>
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
					<WithHelp
						about={ __( 'Study mode', 'pressprimer-flashcards' ) }
						text={ __(
							'Decides what learners do after they see an answer. Changing it later keeps their progress.',
							'pressprimer-flashcards'
						) }
					>
						<label htmlFor="pressprimer-flashcards-mode">
							{ __( 'Study mode', 'pressprimer-flashcards' ) }
						</label>
					</WithHelp>
					<Select
						id="pressprimer-flashcards-mode"
						value={ deck.study_mode }
						options={ [
							{
								value: '',
								label: sprintf(
									/* translators: %s: name of the site's choice */
									__(
										'Site default (%s)',
										'pressprimer-flashcards'
									),
									findMode( boot.studyMode ).label
								),
							},
							...studyModes(),
						] }
						onChange={ ( value ) =>
							changeDeck( { study_mode: value } )
						}
					/>
					<p>{ findMode( mode ).help }</p>
					{ BUTTONS[ mode ].length > 0 && (
						<ButtonLabels
							mode={ mode }
							value={ deck.button_labels }
							fallback={ boot.buttonLabels }
							label={ __(
								'Button text',
								'pressprimer-flashcards'
							) }
							onChange={ ( labels ) =>
								changeDeck( { button_labels: labels } )
							}
						/>
					) }
					{ [
						[
							'shuffle',
							__( 'Shuffle cards', 'pressprimer-flashcards' ),
							__(
								'Shows the cards in a new random order each time, for every learner.',
								'pressprimer-flashcards'
							),
						],
						[
							'swap_sides',
							__( 'Swap sides', 'pressprimer-flashcards' ),
							__(
								'Shows the back first and asks for the front, for example the meaning before the word. This applies to every learner. To practice both ways, copy the deck and turn this on in the copy.',
								'pressprimer-flashcards'
							),
						],
					].map( ( [ key, label, help ] ) => (
						<div
							key={ key }
							className="pressprimer-flashcards-inline pressprimer-flashcards-option"
						>
							<Switch
								size="small"
								id={ `pressprimer-flashcards-${ key }` }
								checked={ deck[ key ] }
								onChange={ ( on ) =>
									changeDeck( { [ key ]: on } )
								}
							/>
							<label
								htmlFor={ `pressprimer-flashcards-${ key }` }
							>
								{ label }
							</label>
							<Help about={ label } text={ help } />
						</div>
					) ) }
					<WithHelp
						about={ __( 'Shortcode', 'pressprimer-flashcards' ) }
						text={ __(
							'Paste this into any page, post or lesson to show the deck. In the block editor you can use the Flashcard Deck block instead.',
							'pressprimer-flashcards'
						) }
					>
						<span className="pressprimer-flashcards-label">
							{ __( 'Shortcode', 'pressprimer-flashcards' ) }
						</span>
					</WithHelp>
					{ deckId ? (
						<Typography.Text code copyable>
							{ shortcode( deckId ) }
						</Typography.Text>
					) : (
						<p>
							{ __(
								'Save the deck to get its shortcode.',
								'pressprimer-flashcards'
							) }
						</p>
					) }
				</div>

				<div
					className="pressprimer-flashcards-panel"
					id="pressprimer-flashcards-look"
				>
					<CardPreview
						theme={ deck.theme || boot.theme }
						accent={ deck.accent }
						card={
							deck.swap_sides ? swapSides( preview ) : preview
						}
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
						<Help
							about={ __(
								'Accent color',
								'pressprimer-flashcards'
							) }
							text={ __(
								'Used for buttons and highlights in this deck. Leave it empty to use the site’s color.',
								'pressprimer-flashcards'
							) }
						/>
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
									'Site default',
									'pressprimer-flashcards'
								) }
							</span>
						) }
					</div>
				</div>
			</aside>

			{ adding === 'many' && (
				<AddManyModal
					existing={ written }
					onAdd={ ( list, details ) => {
						add( list );
						// An imported deck, when this one is still new.
						if ( details?.title && ! deck.title.trim() ) {
							setUntitled( false );
							changeDeck( details );
						}
					} }
					onClose={ () => setAdding( '' ) }
				/>
			) }
			{ adding === 'export' && (
				<ExportModal
					onExport={ ( format ) =>
						downloadDeck(
							{
								...deck,
								cards: written.filter(
									( { front, back } ) => front && back
								),
							},
							terms.categories,
							format
						)
					}
					onClose={ () => setAdding( '' ) }
				/>
			) }
			{ adding === 'ai' && (
				<AiModal
					ai={ ai }
					title={ deck.title }
					existing={ written }
					onAllowance={ ( allowance ) =>
						setAi( { ...ai, allowance } )
					}
					onAdd={ add }
					onClose={ () => setAdding( '' ) }
				/>
			) }
			{ adding === 'quiz' && (
				<QuizBankModal
					existing={ written }
					onAdd={ ( list, name ) => {
						add( list );
						if ( ! deck.title.trim() ) {
							setUntitled( false );
							changeDeck( { title: name.slice( 0, 200 ) } );
						}
					} }
					onClose={ () => setAdding( '' ) }
				/>
			) }
			{ adding === 'library' && (
				<LibraryModal
					existing={ new Set( written.map( ( { id } ) => id ) ) }
					terms={ terms }
					onAdd={ add }
					onClose={ () => setAdding( '' ) }
				/>
			) }
		</div>
	);
}

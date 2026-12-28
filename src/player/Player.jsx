import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import Card from './Card';
import Finish from './Finish';
import Frame from './Frame';
import Lesson from './Lesson';
import Ring from './Ring';
import config, { request, timezone } from './api';
import {
	addDays,
	localToday,
	nextReviewLabel,
	streakLength,
	waitLabel,
} from './dates';
import {
	cardProgress,
	forgetDeck,
	readOptions,
	readStore,
	saveCard,
	saveOptions,
} from './guest-store';
import { prefersReducedMotion } from './motion';
import {
	advanceQueue,
	buildQueue,
	deckCounts,
	shuffled,
	swapSides,
} from './session';
import { buttonTexts } from '../shared/buttons';
import {
	AGAIN,
	HARD,
	GOOD,
	EASY,
	MASTERED_DAYS,
	check,
	initialState,
	rate,
} from '../shared/scheduler';
import { hasMath, loadMath } from '../shared/math';

const EXIT_TIME = 240;
const FEEDBACK_TIME = 2600;

const isPhone = () =>
	window.matchMedia(
		'(max-width: 600px), (max-height: 500px) and (pointer: coarse)'
	).matches;

const byCard = ( list ) =>
	Object.fromEntries( list.map( ( item ) => [ item.card_id, item ] ) );

/**
 * What a learner hears about the card they just rated.
 *
 * @param {number}  days   Days until its next review.
 * @param {boolean} before Whether it was mastered before.
 * @return {string} Message.
 */
function feedbackFor( days, before ) {
	if ( days === 0 ) {
		return __(
			'No problem. You’ll see this card again soon.',
			'pressprimer-flashcards'
		);
	}

	if ( days >= MASTERED_DAYS && ! before ) {
		return sprintf(
			/* translators: %s: a length of time, such as 1 month */
			__( 'Mastered! Back in %s.', 'pressprimer-flashcards' ),
			waitLabel( days )
		);
	}

	return sprintf(
		/* translators: %s: a length of time, such as 3 days */
		__( 'Got it. Back in %s.', 'pressprimer-flashcards' ),
		waitLabel( days )
	);
}

/**
 * A button that turns something on or off.
 *
 * @param {Object}   props
 * @param {boolean}  props.on       Whether it is on.
 * @param {string}   props.icon     SVG path.
 * @param {Element}  props.children Label.
 * @param {Function} props.onChange Called with the new state.
 */
function Option( { on, icon, children, onChange } ) {
	return (
		<button
			className="quiet option"
			aria-pressed={ on }
			onClick={ () => onChange( ! on ) }
		>
			<svg viewBox="0 0 20 20" aria-hidden="true">
				<path d={ icon } />
			</svg>
			{ children }
			<i aria-hidden="true" />
		</button>
	);
}

const missedLabel = ( count ) =>
	sprintf(
		/* translators: %d: number of cards */
		_n(
			'Study the %d you missed',
			'Study the %d you missed',
			count,
			'pressprimer-flashcards'
		),
		count
	);

/**
 * Study one deck: start screen, cards, finish screen. The deck's study mode
 * decides what happens after an answer: nothing (cards), right or wrong
 * (check), or a rating for spaced practice (spaced).
 *
 * @param {Object}   props
 * @param {number}   props.deckId   Deck id.
 * @param {string}   props.theme    Theme to use instead of the deck's own.
 * @param {number}   props.lessonId LMS lesson that the deck completes, if any.
 * @param {number}   props.courseId Course the lesson is shown in.
 * @param {Function} props.onBack   Return to a list of decks; omit when there is none.
 */
export default function Player( {
	deckId,
	theme,
	lessonId,
	courseId,
	onBack,
} ) {
	const [ deck, setDeck ] = useState( null );
	const [ failed, setFailed ] = useState( false );
	const [ progress, setProgress ] = useState( {} );
	const [ screen, setScreen ] = useState( 'start' );
	const [ full, setFull ] = useState( false );
	const [ queue, setQueue ] = useState( [] );
	const [ planned, setPlanned ] = useState( 0 );
	const [ index, setIndex ] = useState( 0 );
	// Card ids in the order they are browsed.
	const [ order, setOrder ] = useState( [] );
	// Shuffle and swap, when the learner chose them.
	const [ options, setOptions ] = useState( () =>
		readOptions( config.siteId, deckId )
	);
	const [ turn, setTurn ] = useState( 0 );
	const [ flipped, setFlipped ] = useState( false );
	const [ leaving, setLeaving ] = useState( '' );
	// Cards missed in this round, for right or wrong.
	const [ missed, setMissed ] = useState( [] );
	const [ unsaved, setUnsaved ] = useState( [] );
	const [ saving, setSaving ] = useState( 0 );
	// The lesson's state after a session: waiting, sending, failed or sent.
	const [ lesson, setLesson ] = useState( '' );
	const [ offer, setOffer ] = useState( null );
	const [ feedback, setFeedback ] = useState( '' );
	const leavingTimer = useRef();
	const feedbackTimer = useRef();

	const load = useCallback( async () => {
		setFailed( false );

		try {
			const data = await request( `/study/decks/${ deckId }`, {
				query: {
					timezone: timezone(),
					...( lessonId && { lesson: lessonId, course: courseId } ),
				},
			} );
			const local = readStore( config.siteId );
			const saved = local.decks[ deckId ]?.cards || {};

			if (
				data.cards.some( ( { front, back, explanation } ) =>
					hasMath( front + back + explanation )
				)
			) {
				// Ready before the first card shows.
				loadMath().catch( () => {} );
			}

			if ( ! data.logged_in ) {
				data.today = localToday();
				data.streak = streakLength( local.days, data.today );
			}

			setProgress(
				data.logged_in
					? byCard( data.progress )
					: cardProgress( local, data.cards )
			);
			setOffer(
				data.logged_in && Object.keys( saved ).length
					? Object.values( saved )
					: null
			);
			setDeck( data );

			return data;
		} catch ( error ) {
			setFailed( true );
		}
	}, [ deckId, lessonId, courseId ] );

	// Every answer has to arrive first, because the server counts them.
	useEffect( () => {
		if ( lesson !== 'waiting' || saving || unsaved.length ) {
			return;
		}

		setLesson( 'sending' );
		request( `/study/lessons/${ lessonId }/finish`, {
			method: 'POST',
			body: { course: courseId, timezone: timezone() },
		} ).then(
			( state ) => {
				setDeck( ( current ) => ( { ...current, lesson: state } ) );
				setLesson( 'sent' );
			},
			() => setLesson( 'failed' )
		);
	}, [ lesson, saving, unsaved.length, lessonId, courseId ] );

	useEffect( () => {
		load();

		return () => {
			clearTimeout( leavingTimer.current );
			clearTimeout( feedbackTimer.current );
		};
	}, [ load ] );

	if ( failed ) {
		return (
			<Frame theme={ theme }>
				<div className="message" role="alert">
					<p>
						{ __(
							'These flashcards could not be loaded.',
							'pressprimer-flashcards'
						) }
					</p>
					<button className="primary" onClick={ load }>
						{ __( 'Try again', 'pressprimer-flashcards' ) }
					</button>
				</div>
			</Frame>
		);
	}

	if ( ! deck ) {
		return (
			<Frame theme={ theme }>
				<div className="message" role="status">
					{ __( 'Loading flashcards…', 'pressprimer-flashcards' ) }
				</div>
			</Frame>
		);
	}

	const { cards, today, study_mode: mode } = deck;
	const shuffle = options.shuffle ?? deck.shuffle;
	const swap = options.swap ?? deck.swap_sides;
	const arrange = ( ids ) => ( shuffle ? shuffled( ids ) : ids );
	const choose = ( values ) => {
		const next = { ...options, ...values };

		setOptions( next );
		saveOptions( config.siteId, deckId, next );
	};
	const counts = deckCounts( cards, progress, today );
	const checking = screen === 'check';
	// Both have a queue and ask something after the answer.
	const reviewing = screen === 'review' || checking;
	// Going through the cards is all there is to do.
	const plain = mode === 'cards' && screen === 'browse';
	const toRepeat = cards
		.map( ( { id } ) => id )
		.filter( ( id ) => progress[ id ] && ! progress[ id ].mastered );
	const cardId = reviewing ? queue[ 0 ] : order[ index ];
	const card = cards.find( ( { id } ) => id === cardId );

	// On a phone a session fills the screen, like a study app.
	const open = ( next ) => {
		setScreen( next );
		setFull( next !== 'start' && ( full || isPhone() ) );
	};

	const finishLesson = () =>
		deck.lesson && ! deck.lesson.complete && setLesson( 'waiting' );

	const close = () => {
		setScreen( 'start' );
		setFull( false );

		// They may stop once every card is rated.
		if (
			reviewing &&
			counts.fresh === 0 &&
			deck.lesson?.completion === 'all'
		) {
			finishLesson();
		}
	};

	const startReview = async () => {
		let current = { cards, progress, today };

		// The page may have been open since yesterday.
		if ( localToday() !== today ) {
			const fresh = await load();

			if ( ! fresh ) {
				return;
			}

			current = {
				...fresh,
				progress: fresh.logged_in ? byCard( fresh.progress ) : progress,
			};
		}

		const next = arrange(
			buildQueue(
				current.cards,
				current.progress,
				current.today,
				config.newCards || 20
			)
		);

		setQueue( next );
		setPlanned( next.length );
		setFlipped( false );
		setTurn( ( value ) => value + 1 );
		open( next.length ? 'review' : 'start' );
	};

	const startCheck = ( ids ) => {
		clearTimeout( feedbackTimer.current );
		setFeedback( '' );
		setMissed( [] );
		setQueue( arrange( ids ) );
		setPlanned( ids.length );
		setFlipped( false );
		setTurn( ( value ) => value + 1 );
		open( 'check' );
	};
	const startAll = () => startCheck( cards.map( ( { id } ) => id ) );

	const startBrowse = () => {
		setFeedback( '' );
		setOrder( arrange( cards.map( ( { id } ) => id ) ) );
		setIndex( 0 );
		setFlipped( false );
		setTurn( ( value ) => value + 1 );
		open( 'browse' );
	};

	// Let the card fly out, then show what comes next.
	const leave = ( direction, then ) => {
		const finish = () => {
			setLeaving( '' );
			setFlipped( false );
			setTurn( ( value ) => value + 1 );
			then();
		};

		if ( prefersReducedMotion() ) {
			finish();
			return;
		}

		setLeaving( direction );
		leavingTimer.current = setTimeout( finish, EXIT_TIME );
	};

	const save = async ( path, body ) => {
		setSaving( ( count ) => count + 1 );

		try {
			await request( `/study/decks/${ deckId }${ path }`, {
				method: 'POST',
				body: { ...body, timezone: timezone() },
			} );
		} catch ( error ) {
			setUnsaved( ( list ) => [ ...list, [ path, body ] ] );
		}

		setSaving( ( count ) => count - 1 );
	};

	const retry = async () => {
		const list = unsaved;

		// Counted as one, so nothing slips in between two answers.
		setSaving( ( count ) => count + 1 );
		setUnsaved( [] );

		// In order: a card rated Again was rated more than once.
		for ( const [ path, body ] of list ) {
			await save( path, body );
		}

		setSaving( ( count ) => count - 1 );
	};

	const rateCard = ( rating ) => {
		if ( leaving || ! flipped ) {
			return;
		}

		const before = progress[ card.id ] || initialState();
		const state = rate( before, rating );
		const saved = {
			...state,
			mastered: state.interval_days >= MASTERED_DAYS,
			card_id: card.id,
			due_on: addDays( today, state.interval_days ),
			reviewed_at: new Date().toISOString(),
		};

		setProgress( { ...progress, [ card.id ]: saved } );

		if ( deck.logged_in ) {
			save( `/cards/${ card.id }/rating`, { rating } );
		} else {
			saveCard( config.siteId, deck, saved, today );
		}

		const next = advanceQueue( queue, rating === AGAIN );

		clearTimeout( feedbackTimer.current );
		setFeedback(
			next.length
				? feedbackFor( state.interval_days, before.mastered )
				: ''
		);
		feedbackTimer.current = setTimeout(
			() => setFeedback( '' ),
			FEEDBACK_TIME
		);

		leave( rating === AGAIN ? 'left' : 'right', () => {
			setQueue( next );

			if ( ! next.length ) {
				setScreen( 'finish' );
				finishLesson();
			}
		} );
	};

	const checkCard = ( right ) => {
		if ( leaving || ! flipped ) {
			return;
		}

		const before = progress[ card.id ] || initialState();
		const { moved, ...state } = check( before, right, today );
		const saved = {
			...state,
			card_id: card.id,
			due_on: moved
				? addDays( today, state.interval_days )
				: before.due_on,
			reviewed_at: new Date().toISOString(),
		};
		const next = queue.slice( 1 );

		setProgress( { ...progress, [ card.id ]: saved } );

		if ( ! right ) {
			setMissed( [ ...missed, card.id ] );
		}

		if ( deck.logged_in ) {
			save( `/cards/${ card.id }/answer`, { right } );
		} else {
			saveCard( config.siteId, deck, saved, today );
		}

		leave( right ? 'right' : 'left', () => {
			setQueue( next );

			if ( ! next.length ) {
				setScreen( 'finish' );
				finishLesson();
			}
		} );
	};

	// The end of a deck without answers.
	const finishCards = () => {
		if ( leaving ) {
			return;
		}

		if ( deck.logged_in ) {
			save( '/viewed', {} );
		} else {
			saveCard( config.siteId, deck, null, today );
		}

		leave( 'left', () => {
			setScreen( 'finish' );
			finishLesson();
		} );
	};

	const browse = ( step ) => {
		const target = index + step;

		if ( plain && target === cards.length ) {
			finishCards();
		} else if ( ! leaving && cards[ target ] ) {
			leave( step > 0 ? 'left' : 'right', () => setIndex( target ) );
		}
	};

	const flip = () => ! leaving && setFlipped( ! flipped );

	const onKeyDown = ( event ) => {
		if ( event.key === 'Escape' && full ) {
			event.preventDefault();
			setFull( false );
			return;
		}

		if (
			! card ||
			( ! reviewing && screen !== 'browse' ) ||
			event.altKey ||
			event.ctrlKey ||
			event.metaKey
		) {
			return;
		}

		const { key, target } = event;

		if ( key === ' ' && ! target.closest( 'button, a' ) ) {
			event.preventDefault();
			flip();
		} else if ( checking && flipped && /^[12]$/.test( key ) ) {
			event.preventDefault();
			checkCard( key === '2' );
		} else if ( screen === 'review' && flipped && /^[1-4]$/.test( key ) ) {
			event.preventDefault();
			rateCard( Number( key ) );
		} else if ( ! reviewing && /^Arrow(Left|Right)$/.test( key ) ) {
			const forward =
				( key === 'ArrowRight' ) !==
				( window.getComputedStyle( event.currentTarget ).direction ===
					'rtl' );

			event.preventDefault();
			browse( forward ? 1 : -1 );
		}
	};

	const answerOffer = async ( accept ) => {
		const items = offer;

		setOffer( null );

		if ( accept ) {
			try {
				const data = await request(
					`/study/decks/${ deckId }/progress`,
					{
						method: 'POST',
						body: { cards: items, timezone: timezone() },
					}
				);
				setProgress( byCard( data.progress ) );
			} catch ( error ) {
				setOffer( items );
				return;
			}
		}

		forgetDeck( config.siteId, deckId );
	};

	const lessonNote = deck.lesson && (
		<Lesson
			state={ deck.lesson }
			left={ counts.fresh }
			mode={ mode }
			step={ lesson }
			finished={ screen === 'finish' }
			onFinish={ finishLesson }
		/>
	);

	const usual = buttonTexts();
	const text = ( key ) => deck.labels[ key ] || usual[ key ];
	const ratings = [
		[ AGAIN, 'again', text( 'again' ) ],
		[ HARD, 'hard', text( 'hard' ) ],
		[ GOOD, 'good', text( 'good' ) ],
		[ EASY, 'easy', text( 'easy' ) ],
	];
	const answers = [
		[ false, 'again', text( 'missed' ) ],
		[ true, 'good', text( 'got' ) ],
	];
	const done = planned - queue.length;
	const place =
		screen === 'review'
			? sprintf(
					/* translators: %d: number of cards */
					_n(
						'%d card left',
						'%d cards left',
						queue.length,
						'pressprimer-flashcards'
					),
					queue.length
			  )
			: sprintf(
					/* translators: 1: card number, 2: number of cards */
					__( 'Card %1$d of %2$d', 'pressprimer-flashcards' ),
					checking ? done + 1 : index + 1,
					checking ? planned : cards.length
			  );
	const share = reviewing ? done / planned : ( index + 1 ) / cards.length;

	return (
		<Frame
			theme={ theme || deck.theme }
			accent={ deck.accent }
			full={ full }
			role="region"
			aria-label={ deck.title }
			data-tint={ card ? cards.indexOf( card ) % 4 : 0 }
			onKeyDown={ onKeyDown }
		>
			{ unsaved.length > 0 && (
				<div className="notice" role="alert">
					{ __(
						'Some answers were not saved.',
						'pressprimer-flashcards'
					) }
					<button className="quiet" onClick={ retry }>
						{ __( 'Save again', 'pressprimer-flashcards' ) }
					</button>
				</div>
			) }

			{ screen === 'start' && (
				<div className="start">
					{ onBack && (
						<button className="quiet to-list" onClick={ onBack }>
							{ __( 'All my decks', 'pressprimer-flashcards' ) }
						</button>
					) }
					<div className="start-main">
						<div>
							<h2>{ deck.title }</h2>
							{ deck.description && (
								<p className="description">
									{ deck.description }
								</p>
							) }
						</div>
						{ cards.length > 0 && mode === 'spaced' && (
							<Ring
								caption
								value={ counts.mastered }
								started={ counts.total - counts.fresh }
								total={ counts.total }
							/>
						) }
					</div>
					{ offer && (
						<div className="notice">
							{ __(
								'You studied this deck before you logged in. Add that progress to your account?',
								'pressprimer-flashcards'
							) }
							<span>
								<button
									className="quiet"
									onClick={ () => answerOffer( true ) }
								>
									{ __( 'Add it', 'pressprimer-flashcards' ) }
								</button>
								<button
									className="quiet"
									onClick={ () => answerOffer( false ) }
								>
									{ __(
										'Discard it',
										'pressprimer-flashcards'
									) }
								</button>
							</span>
						</div>
					) }
					{ cards.length === 0 ? (
						<p>
							{ __(
								'This deck has no cards yet.',
								'pressprimer-flashcards'
							) }
						</p>
					) : (
						<>
							{ mode === 'spaced' && (
								<dl className="counts">
									<div>
										<dt>
											{ __(
												'Due',
												'pressprimer-flashcards'
											) }
										</dt>
										<dd>{ counts.due }</dd>
									</div>
									<div>
										<dt>
											{ __(
												'New',
												'pressprimer-flashcards'
											) }
										</dt>
										<dd>{ counts.fresh }</dd>
									</div>
									<div>
										<dt>
											{ __(
												'Day streak',
												'pressprimer-flashcards'
											) }
										</dt>
										<dd>{ deck.streak }</dd>
									</div>
								</dl>
							) }
							{ mode !== 'spaced' && (
								<p>
									{ sprintf(
										/* translators: %d: number of cards */
										_n(
											'%d card',
											'%d cards',
											cards.length,
											'pressprimer-flashcards'
										),
										cards.length
									) }
									{ mode === 'check' &&
										counts.fresh < counts.total &&
										' · ' +
											sprintf(
												/* translators: %d: number of cards */
												_n(
													'You know %d',
													'You know %d',
													counts.mastered,
													'pressprimer-flashcards'
												),
												counts.mastered
											) }
								</p>
							) }
							{ mode === 'spaced' &&
								counts.due + counts.fresh === 0 && (
									<p>
										{ __(
											'You are caught up.',
											'pressprimer-flashcards'
										) }{ ' ' }
										{ nextReviewLabel(
											today,
											counts.nextDue
										) }
									</p>
								) }
							{ lessonNote }
							<div
								className="options"
								role="group"
								aria-label={ __(
									'Options',
									'pressprimer-flashcards'
								) }
							>
								{ cards.length > 1 && (
									<Option
										on={ shuffle }
										icon="M2 6h3.5l8 9H18m-3-3 3 3-3 3M2 15h3.5l2-2.3M11 8.3 13.5 6H18m-3-3 3 3-3 3"
										onChange={ ( on ) =>
											choose( { shuffle: on } )
										}
									>
										{ __(
											'Shuffle',
											'pressprimer-flashcards'
										) }
									</Option>
								) }
								<Option
									on={ swap }
									icon="M3 7h13m-4-4 4 4-4 4M17 14H4m4-4-4 4 4 4"
									onChange={ ( on ) =>
										choose( { swap: on } )
									}
								>
									{ __(
										'Swap sides',
										'pressprimer-flashcards'
									) }
								</Option>
							</div>
							<div className="actions">
								{ mode !== 'spaced' && (
									<button
										className="primary"
										onClick={
											mode === 'check'
												? startAll
												: startBrowse
										}
									>
										{ __(
											'Start',
											'pressprimer-flashcards'
										) }
									</button>
								) }
								{ mode === 'check' && toRepeat.length > 0 && (
									<button
										className="quiet"
										onClick={ () => startCheck( toRepeat ) }
									>
										{ missedLabel( toRepeat.length ) }
									</button>
								) }
								{ mode === 'spaced' &&
									counts.due + counts.fresh > 0 && (
										<button
											className="primary"
											onClick={ startReview }
										>
											{ __(
												'Start review',
												'pressprimer-flashcards'
											) }
										</button>
									) }
								{ mode !== 'cards' && (
									<button
										className="quiet"
										onClick={ startBrowse }
									>
										{ __(
											'Browse cards',
											'pressprimer-flashcards'
										) }
									</button>
								) }
							</div>
						</>
					) }
				</div>
			) }

			{ ( reviewing || screen === 'browse' ) && card && (
				<div className="study">
					<div className="bar">
						<button className="quiet" onClick={ close }>
							{ __( 'End', 'pressprimer-flashcards' ) }
						</button>
						<div className="track" aria-hidden="true">
							<i style={ { '--share': share } } />
						</div>
						<span className="place">{ place }</span>
						<button
							className="quiet icon"
							aria-label={
								full
									? __(
											'Exit full screen',
											'pressprimer-flashcards'
									  )
									: __(
											'Full screen',
											'pressprimer-flashcards'
									  )
							}
							onClick={ () => setFull( ! full ) }
						>
							<svg viewBox="0 0 20 20" aria-hidden="true">
								<path
									d={
										full
											? 'M6.5 2v4.5H2M13.5 2v4.5H18M6.5 18v-4.5H2M13.5 18v-4.5H18'
											: 'M2 8V2h6M18 8V2h-6M2 12v6h6M18 12v6h-6'
									}
								/>
							</svg>
						</button>
					</div>

					<div
						className="stage"
						data-more={ Math.min(
							2,
							reviewing
								? queue.length - 1
								: cards.length - index - 1
						) }
					>
						<Card
							key={ turn }
							card={ swap ? swapSides( card ) : card }
							flipped={ flipped }
							position={ place }
							leaving={ leaving }
							takeFocus
							onFlip={ flip }
							onSwipe={
								reviewing
									? flipped &&
									  ( ( side ) =>
											checking
												? checkCard( side === 'right' )
												: rateCard(
														side === 'left'
															? AGAIN
															: GOOD
												  ) )
									: ( side ) =>
											browse( side === 'left' ? 1 : -1 )
							}
							swipeHints={
								checking
									? answers.map( ( answer ) => answer[ 2 ] )
									: reviewing && [
											ratings[ 0 ][ 2 ],
											ratings[ 2 ][ 2 ],
									  ]
							}
						/>
						<p
							className="feedback"
							role="status"
							data-show={ feedback !== '' || undefined }
						>
							{ feedback }
						</p>
					</div>

					{ reviewing && ! flipped && (
						<div className="controls">
							<button className="primary wide" onClick={ flip }>
								{ __(
									'Show answer',
									'pressprimer-flashcards'
								) }
							</button>
						</div>
					) }
					{ checking && flipped && (
						<div
							className="controls ratings two"
							role="group"
							aria-label={ __(
								'Did you know it?',
								'pressprimer-flashcards'
							) }
						>
							{ answers.map( ( [ right, name, label ], at ) => (
								<button
									key={ name }
									className={ `rating ${ name }` }
									aria-keyshortcuts={ String( at + 1 ) }
									onClick={ () => checkCard( right ) }
								>
									<strong>{ label }</strong>
								</button>
							) ) }
						</div>
					) }
					{ screen === 'review' && flipped && (
						<div
							className="controls ratings"
							role="group"
							aria-label={ __(
								'How well did you know it?',
								'pressprimer-flashcards'
							) }
						>
							{ ratings.map( ( [ rating, name, label ] ) => (
								<button
									key={ name }
									className={ `rating ${ name }` }
									aria-keyshortcuts={ String( rating ) }
									onClick={ () => rateCard( rating ) }
								>
									<strong>{ label }</strong>
									<span>
										{ waitLabel(
											rate(
												progress[ card.id ] ||
													initialState(),
												rating
											).interval_days
										) }
									</span>
								</button>
							) ) }
						</div>
					) }
					{ screen === 'browse' && (
						<div className="controls pager">
							<button
								className="quiet"
								disabled={ index === 0 }
								onClick={ () => browse( -1 ) }
							>
								{ __( 'Previous', 'pressprimer-flashcards' ) }
							</button>
							<button className="primary" onClick={ flip }>
								{ __( 'Flip', 'pressprimer-flashcards' ) }
							</button>
							<button
								className="quiet"
								disabled={
									! plain && index === cards.length - 1
								}
								onClick={ () => browse( 1 ) }
							>
								{ plain && index === cards.length - 1
									? __( 'Finish', 'pressprimer-flashcards' )
									: __( 'Next', 'pressprimer-flashcards' ) }
							</button>
						</div>
					) }
				</div>
			) }

			{ screen === 'finish' && (
				<Finish
					mode={ mode }
					missed={ missed.length }
					onMissed={
						missed.length ? () => startCheck( missed ) : undefined
					}
					onAgain={ mode === 'check' ? startAll : startBrowse }
					reviewed={ mode === 'cards' ? cards.length : planned }
					streak={
						deck.logged_in
							? Math.max( deck.streak, 1 )
							: streakLength(
									readStore( config.siteId ).days,
									today
							  )
					}
					counts={ counts }
					today={ today }
					onMore={
						counts.due + counts.fresh > 0 ? startReview : undefined
					}
					lesson={ lessonNote }
					onNext={
						lesson === 'sent' && deck.lesson.finished
							? () => window.location.reload()
							: undefined
					}
					onExit={ () => {
						load();
						close();
					} }
				/>
			) }
		</Frame>
	);
}

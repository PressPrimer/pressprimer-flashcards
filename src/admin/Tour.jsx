import { useCallback, useEffect, useState } from '@wordpress/element';
import { __, isRTL, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { Button, Modal, message } from 'antd';
import { LeftOutlined, RightOutlined } from '@ant-design/icons';
import { api, boot, shortcode } from './api';
import EmailAsk from './EmailAsk';
import Spot from './Spot';

const STEPS = [
	'welcome',
	'create',
	'cards',
	'theme',
	'publish',
	'page',
	'complete',
];

/**
 * Steps that point at part of a screen. `ready` unlocks the Next button.
 */
const spots = () => ( {
	create: {
		targets: [ '#pressprimer-flashcards-basics' ],
		title: __( 'Name your deck', 'pressprimer-flashcards' ),
		text: __(
			'Type a title, such as the subject or chapter. You can add a description too.',
			'pressprimer-flashcards'
		),
		side: 'end',
		ready: ( deck ) => deck.title !== '',
	},
	cards: {
		targets: [ '#pressprimer-flashcards-cardlist' ],
		title: __( 'Add a few cards', 'pressprimer-flashcards' ),
		text: __(
			'Type a question on the front and the answer on the back. An empty card is always waiting below for the next one. Add at least one card to continue.',
			'pressprimer-flashcards'
		),
		side: 'end',
		ready: ( deck ) => deck.cards > 0,
	},
	theme: {
		targets: [ '#pressprimer-flashcards-look' ],
		title: __( 'Pick a look', 'pressprimer-flashcards' ),
		text: __(
			'Choose a theme. The preview is the real card, so click it to flip it.',
			'pressprimer-flashcards'
		),
		side: 'start',
		ready: () => true,
	},
	publish: {
		targets: [
			'#pressprimer-flashcards-details',
			'.pressprimer-flashcards-editor-header .ant-btn-primary',
		],
		title: __( 'Publish it', 'pressprimer-flashcards' ),
		text: __(
			'Change the status to Published so that learners can study the deck. Then click Save Deck at the top of the page.',
			'pressprimer-flashcards'
		),
		side: 'start',
		ready: ( deck ) =>
			deck.id > 0 && deck.saved && deck.status === 'published',
	},
} );

// One at a time, so a slow request can't overwrite the step after it.
let queue = Promise.resolve();

// Losing the place in the tour is not worth an error message.
function saveStep( step ) {
	queue = queue.then( () =>
		api( '/onboarding', 'POST', { step } ).catch( () => {} )
	);

	return queue;
}

/**
 * How far the tour is.
 *
 * @param {Object} props
 * @param {string} props.step Current step.
 */
function Dots( { step } ) {
	const current = STEPS.indexOf( step );

	return (
		<span
			className="pressprimer-flashcards-dots"
			role="img"
			aria-label={ sprintf(
				/* translators: 1: number so far, 2: total number */
				__( 'Step %1$d of %2$d', 'pressprimer-flashcards' ),
				current + 1,
				STEPS.length
			) }
		>
			{ STEPS.map( ( name, index ) => (
				<i
					key={ name }
					data-state={
						( index === current && 'current' ) ||
						( index < current ? 'done' : undefined )
					}
				/>
			) ) }
		</span>
	);
}

/**
 * The setup tour: the user builds, publishes and places a real deck. Each
 * step only shows on the screen it belongs to, so leaving is always fine.
 *
 * @param {Object}   props
 * @param {string}   props.step   Current step.
 * @param {Function} props.onStep Change the step on screen.
 * @param {Object}   props.deck   The open deck: id, title, cards, status, saved.
 */
export default function Tour( { step, onStep, deck } ) {
	const [ page, setPage ] = useState( null );
	const [ working, setWorking ] = useState( false );
	// They opened the page, so Continue comes next.
	const [ viewed, setViewed ] = useState( false );
	const spot = spots()[ step ];
	const [ found, setFound ] = useState( false );

	const go = useCallback(
		( next ) => {
			onStep( next );

			return saveStep( next );
		},
		[ onStep ]
	);

	// The screens draw themselves after loading, so look for the target
	// whenever the deck or step changes.
	const selector = spot?.targets[ 0 ];
	useEffect( () => {
		setFound( Boolean( selector && document.querySelector( selector ) ) );
	}, [ selector, deck ] );

	if ( step === 'welcome' ) {
		return (
			<Modal
				open
				centered
				width={ 600 }
				footer={ null }
				className="pressprimer-flashcards-tour"
				onCancel={ () => go( 'done' ) }
			>
				<div className="pressprimer-flashcards-tour-hero">
					<img
						src={ `${ boot.images }PressPrimer-Logo.svg` }
						alt="PressPrimer"
					/>
				</div>
				<h2>
					{ __(
						'Let’s build your first flashcard deck',
						'pressprimer-flashcards'
					) }
				</h2>
				<p>
					{ __(
						'You’ll make a real deck, pick a look, and put it on a page, all in your own admin screens. You can change everything later.',
						'pressprimer-flashcards'
					) }
				</p>
				<Button
					type="primary"
					size="large"
					loading={ working }
					onClick={ async () => {
						setWorking( true );
						// Save first: the next page reads the step.
						await saveStep( 'create' );
						window.location.assign( boot.urls.newDeck );
					} }
				>
					{ __( 'Let’s Go!', 'pressprimer-flashcards' ) }
				</Button>
				<Button type="link" onClick={ () => go( 'done' ) }>
					{ __( 'Skip Tour', 'pressprimer-flashcards' ) }
				</Button>
			</Modal>
		);
	}

	if ( step === 'page' && deck?.id ) {
		const addPage = async () => {
			setWorking( true );

			try {
				setPage(
					await apiFetch( {
						path: '/wp/v2/pages',
						method: 'POST',
						data: {
							title: deck.title,
							status: 'publish',
							content: `<!-- wp:pressprimer-flashcards/deck {"deckId":${ Number(
								deck.id
							) }} /-->`,
						},
					} )
				);
			} catch ( error ) {
				message.error( error.message );
			}

			setWorking( false );
		};

		return (
			<Modal
				open
				centered
				width={ 560 }
				footer={ null }
				className="pressprimer-flashcards-tour"
				onCancel={ () => go( 'done' ) }
			>
				<div className="pressprimer-flashcards-tour-hero">
					<img src={ `${ boot.images }mascot-waving.png` } alt="" />
				</div>
				<h2>
					{ page
						? __( 'Your deck is live', 'pressprimer-flashcards' )
						: __( 'Put it on a page', 'pressprimer-flashcards' ) }
				</h2>
				<p>
					{ page &&
						__(
							'Open the page and study a card or two, the way your learners will.',
							'pressprimer-flashcards'
						) }
					{ ! page &&
						boot.canAddPages &&
						__(
							'Learners study on a page of your site. One click publishes a new page with your deck on it.',
							'pressprimer-flashcards'
						) }
					{ ! page &&
						! boot.canAddPages &&
						sprintf(
							/* translators: %s: shortcode */
							__(
								'Ask someone who edits pages to add the Flashcard Deck block, or this shortcode: %s',
								'pressprimer-flashcards'
							),
							shortcode( deck.id )
						) }
				</p>
				{ page && (
					<Button
						type={ viewed ? 'default' : 'primary' }
						size="large"
						href={ page.link }
						target="_blank"
						onClick={ () => setViewed( true ) }
					>
						{ __( 'View the Page', 'pressprimer-flashcards' ) }
					</Button>
				) }
				{ ! page && boot.canAddPages && (
					<Button
						type="primary"
						size="large"
						loading={ working }
						onClick={ addPage }
					>
						{ __( 'Create the Page', 'pressprimer-flashcards' ) }
					</Button>
				) }
				<Button
					type={
						viewed || ( ! page && ! boot.canAddPages )
							? 'primary'
							: 'default'
					}
					size="large"
					onClick={ () => go( 'complete' ) }
				>
					{ page || ! boot.canAddPages
						? __( 'Continue', 'pressprimer-flashcards' )
						: __( 'Do This Later', 'pressprimer-flashcards' ) }
				</Button>
				<Dots step={ step } />
			</Modal>
		);
	}

	if ( step === 'complete' ) {
		return (
			<Modal
				open
				centered
				width={ 580 }
				footer={ null }
				className="pressprimer-flashcards-tour"
				onCancel={ () => go( 'done' ) }
			>
				<div className="pressprimer-flashcards-tour-hero">
					<img
						src={ `${ boot.images }mascot-celebrating-confetti.png` }
						alt=""
					/>
				</div>
				<h2>{ __( 'You’re all set!', 'pressprimer-flashcards' ) }</h2>
				<p>
					{ __(
						'You can paste a whole list of cards with Add Many Cards, or import a file. Take this tour again anytime from the dashboard.',
						'pressprimer-flashcards'
					) }
				</p>
				{ boot.askEmail.wizard && <EmailAsk source="wizard" /> }
				<Button
					type="primary"
					size="large"
					onClick={ () => go( 'done' ) }
				>
					{ __( 'Close Tour', 'pressprimer-flashcards' ) }
				</Button>
			</Modal>
		);
	}

	if ( ! spot || ! found ) {
		return null;
	}

	const index = STEPS.indexOf( step );

	return (
		<Spot { ...spot } onClose={ () => go( 'done' ) }>
			<Button
				type="text"
				size="small"
				disabled={ index < 2 }
				icon={
					isRTL() ? (
						<RightOutlined aria-hidden="true" />
					) : (
						<LeftOutlined aria-hidden="true" />
					)
				}
				onClick={ () => go( STEPS[ index - 1 ] ) }
			>
				{ __( 'Back', 'pressprimer-flashcards' ) }
			</Button>
			<Dots step={ step } />
			<Button
				type="primary"
				disabled={ ! deck || ! spot.ready( deck ) }
				onClick={ () => go( STEPS[ index + 1 ] ) }
			>
				{ __( 'Next', 'pressprimer-flashcards' ) }
				{ isRTL() ? (
					<LeftOutlined aria-hidden="true" />
				) : (
					<RightOutlined aria-hidden="true" />
				) }
			</Button>
		</Spot>
	);
}

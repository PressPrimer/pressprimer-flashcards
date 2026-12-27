import { useCallback, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { Button, Modal, Tour as Spotlight, message } from 'antd';
import { api, boot, shortcode } from './api';
import EmailAsk from './EmailAsk';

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
		target: '#pressprimer-flashcards-basics',
		title: __( 'Name your deck', 'pressprimer-flashcards' ),
		text: __(
			'Type a title, such as the subject or chapter. You can add a description too.',
			'pressprimer-flashcards'
		),
		placement: 'bottom',
		ready: ( deck ) => deck.title !== '',
	},
	cards: {
		target: '#pressprimer-flashcards-cardlist',
		title: __( 'Add a few cards', 'pressprimer-flashcards' ),
		text: __(
			'Type a question on the front and press Enter. Type the answer on the back and press Enter again for the next card. Add at least one card to continue.',
			'pressprimer-flashcards'
		),
		placement: 'top',
		ready: ( deck ) => deck.cards > 0,
	},
	theme: {
		target: '#pressprimer-flashcards-look',
		title: __( 'Pick a look', 'pressprimer-flashcards' ),
		text: __(
			'Choose a theme. The preview is the real card, so click it to flip it.',
			'pressprimer-flashcards'
		),
		placement: 'left',
		ready: () => true,
	},
	publish: {
		target: '#pressprimer-flashcards-details',
		title: __( 'Publish it', 'pressprimer-flashcards' ),
		text: __(
			'Change the status to Published so that learners can study the deck, then click Save Deck.',
			'pressprimer-flashcards'
		),
		placement: 'left',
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
	const spot = spots()[ step ];
	const [ target, setTarget ] = useState( null );

	const go = useCallback(
		( next ) => {
			onStep( next );

			return saveStep( next );
		},
		[ onStep ]
	);

	// The screens draw themselves after loading, so look for the target
	// whenever the deck or step changes.
	const selector = spot?.target;
	useEffect( () => {
		setTarget( selector ? document.querySelector( selector ) : null );
	}, [ selector, deck ] );

	// The spotlight only measures again when the window changes size, but the
	// list of cards grows while the user types.
	useEffect( () => {
		if ( ! target ) {
			return;
		}

		const observer = new window.ResizeObserver( () =>
			window.dispatchEvent( new window.Event( 'resize' ) )
		);

		observer.observe( target );

		return () => observer.disconnect();
	}, [ target ] );

	const place = ( current ) =>
		sprintf(
			/* translators: 1: current step, 2: number of steps */
			__( '%1$d of %2$d', 'pressprimer-flashcards' ),
			STEPS.indexOf( current ) + 1,
			STEPS.length
		);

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
				<img
					src={ `${ boot.images }PressPrimer-Logo.svg` }
					alt="PressPrimer"
				/>
				<h2>
					{ __(
						'Let’s build your first deck',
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
				<Button type="text" onClick={ () => go( 'done' ) }>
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
				<img src={ `${ boot.images }mascot-waving.png` } alt="" />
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
						type="primary"
						size="large"
						href={ page.link }
						target="_blank"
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
				<Button type="text" onClick={ () => go( 'complete' ) }>
					{ page || ! boot.canAddPages
						? __( 'Continue', 'pressprimer-flashcards' )
						: __( 'Do This Later', 'pressprimer-flashcards' ) }
				</Button>
				<small>{ place( step ) }</small>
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
				<img
					src={ `${ boot.images }mascot-celebrating-confetti.png` }
					alt=""
				/>
				<h2>{ __( 'You’re all set!', 'pressprimer-flashcards' ) }</h2>
				<p>
					{ __(
						'You can paste a whole list of cards with Add Many Cards, or import a CSV file. Take this tour again anytime from the dashboard.',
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

	if ( ! spot || ! target ) {
		return null;
	}

	const index = STEPS.indexOf( step );

	return (
		<Spotlight
			open
			// Below Ant Design's own windows and menus, which must stay usable.
			zIndex={ 900 }
			onClose={ () => go( 'done' ) }
			steps={ [
				{
					title: spot.title,
					description: spot.text,
					target: () => target,
					placement: spot.placement,
					// The button to click is outside the lit part.
					mask: step !== 'publish',
				},
			] }
			actionsRender={ () => (
				<>
					<small className="pressprimer-flashcards-muted">
						{ place( step ) }
					</small>
					{ index > 1 && (
						<Button
							size="small"
							onClick={ () => go( STEPS[ index - 1 ] ) }
						>
							{ __( 'Back', 'pressprimer-flashcards' ) }
						</Button>
					) }
					<Button
						size="small"
						type="primary"
						disabled={ ! deck || ! spot.ready( deck ) }
						onClick={ () => go( STEPS[ index + 1 ] ) }
					>
						{ __( 'Next', 'pressprimer-flashcards' ) }
					</Button>
				</>
			) }
		/>
	);
}

import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * What studying means for the LMS lesson the deck is in.
 *
 * @param {Object}   props
 * @param {Object}   props.state    { completion, complete, ready, finished } from the server.
 * @param {number}   props.left     Cards never answered.
 * @param {string}   props.mode     The deck's study mode.
 * @param {string}   props.step     Where completing the lesson is: waiting, sending, failed or sent.
 * @param {boolean}  props.finished Whether a session just ended.
 * @param {Function} props.onFinish Ask the server to complete the lesson.
 */
export default function Lesson( {
	state,
	left,
	mode,
	step,
	finished,
	onFinish,
} ) {
	// The page still shows the lesson as it was. The finish screen has this
	// as its main button.
	const reload = step === 'sent' && ! finished && (
		<button className="quiet" onClick={ () => window.location.reload() }>
			{ __( 'Continue', 'pressprimer-flashcards' ) }
		</button>
	);
	let text;
	let action = null;

	if ( step === 'waiting' || step === 'sending' ) {
		text = __( 'Completing the lesson…', 'pressprimer-flashcards' );
	} else if ( step === 'failed' ) {
		text = __(
			'The lesson could not be completed.',
			'pressprimer-flashcards'
		);
		action = (
			<button className="quiet" onClick={ onFinish }>
				{ __( 'Try again', 'pressprimer-flashcards' ) }
			</button>
		);
	} else if ( state.complete ) {
		text = __( 'Lesson complete', 'pressprimer-flashcards' );
		action = reload;
	} else if ( state.finished ) {
		text = __(
			'Flashcards done. This lesson has more to finish.',
			'pressprimer-flashcards'
		);
		action = reload;
	} else if ( state.ready && ! finished ) {
		text = __(
			'You have studied every card in this lesson.',
			'pressprimer-flashcards'
		);
		action = (
			<button className="quiet" onClick={ onFinish }>
				{ __( 'Complete lesson', 'pressprimer-flashcards' ) }
			</button>
		);
	} else if ( mode !== 'spaced' ) {
		text = __(
			'Go through all the cards to complete this lesson.',
			'pressprimer-flashcards'
		);
	} else if ( state.completion === 'all' ) {
		text = sprintf(
			/* translators: %d: number of cards */
			_n(
				'Rate %d more card to complete this lesson.',
				'Rate %d more cards to complete this lesson.',
				left,
				'pressprimer-flashcards'
			),
			left
		);
	} else {
		text = __(
			'Finish a review to complete this lesson.',
			'pressprimer-flashcards'
		);
	}

	return (
		<div className="notice lesson" role="status">
			{ text }
			{ action && <span>{ action }</span> }
		</div>
	);
}

import { useEffect, useRef } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import Ring from './Ring';
import { nextReviewLabel } from './dates';
import { prefersReducedMotion } from './motion';

const CONFETTI = Array.from( { length: 36 }, ( unused, index ) => ( {
	'--x': `${ ( index * 47 ) % 100 }%`,
	'--drift': `${ ( ( index * 31 ) % 90 ) - 45 }px`,
	'--spin': `${ 240 + ( ( index * 83 ) % 480 ) }deg`,
	'--delay': `${ ( ( index * 13 ) % 40 ) * 10 }ms`,
	'--hue': index % 4,
} ) );

/**
 * End of a review session.
 *
 * @param {Object}   props
 * @param {string}   props.mode     The deck's study mode.
 * @param {number}   props.missed   Cards missed, for right or wrong.
 * @param {Function} props.onMissed Study those again; omit when there are none.
 * @param {Function} props.onAgain  Start over, in a deck without spaced practice.
 * @param {number}   props.reviewed Cards finished in this session.
 * @param {number}   props.streak   Days in a row, today included.
 * @param {Object}   props.counts   Deck counts after the session.
 * @param {string}   props.today    Learner's date.
 * @param {Object}   props.lesson   What it means for the LMS lesson, if in one.
 * @param {Function} props.onMore   Start another session; omit when none is left.
 * @param {Function} props.onExit   Back to the start screen.
 * @param {Function} props.onNext   On in the LMS course instead, after the lesson's deck is done.
 */
export default function Finish( {
	mode,
	missed,
	onMissed,
	onAgain,
	reviewed,
	streak,
	counts,
	today,
	lesson,
	onMore,
	onExit,
	onNext,
} ) {
	const heading = useRef();

	const spaced = mode === 'spaced';
	const again = [
		onMissed && [
			__( 'Study the ones I missed', 'pressprimer-flashcards' ),
			onMissed,
		],
		! spaced && [ __( 'Start again', 'pressprimer-flashcards' ), onAgain ],
		spaced &&
			onMore && [ __( 'Keep going', 'pressprimer-flashcards' ), onMore ],
	].filter( Boolean );

	useEffect( () => heading.current.focus( { preventScroll: true } ), [] );

	return (
		<div className="finish">
			{ ! prefersReducedMotion() && (
				<div className="confetti" aria-hidden="true">
					{ CONFETTI.map( ( style, index ) => (
						<i
							key={ index }
							style={ style }
							data-hue={ index % 4 }
						/>
					) ) }
				</div>
			) }
			{ spaced && (
				<Ring
					caption
					value={ counts.mastered }
					started={ counts.total - counts.fresh }
					total={ counts.total }
				/>
			) }
			<h2 ref={ heading } tabIndex={ -1 }>
				{ mode === 'check' &&
					sprintf(
						/* translators: 1: cards they knew, 2: cards in this round */
						__( 'You knew %1$d of %2$d', 'pressprimer-flashcards' ),
						reviewed - missed,
						reviewed
					) }
				{ spaced && __( 'Session complete', 'pressprimer-flashcards' ) }
				{ mode === 'cards' &&
					__( 'Deck complete', 'pressprimer-flashcards' ) }
			</h2>
			{ mode !== 'check' && (
				<p>
					{ sprintf(
						/* translators: %d: number of cards */
						_n(
							'You reviewed %d card.',
							'You reviewed %d cards.',
							reviewed,
							'pressprimer-flashcards'
						),
						reviewed
					) }{ ' ' }
					{ spaced &&
						counts.nextDue &&
						nextReviewLabel( today, counts.nextDue ) }
				</p>
			) }
			{ mode === 'check' && ! missed && (
				<p>
					{ __(
						'You got every card right.',
						'pressprimer-flashcards'
					) }
				</p>
			) }
			{ spaced && streak > 1 && (
				<p className="streak">
					{ sprintf(
						/* translators: %d: number of days in a row */
						__( '%d days in a row', 'pressprimer-flashcards' ),
						streak
					) }
				</p>
			) }
			{ lesson }
			<div className="actions">
				{ onNext && (
					<button className="primary" onClick={ onNext }>
						{ __( 'Continue', 'pressprimer-flashcards' ) }
					</button>
				) }
				{ again.map( ( [ label, onClick ], index ) => (
					<button
						key={ label }
						className={ onNext || index ? 'quiet' : 'primary' }
						onClick={ onClick }
					>
						{ label }
					</button>
				) ) }
				{ ! onNext && (
					<button
						className={ again.length ? 'quiet' : 'primary' }
						onClick={ onExit }
					>
						{ __( 'Done', 'pressprimer-flashcards' ) }
					</button>
				) }
			</div>
		</div>
	);
}

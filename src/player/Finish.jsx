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
			<Ring
				caption
				value={ counts.mastered }
				started={ counts.total - counts.fresh }
				total={ counts.total }
			/>
			<h2 ref={ heading } tabIndex={ -1 }>
				{ __( 'Session complete', 'pressprimer-flashcards' ) }
			</h2>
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
				{ counts.nextDue && nextReviewLabel( today, counts.nextDue ) }
			</p>
			{ streak > 1 && (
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
				{ onMore && (
					<button
						className={ onNext ? 'quiet' : 'primary' }
						onClick={ onMore }
					>
						{ __( 'Keep going', 'pressprimer-flashcards' ) }
					</button>
				) }
				{ ! onNext && (
					<button
						className={ onMore ? 'quiet' : 'primary' }
						onClick={ onExit }
					>
						{ __( 'Done', 'pressprimer-flashcards' ) }
					</button>
				) }
			</div>
		</div>
	);
}

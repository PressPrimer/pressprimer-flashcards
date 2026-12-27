import { __, sprintf } from '@wordpress/i18n';

const LENGTH = 2 * Math.PI * 42;

/**
 * Mastery ring: a solid arc for mastered cards, a lighter one for started.
 *
 * @param {Object}  props
 * @param {number}  props.value   Cards mastered.
 * @param {number}  props.started Cards studied at least once.
 * @param {number}  props.total   Cards in the deck.
 * @param {boolean} props.caption Show what the number means.
 */
export default function Ring( { value, started = 0, total, caption } ) {
	const arc = ( name, count ) =>
		count > 0 && (
			<circle
				className={ name }
				cx="50"
				cy="50"
				r="42"
				style={ {
					strokeDasharray: LENGTH,
					strokeDashoffset: LENGTH * ( 1 - count / total ),
					'--ring-empty': LENGTH,
				} }
			/>
		);
	const ring = (
		<div
			className="ring"
			role="img"
			aria-label={ sprintf(
				/* translators: 1: cards mastered, 2: cards in the deck */
				__( '%1$d of %2$d cards mastered', 'pressprimer-flashcards' ),
				value,
				total
			) }
		>
			<svg viewBox="0 0 100 100" aria-hidden="true">
				<circle className="ring-track" cx="50" cy="50" r="42" />
				{ arc( 'ring-started', started ) }
				{ arc( 'ring-value', value ) }
			</svg>
			<span aria-hidden="true">
				{ total ? Math.round( ( value / total ) * 100 ) : 0 }%
			</span>
		</div>
	);

	if ( ! caption ) {
		return ring;
	}

	return (
		<div className="ring-box">
			{ ring }
			<span aria-hidden="true">
				{ __( 'Mastered', 'pressprimer-flashcards' ) }
			</span>
		</div>
	);
}

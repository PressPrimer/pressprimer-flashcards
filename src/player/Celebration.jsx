import { prefersReducedMotion } from './motion';

const PIECES = Array.from( { length: 36 }, ( unused, index ) => ( {
	'--x': `${ ( index * 47 ) % 100 }%`,
	'--drift': `${ ( ( index * 31 ) % 90 ) - 45 }px`,
	'--spin': `${ 240 + ( ( index * 83 ) % 480 ) }deg`,
	'--delay': `${ ( ( index * 13 ) % 40 ) * 10 }ms`,
	// Fireworks: three bursts of twelve sparks.
	'--burst-x': `${ [ 24, 74, 48 ][ index % 3 ] }%`,
	'--burst-y': `${ [ 30, 24, 52 ][ index % 3 ] }%`,
	'--angle': `${ Math.floor( index / 3 ) * 30 }deg`,
	'--reach': `${ 70 + ( ( index * 17 ) % 40 ) }px`,
	'--wait': `${ ( index % 3 ) * 420 }ms`,
} ) );
const COUNT = { confetti: 36, balloons: 12, fireworks: 36 };

/**
 * The animation at the end of a deck. People who asked their device for less
 * motion never see it.
 *
 * @param {Object} props
 * @param {string} props.kind confetti, balloons, fireworks or none.
 */
export default function Celebration( { kind } ) {
	if ( ! COUNT[ kind ] || prefersReducedMotion() ) {
		return null;
	}

	return (
		<div className="confetti" data-kind={ kind } aria-hidden="true">
			{ PIECES.slice( 0, COUNT[ kind ] ).map( ( style, index ) => (
				<i key={ index } style={ style } data-hue={ index % 4 } />
			) ) }
		</div>
	);
}

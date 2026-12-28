/**
 * Spaced practice scheduler for guests and for the interval shown on each
 * rating button.
 *
 * The same algorithm as PressPrimer_Flashcards_Scheduler in PHP. Both run
 * against tests/fixtures/scheduler.json; change them together.
 */
export const AGAIN = 1;
export const HARD = 2;
export const GOOD = 3;
export const EASY = 4;

export const MASTERED_DAYS = 21;

const MIN_EASE = 1.3;
const MAX_EASE = 3.5;
const MAX_INTERVAL = 365;

const EASE_CHANGE = {
	[ AGAIN ]: -0.32,
	[ HARD ]: -0.14,
	[ GOOD ]: 0,
	[ EASY ]: 0.1,
};

const round = ( number ) => Math.floor( number + 0.5 );

/**
 * A card's state after someone said whether they knew it, in a deck without
 * ratings. The same as PressPrimer_Flashcards_Progress::check().
 *
 * @param {Object}  state Current state, with due_on when it was saved before.
 * @param {boolean} right Whether they knew it.
 * @param {string}  today Learner's date.
 * @return {Object} New state. Without moved, the due date stays.
 */
export function check( state, right, today ) {
	if ( ! right ) {
		return {
			...rate( state, AGAIN ),
			lapses: state.lapses + 1,
			mastered: false,
			moved: true,
		};
	}

	const due = ! state.due_on || state.due_on <= today;

	return {
		...( due ? rate( state, GOOD ) : state ),
		mastered: true,
		moved: due,
	};
}

export function initialState() {
	return { ease: 2.5, interval_days: 0, repetitions: 0, lapses: 0 };
}

/**
 * Apply a rating. An interval of 0 means the card comes back in the same
 * session.
 *
 * @param {Object} state  Current state (see initialState()).
 * @param {number} rating 1 Again, 2 Hard, 3 Good, 4 Easy.
 * @return {Object} New state.
 */
export function rate( state, rating ) {
	const changed = round( ( state.ease + EASE_CHANGE[ rating ] ) * 100 ) / 100;
	const ease = Math.min( MAX_EASE, Math.max( MIN_EASE, changed ) );

	if ( rating === AGAIN ) {
		return {
			ease,
			interval_days: 0,
			repetitions: 0,
			lapses: state.lapses + ( state.repetitions > 0 ? 1 : 0 ),
		};
	}

	const last = state.interval_days;
	let steps = [ last * 1.2, last * ease, last * ease * 1.3 ];

	if ( state.repetitions === 0 ) {
		steps = [ 1, 2, 4 ];
	} else if ( state.repetitions === 1 ) {
		steps = [ 3, 6, 8 ];
	}

	// Each button waits at least a day longer than the one before it.
	const hard = Math.max( last + 1, round( steps[ 0 ] ) );
	const good = Math.max( hard + 1, round( steps[ 1 ] ) );
	const easy = Math.max( good + 1, round( steps[ 2 ] ) );

	return {
		ease,
		interval_days: Math.min(
			MAX_INTERVAL,
			{ [ HARD ]: hard, [ GOOD ]: good, [ EASY ]: easy }[ rating ]
		),
		repetitions: state.repetitions + 1,
		lapses: state.lapses,
	};
}

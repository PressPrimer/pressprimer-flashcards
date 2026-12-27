/**
 * Study session logic: which cards to show, and in what order.
 */
import { MASTERED_DAYS } from '../shared/scheduler';

/**
 * Cards to study now: everything due, oldest first, then new cards in deck
 * order up to a limit.
 *
 * @param {Object[]} cards    Deck cards.
 * @param {Object}   progress Card id => saved progress.
 * @param {string}   today    Learner's date as Y-m-d.
 * @param {number}   newLimit Most new cards in one session.
 * @return {number[]} Card ids.
 */
export function buildQueue( cards, progress, today, newLimit ) {
	const due = cards
		.filter(
			( { id } ) => progress[ id ] && progress[ id ].due_on <= today
		)
		.sort( ( a, b ) =>
			progress[ a.id ].due_on.localeCompare( progress[ b.id ].due_on )
		);
	const fresh = cards.filter( ( { id } ) => ! progress[ id ] );

	return [ ...due, ...fresh.slice( 0, newLimit ) ].map( ( { id } ) => id );
}

/**
 * The queue after the first card is rated. A card rated Again comes back
 * after a few others.
 *
 * @param {number[]} queue Card ids; the first one was just rated.
 * @param {boolean}  again Whether it was rated Again.
 * @return {number[]} Remaining card ids.
 */
export function advanceQueue( queue, again ) {
	const [ current, ...rest ] = queue;

	return again
		? [ ...rest.slice( 0, 3 ), current, ...rest.slice( 3 ) ]
		: rest;
}

/**
 * Counts for a deck's start screen.
 *
 * @param {Object[]} cards    Deck cards.
 * @param {Object}   progress Card id => saved progress.
 * @param {string}   today    Learner's date as Y-m-d.
 * @return {Object} { total, due, fresh, mastered, nextDue }.
 */
export function deckCounts( cards, progress, today ) {
	const saved = cards.map( ( { id } ) => progress[ id ] ).filter( Boolean );
	const later = saved
		.map( ( { due_on: dueOn } ) => dueOn )
		.filter( ( dueOn ) => dueOn > today )
		.sort();

	return {
		total: cards.length,
		due: saved.length - later.length,
		fresh: cards.length - saved.length,
		mastered: saved.filter(
			( { interval_days: days } ) => days >= MASTERED_DAYS
		).length,
		nextDue: later[ 0 ] || null,
	};
}

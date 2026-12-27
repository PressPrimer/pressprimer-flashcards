/**
 * Calendar dates as Y-m-d strings, and how they read on screen.
 */
import { __, _n, sprintf } from '@wordpress/i18n';

const DAY = 86400000;

/**
 * Today's date where the learner is.
 *
 * @param {Date} now Current time.
 * @return {string} Date as Y-m-d.
 */
export function localToday( now = new Date() ) {
	const pad = ( number ) => String( number ).padStart( 2, '0' );

	return `${ now.getFullYear() }-${ pad( now.getMonth() + 1 ) }-${ pad(
		now.getDate()
	) }`;
}

export function addDays( date, days ) {
	return new Date( Date.parse( `${ date }T00:00:00Z` ) + days * DAY )
		.toISOString()
		.slice( 0, 10 );
}

export function daysBetween( from, to ) {
	return Math.round(
		( Date.parse( `${ to }T00:00:00Z` ) -
			Date.parse( `${ from }T00:00:00Z` ) ) /
			DAY
	);
}

/**
 * Days in a row up to today. A streak lasts until a whole day is missed.
 *
 * @param {string[]} days  Dates studied.
 * @param {string}   today Learner's date.
 * @return {number} Streak length.
 */
export function streakLength( days, today ) {
	const studied = new Set( days );
	let day = studied.has( today ) ? today : addDays( today, -1 );
	let streak = 0;

	while ( studied.has( day ) ) {
		streak++;
		day = addDays( day, -1 );
	}

	return streak;
}

/**
 * A wait as shown on a rating button.
 *
 * @param {number} days Days until the card returns; 0 is this session.
 * @return {string} Label.
 */
export function waitLabel( days ) {
	if ( days === 0 ) {
		return __( 'Soon', 'pressprimer-flashcards' );
	}

	if ( days < 30 ) {
		return sprintf(
			/* translators: %d: number of days */
			_n( '%d day', '%d days', days, 'pressprimer-flashcards' ),
			days
		);
	}

	if ( days < 365 ) {
		const months = Math.round( days / 30.4 );

		return sprintf(
			/* translators: %d: number of months */
			_n( '%d month', '%d months', months, 'pressprimer-flashcards' ),
			months
		);
	}

	return __( '1 year', 'pressprimer-flashcards' );
}

/**
 * When the next review is.
 *
 * @param {string} today Learner's date.
 * @param {string} due   Next due date.
 * @return {string} Sentence.
 */
export function nextReviewLabel( today, due ) {
	const days = daysBetween( today, due );

	if ( days <= 1 ) {
		return __( 'Next review tomorrow.', 'pressprimer-flashcards' );
	}

	return sprintf(
		/* translators: %d: number of days */
		_n(
			'Next review in %d day.',
			'Next review in %d days.',
			days,
			'pressprimer-flashcards'
		),
		days
	);
}

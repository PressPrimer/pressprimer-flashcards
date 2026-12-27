import apiFetch from '@wordpress/api-fetch';

export const api = ( path, method = 'GET', data = undefined ) =>
	apiFetch( { path: `/pressprimer-flashcards/v1${ path }`, method, data } );

/**
 * Most cards the server accepts at once.
 */
export const BATCH = 500;

/**
 * What PHP passes to the admin app.
 */
export const boot = window.pressprimer_flashcards_admin || {};

export const shortcode = ( id ) => `[pressprimer_flashcards_deck id="${ id }"]`;

export const deckUrl = ( id ) =>
	`${ boot.urls.decks }&action=edit&deck=${ Number( id ) }`;

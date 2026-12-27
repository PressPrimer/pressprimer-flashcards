import apiFetch from '@wordpress/api-fetch';

export const api = ( path, method = 'GET', data = undefined ) =>
	apiFetch( { path: `/pressprimer-flashcards/v1${ path }`, method, data } );

/**
 * Most cards the server accepts at once.
 */
export const BATCH = 500;

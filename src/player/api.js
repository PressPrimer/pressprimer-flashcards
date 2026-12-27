/**
 * REST requests for the player.
 *
 * Not @wordpress/api-fetch: it always sends a nonce, and a nonce saved in a
 * cached page has expired by the time a guest sends it, which WordPress
 * refuses. Guests need no nonce, so none is sent for them.
 */
const config = window.pressprimer_flashcards_player || {};
let nonce = config.nonce || '';

export default config;

export const timezone = () => {
	try {
		return Intl.DateTimeFormat().resolvedOptions().timeZone || '';
	} catch ( error ) {
		return '';
	}
};

export function buildUrl( root, path, query = {} ) {
	const search = new URLSearchParams( query ).toString();
	const url = root.replace( /\/$/, '' ) + path;

	// Plain permalinks already have a query string: ?rest_route=/...
	return search ? url + ( url.includes( '?' ) ? '&' : '?' ) + search : url;
}

async function send( path, { method = 'GET', query, body } = {} ) {
	const headers = {};

	if ( nonce ) {
		headers[ 'X-WP-Nonce' ] = nonce;
	}

	if ( body ) {
		headers[ 'Content-Type' ] = 'application/json';
	}

	const response = await window.fetch( buildUrl( config.root, path, query ), {
		method,
		headers,
		credentials: 'same-origin',
		body: body && JSON.stringify( body ),
	} );
	const data = await response.json().catch( () => ( {} ) );

	if ( ! response.ok ) {
		const error = new Error( data.message || response.statusText );
		error.code = data.code;
		throw error;
	}

	return data;
}

export async function request( path, options ) {
	try {
		return await send( path, options );
	} catch ( error ) {
		if ( ! nonce || error.code !== 'rest_cookie_invalid_nonce' ) {
			throw error;
		}

		// The page was open long enough for the nonce to expire.
		const response = await window.fetch( config.nonceUrl, {
			credentials: 'same-origin',
		} );

		if ( ! response.ok ) {
			throw error;
		}

		nonce = ( await response.text() ).trim();

		return send( path, options );
	}
}

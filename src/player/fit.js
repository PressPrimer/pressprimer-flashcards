const LEAST_IMAGE = 120;
const USUAL_IMAGE = 230;
const LEAST_TEXT = 15;

/**
 * Find the largest value that still fits.
 *
 * @param {Function} apply Try a value.
 * @param {Function} fits  Whether everything fits now.
 * @param {number}   most  Value to start with.
 * @param {number}   least Smallest value allowed.
 * @return {boolean} Whether one was found. If not, the smallest is applied.
 */
export function largest( apply, fits, most, least ) {
	apply( most );

	if ( fits() ) {
		return true;
	}

	apply( least );

	if ( ! fits() ) {
		return false;
	}

	let low = least;
	let high = most;

	for ( let step = 0; step < 6; step++ ) {
		const middle = ( low + high ) / 2;

		apply( middle );

		if ( fits() ) {
			low = middle;
		} else {
			high = middle;
		}
	}

	apply( low );

	return true;
}

/**
 * Make what a side holds fit the card: images get smaller first, then text,
 * but never so small that it is hard to read. A side that is still too long
 * keeps its usual size and scrolls.
 *
 * @param {Element} box Scrolling part of a side.
 * @return {boolean} Whether everything fits.
 */
export function fitCard( box ) {
	const view = box.ownerDocument.defaultView;
	const padding = view.getComputedStyle( box );
	const room =
		box.clientHeight -
		parseFloat( padding.paddingTop ) -
		parseFloat( padding.paddingBottom );
	const texts = [ ...box.querySelectorAll( '.content, .explanation' ) ];
	const fits = () => box.scrollHeight <= box.clientHeight + 1;
	const setImage = ( size ) =>
		box.style.setProperty( '--image', `${ Math.floor( size ) }px` );
	const reset = () =>
		texts.forEach( ( text ) => ( text.style.fontSize = '' ) );

	reset();

	// Not on screen.
	if ( ! ( room > 0 ) ) {
		return true;
	}

	if ( largest( setImage, fits, room, Math.min( room, LEAST_IMAGE ) ) ) {
		return true;
	}

	const sizes = texts.map( ( text ) =>
		parseFloat( view.getComputedStyle( text ).fontSize )
	);
	const setText = ( share ) =>
		texts.forEach( ( text, index ) => {
			const size = sizes[ index ];

			text.style.fontSize = `${ Math.max(
				Math.min( size, LEAST_TEXT ),
				size * share
			) }px`;
		} );

	if ( largest( setText, fits, 1, 0.5 ) ) {
		return true;
	}

	reset();
	setImage( Math.min( room, USUAL_IMAGE ) );

	return fits();
}

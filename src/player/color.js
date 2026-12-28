/**
 * Black or white, whichever reads better on a color.
 *
 * @param {string} hex Color as #rgb or #rrggbb.
 * @return {string} Text color.
 */
export function textOn( hex ) {
	const full = hex.length === 4 ? hex.replace( /[^#]/g, '$&$&' ) : hex;
	const [ r, g, b ] = [ 1, 3, 5 ]
		.map(
			( start ) => parseInt( full.slice( start, start + 2 ), 16 ) / 255
		)
		.map( ( value ) =>
			value <= 0.03928
				? value / 12.92
				: Math.pow( ( value + 0.055 ) / 1.055, 2.4 )
		);
	const luminance = 0.2126 * r + 0.7152 * g + 0.0722 * b;

	// The point where black and white give equal contrast.
	return luminance > 0.179 ? '#000000' : '#ffffff';
}

/**
 * Whether an element is on a dark page. Its text color tells, also when the
 * page behind it is a picture or a gradient.
 *
 * @param {Element} element Element outside the player's own styles.
 * @return {boolean} True when the text around it is light.
 */
export function isOnDark( element ) {
	const canvas = element.ownerDocument.createElement( 'canvas' );
	canvas.width = canvas.height = 1;
	const context = canvas.getContext( '2d' );

	if ( ! context ) {
		return false;
	}

	// The canvas understands every way to write a color.
	context.fillStyle =
		element.ownerDocument.defaultView.getComputedStyle( element ).color;
	context.fillRect( 0, 0, 1, 1 );
	const [ r, g, b ] = context.getImageData( 0, 0, 1, 1 ).data;

	return 0.299 * r + 0.587 * g + 0.114 * b > 170;
}

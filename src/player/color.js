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

/**
 * Themes with their own stylesheet and font, loaded only when used.
 */
import config from './api';

const LATIN =
	'U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD';
const LATIN_EXT =
	'U+0100-02BA, U+02BD-02C5, U+02C7-02CC, U+02CE-02D7, U+02DD-02FF, U+1D00-1DBF, U+1E00-1E9F, U+1EF2-1EFF, U+2020, U+20A0-20AB, U+20AD-20C4, U+2113, U+2C60-2C7F, U+A720-A7FF';

const BRICOLAGE = [
	'PressPrimer Flashcards Bricolage',
	'bricolage-grotesque',
	'400 800',
];
const INTER = [ 'PressPrimer Flashcards Inter', 'inter', '400 700' ];
const FONTS = {
	atelier: [
		[ 'PressPrimer Flashcards Newsreader', 'newsreader', '400 600' ],
		INTER,
	],
	studio: [ INTER ],
	selvedge: [
		BRICOLAGE,
		[ 'PressPrimer Flashcards DM Sans', 'dm-sans', '400 800' ],
	],
	riso: [ BRICOLAGE ],
};
const added = {};

/**
 * Prepare a theme's artwork.
 *
 * Fonts belong to the document, because a shadow root ignores @font-face.
 * The browser downloads each file only when a character needs it.
 *
 * @param {string} theme Theme id.
 * @return {string} Stylesheet URL, or an empty string if it has none.
 */
export function themeStylesheet( theme ) {
	if ( ! FONTS[ theme ] ) {
		return '';
	}

	FONTS[ theme ].forEach( ( [ family, file, weight ] ) => {
		if ( added[ family ] || ! window.FontFace ) {
			return;
		}

		added[ family ] = true;
		[
			[ 'latin', LATIN ],
			[ 'latin-ext', LATIN_EXT ],
		].forEach( ( [ subset, unicodeRange ] ) =>
			document.fonts.add(
				new window.FontFace(
					family,
					`url("${ config.assets }fonts/${ file }-${ subset }.woff2")`,
					{ weight, unicodeRange, display: 'swap' }
				)
			)
		);
	} );

	return `${ config.assets }css/themes/${ theme }.css?ver=${ config.version }`;
}

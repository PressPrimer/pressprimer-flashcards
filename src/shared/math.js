/**
 * Math notation (LaTeX), drawn by KaTeX. It loads only when a card needs it.
 */
const config = () => window.pressprimer_flashcards_player || {};

// The same ones as PressPrimer Quiz, so questions and cards can move over.
const OPTIONS = {
	delimiters: [
		{ left: '\\(', right: '\\)', display: false },
		{ left: '\\[', right: '\\]', display: true },
		{ left: '$$', right: '$$', display: true },
	],
	// Show a mistake in red instead of stopping, and keep links, huge sizes
	// and endless macros out.
	throwOnError: false,
	errorColor: '#cc0000',
	trust: false,
	strict: 'ignore',
	maxSize: 100,
	maxExpand: 1000,
	output: 'htmlAndMathml',
	ignoredTags: [ 'script', 'style', 'textarea', 'pre', 'code', 'option' ],
};

let loading;

const script = ( url ) =>
	new Promise( ( resolve, reject ) => {
		const element = document.createElement( 'script' );

		element.src = url;
		element.onload = resolve;
		element.onerror = reject;
		document.head.append( element );
	} );

const folder = () => `${ config().assets }vendor/katex/`;

// Fonts only load from a stylesheet in the page itself, and the rules only
// reach a shadow root from inside it, so both get the stylesheet.
function addStyles( root ) {
	const href = `${ folder() }katex.min.css`;
	const place = root === document ? document.head : root;

	if ( ! place.querySelector( `link[href="${ href }"]` ) ) {
		const link = document.createElement( 'link' );

		link.rel = 'stylesheet';
		link.href = href;
		place.append( link );
	}
}

export const hasMath = ( html ) => /\\\(|\\\[|\$\$/.test( html );

/**
 * Load KaTeX, once.
 *
 * @return {Promise} Settles when it can be used.
 */
export function loadMath() {
	if ( ! loading ) {
		addStyles( document );
		loading = ( async () => {
			// Another plugin may have loaded it already.
			if ( ! window.katex ) {
				await script( `${ folder() }katex.min.js` );
			}

			if ( ! window.renderMathInElement ) {
				await script( `${ folder() }contrib/auto-render.min.js` );
			}
		} )();
		loading.catch( () => {
			loading = null;
		} );
	}

	return loading;
}

function draw( element ) {
	const walker = document.createTreeWalker(
		element,
		window.NodeFilter.SHOW_TEXT
	);

	// Editors store some spaces as fixed ones, which KaTeX doesn't know.
	while ( walker.nextNode() ) {
		const node = walker.currentNode;

		if ( node.nodeValue.includes( '\u00a0' ) ) {
			node.nodeValue = node.nodeValue.replace( /\u00a0/g, ' ' );
		}
	}

	window.renderMathInElement( element, OPTIONS );
}

/**
 * Draw the math in an element. Without KaTeX the notation stays readable text.
 *
 * @param {Element} element Element with text.
 */
export function renderMath( element ) {
	if ( ! hasMath( element.textContent ) ) {
		return;
	}

	addStyles( element.getRootNode() );

	if ( window.katex && window.renderMathInElement ) {
		draw( element );
	} else {
		loadMath().then(
			() => element.isConnected && draw( element ),
			() => {}
		);
	}
}

/**
 * Draw one expression, for the preview while someone writes it.
 *
 * @param {string}  latex   Expression without delimiters.
 * @param {Element} element Where to draw.
 * @param {boolean} display Whether it stands on its own line.
 */
export async function renderExpression( latex, element, display ) {
	await loadMath();

	if ( latex ) {
		window.katex.render( latex, element, {
			...OPTIONS,
			displayMode: display,
		} );
	} else {
		element.textContent = '';
	}
}

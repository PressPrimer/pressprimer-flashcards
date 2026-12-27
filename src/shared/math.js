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

// Our own copy. Another plugin's can be a version our styles don't fit.
let katex;
let renderIn;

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
			const { katex: theirs, renderMathInElement: theirRender } = window;

			await script( `${ folder() }katex.min.js` );
			await script( `${ folder() }contrib/auto-render.min.js` );
			katex = window.katex;
			renderIn = window.renderMathInElement;

			// Other plugins keep the one they loaded.
			window.katex = theirs || katex;
			window.renderMathInElement = theirRender || renderIn;
		} )();
		loading.catch( () => {
			loading = null;
		} );
	}

	return loading;
}

// KaTeX's own size, and the smallest that is still easy to read. Anything
// wider than that can be scrolled.
const SIZE = 1.21;
const SMALLEST = 0.5;

/**
 * Shrink formulas that are wider than the element.
 *
 * @param {Element} element Element with drawn math.
 */
function fit( element ) {
	const room = element.clientWidth;

	if ( ! room ) {
		return;
	}

	element.querySelectorAll( '.katex' ).forEach( ( formula ) => {
		formula.style.fontSize = '';

		// A formula in a line of text can wrap between its parts.
		const parts = [ ...formula.querySelectorAll( '.katex-base' ) ].map(
			( part ) => part.offsetWidth
		);
		const width = formula.closest( '.katex-display' )
			? parts.reduce( ( sum, part ) => sum + part, 0 )
			: Math.max( 0, ...parts );

		if ( width > room ) {
			const scale = Math.max( SMALLEST, ( room / width ) * 0.98 );

			formula.style.fontSize = `${ SIZE * scale }em`;
		}
	} );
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

	renderIn( element, OPTIONS );

	// Sizes change with the screen, and when the styles and fonts arrive.
	// The next frame, because fitting changes the sizes being watched.
	let frame;
	const observer = new window.ResizeObserver( () => {
		window.cancelAnimationFrame( frame );
		frame = window.requestAnimationFrame( () => fit( element ) );
	} );

	observer.observe( element );
	element
		.querySelectorAll( '.katex-base' )
		.forEach( ( part ) => observer.observe( part ) );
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

	if ( renderIn ) {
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
		katex.render( latex, element, {
			...OPTIONS,
			displayMode: display,
		} );
	} else {
		element.textContent = '';
	}
}

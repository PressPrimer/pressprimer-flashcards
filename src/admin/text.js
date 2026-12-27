/**
 * Card content between HTML and plain text.
 */
const KEEP = [
	'P',
	'BR',
	'STRONG',
	'B',
	'EM',
	'I',
	'U',
	'S',
	'SUB',
	'SUP',
	'SPAN',
	'CODE',
	'PRE',
	'BLOCKQUOTE',
	'UL',
	'OL',
	'LI',
	'A',
	'IMG',
];
const DROP = [
	'SCRIPT',
	'STYLE',
	'TEMPLATE',
	'IFRAME',
	'OBJECT',
	'TITLE',
	'HEAD',
	'META',
	'LINK',
];
const ATTRIBUTES = { A: [ 'href' ], IMG: [ 'src', 'alt', 'width', 'height' ] };
// The same ones as PressPrimer_Flashcards_Card::sanitize().
const STYLES = [ 'color', 'background-color', 'text-align', 'text-decoration' ];
const LOOKS_LIKE_HTML =
	/<\/?(p|br|strong|b|em|i|u|s|sub|sup|span|code|pre|blockquote|ul|ol|li|a|img)(\s[^>]*)?\/?>|&(lt|gt|amp|quot|nbsp|#\d+);/i;

const parse = ( html ) =>
	new window.DOMParser().parseFromString( html, 'text/html' ).body;

const escape = ( text ) =>
	text
		.replace( /&/g, '&amp;' )
		.replace( /</g, '&lt;' )
		.replace( />/g, '&gt;' );

function cleanNode( node, doc, styles ) {
	[ ...node.childNodes ].forEach( ( child ) => {
		if ( child.nodeType === 3 ) {
			return;
		}

		if ( child.nodeType !== 1 || DROP.includes( child.tagName ) ) {
			child.remove();
			return;
		}

		cleanNode( child, doc, styles );

		const style = STYLES.filter(
			( name ) => styles && child.style.getPropertyValue( name )
		)
			.map(
				( name ) =>
					`${ name }: ${ child.style.getPropertyValue( name ) }`
			)
			.join( '; ' );

		if (
			! KEEP.includes( child.tagName ) ||
			( child.tagName === 'SPAN' && ! style )
		) {
			const block = /^(DIV|H[1-6]|SECTION|ARTICLE|TR)$/.test(
				child.tagName
			);

			if ( block && ! child.querySelector( 'p, ul, ol, pre' ) ) {
				const paragraph = doc.createElement( 'p' );

				paragraph.append( ...child.childNodes );
				child.replaceWith( paragraph );
			} else {
				child.replaceWith( ...child.childNodes );
			}
			return;
		}

		[ ...child.attributes ].forEach( ( { name, value } ) => {
			const allowed =
				[ 'dir', 'lang' ].includes( name ) ||
				( ATTRIBUTES[ child.tagName ] || [] ).includes( name );
			const unsafe =
				[ 'href', 'src' ].includes( name ) &&
				/^\s*(?!https?:|mailto:)[a-z][a-z0-9+.-]*:/i.test( value );

			if ( ! allowed || unsafe ) {
				child.removeAttribute( name );
			}
		} );

		if ( style ) {
			child.setAttribute( 'style', style );
		}
	} );
}

/**
 * Keep only the formatting a card supports. The server checks again.
 *
 * @param {string}  html   Anything typed or pasted.
 * @param {boolean} styles Whether to keep colors and alignment.
 * @return {string} Clean HTML; an empty string when nothing is left.
 */
export function cleanHtml( html, styles = true ) {
	const body = parse( html );

	cleanNode( body, body.ownerDocument, styles );

	// Browsers type a fixed space next to a tag, which would stop lines wrapping.
	const cleaned = body.innerHTML
		.replace( /&nbsp;</g, ' <' )
		.replace( />&nbsp;/g, '> ' )
		.replace( /(\s|&nbsp;|<br>)+$/, '' )
		.trim();

	return isBlank( cleaned ) ? '' : cleaned;
}

export function isBlank( html ) {
	return ! /<img/i.test( html ) && toPlain( html ).trim() === '';
}

/**
 * The words on a card side, for lists and comparisons.
 *
 * @param {string} html Card side.
 * @return {string} Text.
 */
export function toPlain( html ) {
	return parse( html.replace( /<br\s*\/?>|<\/(p|li)>/gi, '$&\n' ) )
		.textContent.replace( /\u00a0/g, ' ' )
		.trim();
}

/**
 * A pasted or imported value as card HTML.
 *
 * @param {string} value Plain text, or HTML from an earlier export.
 * @return {string} Clean HTML.
 */
export function fromImport( value ) {
	const text = value.trim();

	return cleanHtml(
		LOOKS_LIKE_HTML.test( text )
			? text
			: escape( text ).replace( /\r\n?|\n/g, '<br>' )
	);
}

/**
 * A card side for export: plain text when it has no formatting, else HTML.
 * fromImport() turns either back into the same card.
 *
 * @param {string} html Card side.
 * @return {string} Exported value.
 */
export function toExport( html ) {
	const simple = html.replace( /<br\s*\/?>/gi, '\n' );

	if ( /<[a-z]/i.test( simple ) ) {
		return html;
	}

	const text = parse( simple ).textContent;

	return LOOKS_LIKE_HTML.test( text ) ? html : text;
}

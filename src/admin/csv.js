/**
 * Reading and writing cards as CSV and pasted lists.
 */
import { fromImport, toExport } from './text';

const HEADERS = {
	front: [ 'front', 'question', 'term', 'word', 'prompt' ],
	back: [ 'back', 'answer', 'definition', 'meaning', 'translation' ],
	explanation: [ 'explanation', 'extra', 'notes', 'feedback' ],
	categories: [ 'categories', 'category' ],
	tags: [ 'tags', 'tag' ],
};

/**
 * Separators for pasted lists, most distinctive first.
 */
export const SEPARATORS = [ '\t', '|', ' – ', ' - ', '=', ';', ': ', ',' ];

/**
 * Split CSV text into rows. Quoted values may hold separators and new lines.
 *
 * @param {string} text      CSV text.
 * @param {string} separator One character; found automatically if omitted.
 * @return {string[][]} Rows; blank ones are left out.
 */
export function parseCsv( text, separator = findSeparator( text ) ) {
	const rows = [];
	let row = [];
	let value = '';
	let quoted = false;

	const endValue = () => {
		row.push( value );
		value = '';
	};
	const endRow = () => {
		endValue();
		rows.push( row );
		row = [];
	};

	for ( let i = 0; i < text.length; i++ ) {
		const char = text[ i ];

		if ( quoted ) {
			if ( char !== '"' ) {
				value += char;
			} else if ( text[ i + 1 ] === '"' ) {
				value += '"';
				i++;
			} else {
				quoted = false;
			}
		} else if ( char === '"' && value === '' ) {
			quoted = true;
		} else if ( char === separator ) {
			endValue();
		} else if ( char === '\n' ) {
			endRow();
		} else if ( char !== '\r' ) {
			value += char;
		}
	}

	endRow();

	return rows.filter( ( cells ) => cells.some( ( cell ) => cell.trim() ) );
}

function findSeparator( text ) {
	const firstLine = text
		.replace( /"[^"]*"/g, '' )
		.split( '\n' )
		.find( ( line ) => line.trim() );
	const count = ( char ) => ( firstLine || '' ).split( char ).length;

	return [ ',', ';', '\t' ].sort( ( a, b ) => count( b ) - count( a ) )[ 0 ];
}

/**
 * Turn CSV rows into cards. A first row of known names sets the columns.
 *
 * @param {string[][]} rows Rows from parseCsv().
 * @return {Object} { cards, skipped }: skipped counts rows missing a side.
 */
export function rowsToCards( rows ) {
	const names = ( rows[ 0 ] || [] ).map( ( name ) =>
		name
			.replace( /^\ufeff/, '' )
			.trim()
			.toLowerCase()
	);
	const find = ( key ) =>
		names.findIndex( ( name ) => HEADERS[ key ].includes( name ) );
	const hasHeader = find( 'front' ) >= 0 && find( 'back' ) >= 0;
	const columns = hasHeader
		? Object.fromEntries(
				Object.keys( HEADERS ).map( ( key ) => [ key, find( key ) ] )
		  )
		: { front: 0, back: 1, tags: 2 };
	const read = ( row, key ) =>
		( row[ columns[ key ] ] || '' ).replace( /^\s*'(?=[=+\-@\t])/, '' );

	return keepComplete(
		rows.slice( hasHeader ? 1 : 0 ).map( ( row ) => ( {
			front: fromImport( read( row, 'front' ) ),
			back: fromImport( read( row, 'back' ) ),
			explanation: fromImport( read( row, 'explanation' ) ),
			categories: parseTags( read( row, 'categories' ) ),
			tags: parseTags( read( row, 'tags' ) ),
		} ) )
	);
}

const ANKI_LINE =
	/^#(separator|html|columns|notetype|deck|tags|(?:guid|notetype|deck|tags) column):(.*?)(?:\r?\n|$)/;
const ANKI_SEPARATORS = {
	tab: '\t',
	comma: ',',
	semicolon: ';',
	pipe: '|',
	colon: ':',
	space: ' ',
};

export const isAnki = ( text ) => ANKI_LINE.test( text );

/**
 * Cards from Anki's "Notes in Plain Text" file. Lines such as #separator:tab
 * at its start say how to read the rest. Its images and sounds are separate
 * files, so they are left out.
 *
 * @param {string} text File text.
 * @return {Object} { cards, skipped }
 */
export function ankiToCards( text ) {
	const settings = {};
	let rest = text;
	let line = ANKI_LINE.exec( rest );

	while ( line ) {
		settings[ line[ 1 ] ] = line[ 2 ].trim();
		rest = rest.slice( line[ 0 ].length );
		line = ANKI_LINE.exec( rest );
	}

	const separator = ( settings.separator || 'tab' ).toLowerCase();
	const column = ( name ) => Number( settings[ `${ name } column` ] ) - 1;
	const others = [ 'guid', 'notetype', 'deck', 'tags' ].map( column );
	const field = ( value = '' ) =>
		fromImport(
			value
				.replace( /\[sound:[^\]]*\]/g, '' )
				.replace( /<img[^>]*src=["']?(?!https?:)[^>]*>/gi, '' )
		);

	return keepComplete(
		parseCsv( rest, ANKI_SEPARATORS[ separator ] || separator ).map(
			( row ) => {
				const fields = row.filter(
					( value, index ) => ! others.includes( index )
				);

				return {
					front: field( fields[ 0 ] ),
					back: field( fields[ 1 ] ),
					explanation: '',
					categories: [],
					tags: parseTags(
						( row[ column( 'tags' ) ] || '' ).replace( /\s+/g, ',' )
					),
				};
			}
		)
	);
}

/**
 * Turn a pasted list into cards, one per line.
 *
 * @param {string} text      Pasted text.
 * @param {string} separator Text between front and back; found if empty.
 * @return {Object} { cards, skipped, separator }.
 */
export function linesToCards( text, separator = '' ) {
	const lines = text.split( /\r\n?|\n/ ).filter( ( line ) => line.trim() );
	const used =
		separator ||
		SEPARATORS.map( ( candidate ) => ( {
			candidate,
			hits: lines.filter( ( line ) => line.indexOf( candidate ) > 0 )
				.length,
		} ) ).reduce( ( best, next ) =>
			next.hits > best.hits ? next : best
		).candidate;

	return {
		separator: used,
		...keepComplete(
			lines.map( ( line ) => {
				const at = line.indexOf( used );

				return {
					front: fromImport( at < 0 ? line : line.slice( 0, at ) ),
					back: fromImport(
						at < 0 ? '' : line.slice( at + used.length )
					),
					explanation: '',
					categories: [],
					tags: [],
				};
			} )
		),
	};
}

function keepComplete( all ) {
	const cards = all.filter( ( { front, back } ) => front && back );

	return { cards, skipped: all.length - cards.length };
}

export const parseTags = ( text ) => [
	...new Set(
		text
			.split( ',' )
			.map( ( tag ) => tag.trim() )
			.filter( Boolean )
	),
];

/**
 * A deck as CSV that this plugin and spreadsheets can open.
 *
 * @param {Object[]} cards Cards.
 * @param {Object[]} terms Categories, for their names.
 * @return {string} CSV text.
 */
export function cardsToCsv( cards, terms = [] ) {
	const paths = new Map( terms.map( ( { id, path } ) => [ id, path ] ) );
	const cell = ( value ) => {
		// A spreadsheet would run a value starting with these as a formula.
		const safe = /^[=+\-@\t]/.test( value ) ? `'${ value }` : value;

		return `"${ safe.replace( /"/g, '""' ) }"`;
	};

	return [
		'front,back,explanation,categories,tags',
		...cards.map( ( card ) =>
			[
				toExport( card.front ),
				toExport( card.back ),
				toExport( card.explanation || '' ),
				( card.categories || [] )
					.map( ( term ) => paths.get( term ) || term )
					.join( ', ' ),
				card.tags.join( ', ' ),
			]
				.map( cell )
				.join( ',' )
		),
	].join( '\r\n' );
}

/**
 * Text of an uploaded file. Excel often saves CSV in an older encoding.
 *
 * @param {ArrayBuffer} buffer File contents.
 * @return {string} Text.
 */
export function decodeFile( buffer ) {
	const [ first, second ] = new Uint8Array( buffer.slice( 0, 2 ) );
	const read = ( encoding, options ) =>
		new window.TextDecoder( encoding, options ).decode( buffer );

	if ( first === 0xff && second === 0xfe ) {
		return read( 'utf-16le' );
	}

	try {
		return read( 'utf-8', { fatal: true } );
	} catch ( error ) {
		return read( 'windows-1252' );
	}
}

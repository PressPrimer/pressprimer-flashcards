/**
 * Whole decks as JSON and XML files, and reading any file with cards.
 *
 * Unlike CSV, these also hold the deck's own details, and names of
 * categories and tags may contain commas.
 */
import { BUTTONS as MODES } from '../shared/buttons';
import { themes } from '../shared/themes';
import {
	ankiToCards,
	cardsToCsv,
	decodeFile,
	isAnki,
	parseCsv,
	rowsToCards,
} from './csv';
import { studyModes } from './studyModes';
import { cleanHtml } from './text';

const FORMAT = 1;
const DECK_FIELDS = [ 'title', 'description', 'theme', 'accent', 'study_mode' ];
const DECK_SWITCHES = [ 'shuffle', 'swap_sides' ];
const BUTTONS = Object.values( MODES ).flat();
const CARD_FIELDS = [ 'front', 'back', 'explanation' ];
const ROOT = 'pressprimer-flashcards';

/**
 * What a JSON or XML file holds.
 *
 * @param {Object}   deck  Deck with its cards.
 * @param {Object[]} terms Categories, for their names.
 * @return {Object} { deck, cards }
 */
function toData( deck, terms ) {
	const paths = new Map( terms.map( ( { id, path } ) => [ id, path ] ) );

	return {
		deck: {
			...Object.fromEntries(
				DECK_FIELDS.map( ( key ) => [ key, deck[ key ] || '' ] )
			),
			...Object.fromEntries(
				DECK_SWITCHES.map( ( key ) => [ key, !! deck[ key ] ] )
			),
			button_labels: Object.fromEntries(
				BUTTONS.map( ( key ) => [
					key,
					deck.button_labels?.[ key ] || '',
				] )
			),
		},
		cards: deck.cards.map( ( card ) => ( {
			...Object.fromEntries(
				CARD_FIELDS.map( ( key ) => [ key, card[ key ] || '' ] )
			),
			categories: ( card.categories || [] ).map(
				( term ) => paths.get( term ) || String( term )
			),
			tags: card.tags || [],
		} ) ),
	};
}

export const deckToJson = ( deck, terms = [] ) =>
	JSON.stringify( { format: FORMAT, ...toData( deck, terms ) }, null, '\t' );

export function deckToXml( deck, terms = [] ) {
	const data = toData( deck, terms );
	const xml = document.implementation.createDocument( null, ROOT );
	const add = ( parent, name, text ) => {
		const element = xml.createElement( name );

		if ( text !== undefined ) {
			// Characters that XML can't hold.
			// eslint-disable-next-line no-control-regex
			const allowed = /[\u0000-\u0008\u000b\u000c\u000e-\u001f]/g;

			element.textContent = text.replace( allowed, '' );
		}

		parent.append( element );

		return element;
	};
	const info = add( xml.documentElement, 'deck' );
	const cards = add( xml.documentElement, 'cards' );

	xml.documentElement.setAttribute( 'format', FORMAT );
	DECK_FIELDS.forEach( ( key ) => add( info, key, data.deck[ key ] ) );
	DECK_SWITCHES.forEach( ( key ) =>
		add( info, key, String( data.deck[ key ] ) )
	);

	const labels = add( info, 'button_labels' );

	BUTTONS.forEach( ( key ) =>
		add( labels, key, data.deck.button_labels[ key ] )
	);
	data.cards.forEach( ( card ) => {
		const element = add( cards, 'card' );
		const categories = add( element, 'categories' );
		const tags = add( element, 'tags' );

		CARD_FIELDS.forEach( ( key ) => add( element, key, card[ key ] ) );
		card.categories.forEach( ( name ) =>
			add( categories, 'category', name )
		);
		card.tags.forEach( ( name ) => add( tags, 'tag', name ) );
	} );

	return (
		'<?xml version="1.0" encoding="UTF-8"?>\n' +
		new window.XMLSerializer().serializeToString( xml )
	);
}

function readXml( text ) {
	const xml = new window.DOMParser().parseFromString(
		text,
		'application/xml'
	);
	const root = xml.documentElement;

	if ( root.nodeName !== ROOT || xml.querySelector( 'parsererror' ) ) {
		return null;
	}

	const child = ( element, name ) =>
		[ ...element.children ].find( ( { nodeName } ) => nodeName === name );
	const read = ( element, keys ) =>
		Object.fromEntries(
			keys.map( ( key ) => [ key, child( element, key )?.textContent ] )
		);
	const names = ( element ) =>
		[ ...( element?.children || [] ) ].map(
			( { textContent } ) => textContent
		);
	const info = child( root, 'deck' );
	const labels = info && child( info, 'button_labels' );

	return {
		deck: info && {
			...read( info, [ ...DECK_FIELDS, ...DECK_SWITCHES ] ),
			button_labels: labels && read( labels, BUTTONS ),
		},
		cards: [ ...( child( root, 'cards' )?.children || [] ) ].map(
			( card ) => ( {
				...read( card, CARD_FIELDS ),
				categories: names( child( card, 'categories' ) ),
				tags: names( child( card, 'tags' ) ),
			} )
		),
	};
}

function readJson( text ) {
	try {
		return JSON.parse( text );
	} catch ( error ) {
		return null;
	}
}

const asText = ( value ) =>
	[ 'string', 'number' ].includes( typeof value ) ? String( value ) : '';
const asNames = ( value ) => [
	...new Set(
		( Array.isArray( value ) ? value : [] )
			.map( ( name ) => asText( name ).trim() )
			.filter( Boolean )
	),
];

/**
 * Only what this site can use; the server checks again.
 *
 * @param {Object} deck Deck details from a file.
 * @return {Object} Clean details.
 */
function cleanDeck( deck ) {
	const known = ( list, value ) =>
		list.some( ( item ) => item.value === value ) ? value : '';

	return {
		title: asText( deck.title ).trim().slice( 0, 200 ),
		description: asText( deck.description ).trim(),
		theme: known( themes(), deck.theme ),
		accent: /^#[0-9a-f]{6}$/i.test( deck.accent ) ? deck.accent : '',
		study_mode: known( studyModes(), deck.study_mode ),
		...Object.fromEntries(
			DECK_SWITCHES.map( ( key ) => [
				key,
				String( deck[ key ] ) === 'true',
			] )
		),
		button_labels: Object.fromEntries(
			BUTTONS.map( ( key ) => [
				key,
				asText( deck.button_labels?.[ key ] ).trim().slice( 0, 20 ),
			] )
		),
	};
}

/**
 * Cards from a CSV, JSON or XML file, or a text file from Anki. What is inside decides, not the name.
 *
 * @param {ArrayBuffer} buffer File contents.
 * @return {Object} { cards, skipped, deck }: deck only when the file has one.
 */
export function readCards( buffer ) {
	const text = decodeFile( buffer ).replace( /^\ufeff/, '' );
	const start = text.trimStart()[ 0 ];
	let data = null;

	if ( start === '{' || start === '[' ) {
		data = readJson( text );
	} else if ( start === '<' && text.includes( `<${ ROOT }` ) ) {
		data = readXml( text.trimStart() );
	} else if ( isAnki( text ) ) {
		return ankiToCards( text );
	} else {
		return rowsToCards( parseCsv( text ) );
	}

	const list = Array.isArray( data ) ? data : data?.cards;
	const all = ( Array.isArray( list ) ? list : [] ).map( ( card ) => ( {
		...Object.fromEntries(
			CARD_FIELDS.map( ( key ) => [
				key,
				cleanHtml( asText( card?.[ key ] ) ),
			] )
		),
		categories: asNames( card?.categories ),
		tags: asNames( card?.tags ),
	} ) );
	const cards = all.filter( ( { front, back } ) => front && back );

	return {
		cards,
		skipped: all.length - cards.length,
		...( data?.deck && { deck: cleanDeck( data.deck ) } ),
	};
}

const TYPES = {
	// The mark at the start tells Excel the file is UTF-8.
	csv: [
		'text/csv',
		( deck, terms ) => '\ufeff' + cardsToCsv( deck.cards, terms ),
	],
	json: [ 'application/json', deckToJson ],
	xml: [ 'application/xml', deckToXml ],
};

/**
 * Save a deck as a file on the user's computer.
 *
 * @param {Object}   deck   Deck with its cards.
 * @param {Object[]} terms  Categories, for their names.
 * @param {string}   format csv, json or xml.
 */
export function downloadDeck( deck, terms, format ) {
	const [ type, write ] = TYPES[ format ];
	const link = document.createElement( 'a' );
	const name =
		deck.title
			.toLowerCase()
			.replace( /[^\p{L}\p{N}]+/gu, '-' )
			.replace( /^-|-$/g, '' ) || 'flashcards';

	link.href = URL.createObjectURL(
		new window.Blob( [ write( deck, terms ) ], {
			type: `${ type };charset=utf-8`,
		} )
	);
	link.download = `${ name }.${ format }`;
	document.body.append( link );
	link.click();
	link.remove();
	setTimeout( () => URL.revokeObjectURL( link.href ), 1000 );
}

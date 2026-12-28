// Progress for people who are not logged in, kept in their browser. Shape:
// { decks: { id: { title, total, cards: { id: progress } } }, days: [] }

const storageKey = ( siteId ) => `pressprimer_flashcards_${ siteId }`;

export function readStore( siteId ) {
	try {
		const saved = JSON.parse(
			window.localStorage.getItem( storageKey( siteId ) )
		);

		return {
			decks: ( saved && saved.decks ) || {},
			days: ( saved && saved.days ) || [],
		};
	} catch ( error ) {
		// Storage can be blocked or damaged. Studying still works.
		return { decks: {}, days: [] };
	}
}

function writeStore( siteId, store ) {
	try {
		window.localStorage.setItem(
			storageKey( siteId ),
			JSON.stringify( store )
		);
		return true;
	} catch ( error ) {
		return false;
	}
}

/**
 * A guest's progress on some cards, whichever deck they studied them in.
 *
 * @param {Object}   store Store from readStore().
 * @param {Object[]} cards Cards.
 * @return {Object} Card id => latest progress.
 */
export function cardProgress( store, cards ) {
	const wanted = new Set( cards.map( ( { id } ) => id ) );
	const latest = {};

	Object.values( store.decks ).forEach( ( deck ) =>
		Object.values( deck.cards || {} ).forEach( ( item ) => {
			const known = latest[ item.card_id ];

			if (
				wanted.has( item.card_id ) &&
				( ! known ||
					String( item.reviewed_at ) > String( known.reviewed_at ) )
			) {
				latest[ item.card_id ] = item;
			}
		} )
	);

	return latest;
}

/**
 * Save one answered card, or only that someone went through the deck.
 *
 * @param {number} siteId   Site id, so sites on one domain stay apart.
 * @param {Object} deck     Deck being studied.
 * @param {Object} progress The card's progress, including card_id; null for none.
 * @param {string} today    Learner's date.
 * @return {boolean} Whether it was saved.
 */
export function saveCard( siteId, deck, progress, today ) {
	const store = readStore( siteId );
	const saved = store.decks[ deck.id ] || { cards: {} };

	saved.title = deck.title;
	saved.total = deck.cards.length;
	saved.mode = deck.study_mode;

	if ( progress ) {
		saved.cards[ progress.card_id ] = progress;
	}

	store.decks[ deck.id ] = saved;

	if ( ! store.days.includes( today ) ) {
		store.days = [ ...store.days, today ].slice( -400 );
	}

	return writeStore( siteId, store );
}

export function forgetDeck( siteId, deckId ) {
	const store = readStore( siteId );

	delete store.decks[ deckId ];
	writeStore( siteId, store );
}

// How someone likes to study a deck, logged in or not:
// { deckId: { shuffle, swap } }. Only on this device.
const optionsKey = ( siteId ) => `${ storageKey( siteId ) }_options`;

const readAllOptions = ( siteId ) => {
	try {
		return (
			JSON.parse( window.localStorage.getItem( optionsKey( siteId ) ) ) ||
			{}
		);
	} catch ( error ) {
		return {};
	}
};

export const readOptions = ( siteId, deckId ) =>
	readAllOptions( siteId )[ deckId ] || {};

export function saveOptions( siteId, deckId, options ) {
	try {
		window.localStorage.setItem(
			optionsKey( siteId ),
			JSON.stringify( {
				...readAllOptions( siteId ),
				[ deckId ]: options,
			} )
		);
	} catch ( error ) {
		// Storage can be blocked. The choice lasts until the page closes.
	}
}

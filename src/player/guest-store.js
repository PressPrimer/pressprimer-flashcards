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
 * Save one rated card.
 *
 * @param {number} siteId   Site id, so sites on one domain stay apart.
 * @param {Object} deck     Deck being studied.
 * @param {Object} progress The card's progress, including card_id.
 * @param {string} today    Learner's date.
 * @return {boolean} Whether it was saved.
 */
export function saveCard( siteId, deck, progress, today ) {
	const store = readStore( siteId );
	const saved = store.decks[ deck.id ] || { cards: {} };

	saved.title = deck.title;
	saved.total = deck.cards.length;
	saved.cards[ progress.card_id ] = progress;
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

import {
	advanceQueue,
	buildQueue,
	deckCounts,
	shuffled,
	swapSides,
} from './session';
import { addDays, localToday, streakLength, waitLabel } from './dates';
import { check, initialState } from '../shared/scheduler';
import { buildUrl } from './api';
import { textOn } from './color';
import {
	forgetDeck,
	readOptions,
	readStore,
	saveCard,
	saveOptions,
} from './guest-store';

const cards = [ 1, 2, 3, 4, 5 ].map( ( id ) => ( { id } ) );
const progress = {
	2: { due_on: '2027-01-10', interval_days: 21, mastered: true },
	3: { due_on: '2027-01-01', interval_days: 3 },
	4: { due_on: '2027-01-11', interval_days: 1, mastered: true },
};

describe( 'session', () => {
	it( 'takes due cards oldest first, then new cards up to the limit', () => {
		expect( buildQueue( cards, progress, '2027-01-10', 1 ) ).toEqual( [
			3, 2, 1,
		] );
	} );

	it( 'brings a card rated Again back after three others', () => {
		expect( advanceQueue( [ 1, 2, 3, 4, 5 ], true ) ).toEqual( [
			2, 3, 4, 1, 5,
		] );
		expect( advanceQueue( [ 1 ], true ) ).toEqual( [ 1 ] );
		expect( advanceQueue( [ 1, 2 ], false ) ).toEqual( [ 2 ] );
	} );

	it( 'shuffles a copy, with every card in it', () => {
		const ids = [ 1, 2, 3, 4 ];
		expect( shuffled( ids, () => 0 ) ).toEqual( [ 2, 3, 4, 1 ] );
		expect( shuffled( ids, () => 0.999 ) ).toEqual( ids );
		expect( shuffled( ids ).sort() ).toEqual( ids );
		expect( ids ).toEqual( [ 1, 2, 3, 4 ] );
	} );

	it( 'swaps sides, and leaves the explanation with the answer', () => {
		expect(
			swapSides( { id: 1, front: 'a', back: 'b', explanation: 'c' } )
		).toEqual( { id: 1, front: 'b', back: 'a', explanation: 'c' } );
	} );

	it( 'counts a deck', () => {
		expect( deckCounts( cards, progress, '2027-01-10' ) ).toEqual( {
			total: 5,
			due: 2,
			fresh: 2,
			mastered: 2,
			nextDue: '2027-01-11',
		} );
	} );
} );

describe( 'right or wrong', () => {
	const today = '2027-01-10';

	it( 'remembers the last answer and counts every miss', () => {
		const missed = check( initialState(), false, today );
		expect( missed ).toMatchObject( {
			mastered: false,
			lapses: 1,
			interval_days: 0,
			moved: true,
		} );
		expect(
			check( { ...missed, due_on: today }, true, today )
		).toMatchObject( { mastered: true, lapses: 1, moved: true } );
	} );

	it( 'leaves a card alone that is not due', () => {
		const known = { ...initialState(), interval_days: 3 };
		expect(
			check( { ...known, due_on: '2027-01-12' }, true, today )
		).toMatchObject( { interval_days: 3, moved: false, mastered: true } );
	} );
} );

describe( 'dates', () => {
	it( 'uses the local calendar date', () => {
		expect( localToday( new Date( 2027, 0, 5, 23, 59 ) ) ).toBe(
			'2027-01-05'
		);
	} );

	it( 'adds days across a year', () => {
		expect( addDays( '2026-12-31', 1 ) ).toBe( '2027-01-01' );
	} );

	it( 'keeps a streak until a day is missed', () => {
		const days = [ '2027-01-01', '2027-01-03', '2027-01-04' ];
		expect( streakLength( days, '2027-01-04' ) ).toBe( 2 );
		expect( streakLength( days, '2027-01-05' ) ).toBe( 2 );
		expect( streakLength( days, '2027-01-06' ) ).toBe( 0 );
	} );

	it( 'labels waits', () => {
		expect( [ 0, 1, 6, 61, 365 ].map( waitLabel ) ).toEqual( [
			'Soon',
			'1 day',
			'6 days',
			'2 months',
			'1 year',
		] );
	} );
} );

describe( 'helpers', () => {
	it( 'builds URLs for pretty and plain permalinks', () => {
		expect( buildUrl( 'https://a.test/wp-json/x/', '/y', { z: 1 } ) ).toBe(
			'https://a.test/wp-json/x/y?z=1'
		);
		expect(
			buildUrl( 'https://a.test/?rest_route=/x', '/y', { z: 1 } )
		).toBe( 'https://a.test/?rest_route=/x/y&z=1' );
	} );

	it( 'picks readable text for a color', () => {
		expect( textOn( '#ffee00' ) ).toBe( '#000000' );
		expect( textOn( '#1e1b4b' ) ).toBe( '#ffffff' );
		expect( textOn( '#fff' ) ).toBe( '#000000' );
	} );

	it( 'remembers options for each deck', () => {
		saveOptions( 1, 7, { shuffle: true } );
		saveOptions( 1, 8, { swap: false } );
		expect( readOptions( 1, 7 ) ).toEqual( { shuffle: true } );
		expect( readOptions( 1, 8 ) ).toEqual( { swap: false } );
		expect( readOptions( 2, 7 ) ).toEqual( {} );
	} );

	it( 'saves guest progress and survives damaged storage', () => {
		window.localStorage.setItem( 'pressprimer_flashcards_1', '{oops' );
		const deck = { id: 7, title: 'T', cards };
		saveCard( 1, deck, { card_id: 2, due_on: '2027-01-01' }, '2027-01-01' );
		expect( readStore( 1 ).decks[ 7 ].cards[ 2 ].due_on ).toBe(
			'2027-01-01'
		);
		expect( readStore( 2 ).decks ).toEqual( {} );
		forgetDeck( 1, 7 );
		expect( readStore( 1 ) ).toEqual( {
			decks: {},
			days: [ '2027-01-01' ],
		} );
	} );
} );

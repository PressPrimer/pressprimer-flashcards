/**
 * Shared by the browser tests.
 */
import fs from 'fs';
import { test as base, expect } from '@playwright/test';

export { expect };
export const seed = JSON.parse(
	fs.readFileSync( process.env.PRESSPRIMER_FLASHCARDS_SEED, 'utf8' )
);

export const test = base.extend( {
	// Opens a page as a user. Any script error or console error fails the
	// test, unless the test breaks the network on purpose.
	as: async ( { browser }, use ) => {
		const contexts = [];
		const problems = [];

		await use( async ( who, { quiet = false, ...options } = {} ) => {
			const context = await browser.newContext( {
				viewport: { width: 1360, height: 900 },
				// WordPress animates between admin pages, which stalls
				// Chromium without a window.
				reducedMotion: who ? 'reduce' : 'no-preference',
				...options,
			} );
			contexts.push( context );

			if ( who ) {
				await context.addCookies( cookiesOf( who ) );
			}

			const page = await context.newPage();
			page.on( 'pageerror', ( e ) =>
				problems.push( e.stack || e.message )
			);
			page.on( 'console', ( message ) => {
				if ( ! quiet && message.type() === 'error' ) {
					problems.push( message.text() );
				}
			} );
			return page;
		} );

		await Promise.all( contexts.map( ( context ) => context.close() ) );
		expect( problems, 'errors in the browser' ).toEqual( [] );
	},
} );

export const cookiesOf = ( who ) =>
	Object.entries( seed.cookies[ who ] ).map( ( [ name, value ] ) => ( {
		name,
		value,
		domain: '127.0.0.1',
		path: '/',
	} ) );

export const screen = ( name = '', query = '' ) =>
	`/wp-admin/admin.php?page=pressprimer-flashcards${
		name && `-${ name }`
	}${ query }`;

export const studyPage = ( name ) => `/?page_id=${ seed.pages[ name ] }`;

export const button = ( page, name, exact = true ) =>
	page.getByRole( 'button', { name, exact } );

export const field = ( page, name ) =>
	page.getByRole( 'textbox', { name, exact: true } );

export const rest = ( page, path, options = {} ) =>
	page.evaluate(
		( [ url, more ] ) =>
			window.wp.apiFetch( {
				path: `/pressprimer-flashcards/v1${ url }`,
				...more,
			} ),
		[ path, options ]
	);

/**
 * Makes a deck of its own for a test, so the test can be tried again.
 *
 * @param {Object}          page  Page.
 * @param {string}          title Title.
 * @param {number|Object[]} cards Cards, or how many: Term 1, Term 2 and so on.
 * @param {Object}          more  More deck fields.
 * @return {number} Deck id.
 */
export const newDeck = async ( page, title, cards = 0, more = {} ) => {
	await page.goto( screen( 'reports' ) );
	const { id } = await rest( page, '/decks', {
		method: 'POST',
		data: { title, ...more },
	} );

	const list = Array.isArray( cards )
		? cards
		: Array.from( { length: cards }, ( _, i ) => ( {
				front: `Term ${ i + 1 }`,
				back: `Meaning <b>${ i + 1 }</b>`,
				tags: [ i % 2 ? 'even' : 'odd' ],
		  } ) );

	if ( list.length ) {
		await rest( page, `/decks/${ id }/cards`, {
			method: 'POST',
			data: { cards: list },
		} );
	}

	return id;
};

export const openDeck = async ( page, id ) => {
	await page.goto( screen( 'decks', `&action=edit&deck=${ id }` ) );
	await field( page, 'Title' ).waitFor();
};

/**
 * Saves the open deck. Setting the order is the last request.
 *
 * @param {Object} page    Page.
 * @param {number} timeout Milliseconds to wait, when it saves a lot.
 */
export const save = async ( page, timeout ) => {
	await Promise.all( [
		page.waitForResponse( /[/F]order(&|\?|$)/, { timeout } ),
		button( page, 'Save Deck' ).first().click(),
	] );
	await expect( page.locator( '.ant-btn-loading' ) ).toHaveCount( 0 );
};

// A button in the text editor's own toolbar, on the field in use.
export const tool = ( page, name ) =>
	page
		.locator( '.pressprimer-flashcards-tools .mce-panel:visible' )
		.getByRole( 'button', { name } );

export const focusedLabel = ( page ) =>
	page.locator( ':focus' ).getAttribute( 'aria-label' );

// A tooltip that is still closing can be wider than a window that just
// shrank, so this waits for the page to settle.
export const noSidewaysScroll = ( page ) =>
	expect
		.poll(
			() =>
				page.evaluate(
					() =>
						document.documentElement.scrollWidth - window.innerWidth
				),
			{ message: 'page scrolls sideways' }
		)
		.toBeLessThanOrEqual( 1 );

/**
 * Keeps a screenshot when SHOTS names a folder.
 *
 * @param {Object} page    Page.
 * @param {string} name    File name.
 * @param {Object} options Playwright options.
 */
export const shot = async ( page, name, options = {} ) => {
	if ( process.env.SHOTS ) {
		await page.waitForTimeout( 450 );
		await page.screenshot( {
			path: `${ process.env.SHOTS }/${ name }.png`,
			...options,
		} );
	}
};

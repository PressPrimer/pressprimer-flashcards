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
			page.on( 'pageerror', ( e ) => problems.push( e.message ) );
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

export const openDeck = async ( page, id ) => {
	await page.goto( screen( 'decks', `&action=edit&deck=${ id }` ) );
	await field( page, 'Deck title' ).waitFor();
};

/**
 * Leaves the field being typed in and waits until everything is saved.
 *
 * @param {Object} page Page.
 */
export const saved = async ( page ) => {
	await field( page, 'Deck title' ).focus();
	await page.locator( '[role=status]', { hasText: /^Saved$/ } ).waitFor();
};

export const focusedLabel = ( page ) =>
	page.locator( ':focus' ).getAttribute( 'aria-label' );

export const noSidewaysScroll = async ( page ) =>
	expect(
		await page.evaluate(
			() => document.documentElement.scrollWidth - window.innerWidth
		),
		'page scrolls sideways'
	).toBeLessThanOrEqual( 1 );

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

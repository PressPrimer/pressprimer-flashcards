/**
 * Every screen from right to left.
 */
import {
	button,
	expect,
	noSidewaysScroll,
	openDeck,
	screen,
	seed,
	shot,
	studyPage,
	test,
} from './helpers';

const RTL = {
	name: 'tests_rtl',
	value: '1',
	domain: '127.0.0.1',
	path: '/',
};

for ( const [ size, viewport ] of [
	[ 'desktop', { width: 1360, height: 900 } ],
	[ 'phone', { width: 390, height: 780 } ],
] ) {
	test( `admin screens from right to left, ${ size }`, async ( { as } ) => {
		const page = await as( 'admin', { viewport } );
		await page.context().addCookies( [ RTL ] );

		for ( const [ name, path ] of [
			[ 'dashboard', screen() ],
			[ 'decks', screen( 'decks' ) ],
			[ 'cards', screen( 'cards' ) ],
			[ 'categories', screen( 'categories' ) ],
			[ 'reports', screen( 'reports' ) ],
			[ 'settings', screen( 'settings' ) ],
		] ) {
			await page.goto( path, { waitUntil: 'networkidle' } );
			await expect( page.locator( 'body' ) ).toHaveClass( /\brtl\b/ );
			await expect(
				page.locator( '#pressprimer-flashcards-root h1, .wrap h1' )
			).not.toHaveCount( 0 );
			await noSidewaysScroll( page );
			await shot( page, `rtl-${ size }-${ name }`, { fullPage: true } );
		}

		await page.goto( screen( 'settings' ) );
		for ( const tab of [ 'Appearance', 'Status' ] ) {
			await button( page, tab ).click();
			await page.waitForLoadState( 'networkidle' );
			await noSidewaysScroll( page );
			await shot( page, `rtl-${ size }-${ tab }`, { fullPage: true } );
		}

		await openDeck( page, seed.decks.export );
		await page.waitForLoadState( 'networkidle' );
		await noSidewaysScroll( page );
		await shot( page, `rtl-${ size }-editor`, { fullPage: true } );
	} );

	test( `math reads from left to right, ${ size }`, async ( { as } ) => {
		const page = await as( '', { viewport } );
		await page.context().addCookies( [ RTL ] );
		await page.goto( studyPage( 'math' ) );
		await button( page, 'Start review' ).click();
		await button( page, 'Show answer' ).click();
		// Halfway through the flip, the card is mirrored.
		await page.waitForTimeout( 700 );
		const formula = page.locator( '.back .katex-html' ).first();
		const [ a, pi ] = await Promise.all(
			[ 'A', 'π' ].map( ( name ) =>
				formula.getByText( name, { exact: true } ).boundingBox()
			)
		);
		expect( a.x ).toBeLessThan( pi.x );
		await shot( page, `rtl-${ size }-math` );
	} );

	test( `studying from right to left, ${ size }`, async ( { as } ) => {
		const page = await as( '', { viewport } );
		await page.context().addCookies( [ RTL ] );
		await page.goto( studyPage( 'clean' ) );
		await expect( page.locator( 'html' ) ).toHaveAttribute( 'dir', 'rtl' );
		await button( page, 'Start review' ).waitFor();
		await noSidewaysScroll( page );
		await shot( page, `rtl-${ size }-start` );
		await button( page, 'Start review' ).click();
		await button( page, 'Show answer' ).click();

		// Again is first, so on the right.
		const [ again, easy ] = await Promise.all(
			[ /^Again/, /^Easy/ ].map( ( name ) =>
				page.getByRole( 'button', { name } ).boundingBox()
			)
		);
		expect( again.x ).toBeGreaterThan( easy.x );
		await noSidewaysScroll( page );
		await shot( page, `rtl-${ size }-answer` );
	} );
}

/**
 * The player in a real WordPress theme: tests/bin/site.sh theme NAME.
 */
import {
	button,
	expect,
	lowContrast,
	noSidewaysScroll,
	seed,
	shot,
	test,
} from './helpers';

test.skip( ! seed.theme, 'needs a theme' );

const DARK =
	'html,body,#page,.site,.site-content,.wp-site-blocks,main,article,.content-bg,.entry,.inside-article,.separate-containers .inside-article{background:#14161a!important;color:#e8eaee!important}';

// The room the theme gives to text, and what the player makes of it.
const layout = ( page ) =>
	page.evaluate( () => {
		const box = ( element ) => {
			const { left, right, width } = element.getBoundingClientRect();
			return { left, right, width, middle: ( left + right ) / 2 };
		};
		const host = document.querySelector( '.pressprimer-flashcards-player' );
		const after = document.querySelector( '.after' );
		return {
			text: box( document.querySelector( '.before' ) ),
			host: box( host ),
			surface: box( host.shadowRoot.querySelector( '.surface' ) ),
			gap:
				after.getBoundingClientRect().top -
				host.getBoundingClientRect().bottom,
		};
	} );

for ( const [ size, viewport ] of [
	[ 'desktop', { width: 1280, height: 900 } ],
	[ 'phone', { width: 390, height: 780 } ],
] ) {
	for ( const colors of [ 'light', 'dark' ] ) {
		test( `a deck in a post, ${ size }, ${ colors }`, async ( { as } ) => {
			const page = await as( '', {
				viewport,
				colorScheme: colors,
				quiet: true,
			} );
			const name = `theme-${ seed.theme }-${ size }-${ colors }`;
			const fits = async ( state ) => {
				await page.waitForTimeout( 700 );
				await noSidewaysScroll( page );
				expect( await lowContrast( page ), state ).toEqual( [] );
			};

			for ( const place of [ 'post', 'page' ] ) {
				await page.goto( seed.themePages[ place ] );
				if ( colors === 'dark' ) {
					await page.addStyleTag( { content: DARK } );
					// Themes tell the page about a switch like this one.
					await page.evaluate( () =>
						document.body.classList.add( 'is-dark' )
					);
				}
				await button( page, 'Start review' ).waitFor();
				await fits( `${ place } start` );

				const { text, host, surface, gap } = await layout( page );
				expect(
					Math.abs( host.width - text.width ),
					`${ place }: as wide as the text`
				).toBeLessThanOrEqual( 2 );
				expect(
					Math.abs( surface.middle - text.middle ),
					`${ place }: in the middle of the text`
				).toBeLessThanOrEqual( 2 );
				expect( gap, `${ place }: room below` ).toBeGreaterThan( 5 );
				await page
					.locator( '.pressprimer-flashcards-player' )
					.scrollIntoViewIfNeeded();
				await shot( page, `${ name }-${ place }` );
			}

			await button( page, 'Start review' ).click();
			await fits( 'question' );
			await button( page, 'Show answer' ).click();
			await fits( 'answer' );
			expect(
				await page
					.locator( '.pressprimer-flashcards-player' )
					.evaluate(
						( host ) => window.getComputedStyle( host ).outlineStyle
					),
				'no outline of the theme around the whole player'
			).toBe( 'none' );
			await shot( page, `${ name }-answer` );
			await page.keyboard.press( '3' );
			await expect( button( page, 'Show answer' ) ).toBeVisible();
			await button( page, 'End' ).click();
			await fits( 'finish' );
		} );
	}

	test( `a wide deck and My Decks, ${ size }`, async ( { as } ) => {
		const page = await as( 'studier', { viewport, quiet: true } );

		await page.goto( seed.themePages.wide );
		await button( page, 'Start review' ).waitFor();
		// Not by comparing widths: some themes hide what sticks out.
		expect(
			await page.evaluate( () => {
				window.scrollTo( 200, 0 );
				return window.scrollX;
			} ),
			'page scrolls sideways'
		).toBe( 0 );
		const { text, host, surface } = await layout( page );
		expect( host.width ).toBeGreaterThanOrEqual( text.width - 2 );
		expect( surface.left ).toBeGreaterThanOrEqual( 0 );
		expect( surface.right ).toBeLessThanOrEqual( viewport.width );

		await page.goto( seed.themePages.my );
		await page.getByRole( 'heading', { name: 'My decks' } ).waitFor();
		await noSidewaysScroll( page );
		expect( await lowContrast( page ) ).toEqual( [] );
		await shot( page, `theme-${ seed.theme }-${ size }-my` );
	} );
}

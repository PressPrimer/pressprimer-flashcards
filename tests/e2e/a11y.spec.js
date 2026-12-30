/**
 * WCAG 2.2 A and AA in what learners see: axe on each screen in each theme,
 * and the criteria that axe can't judge.
 */
import {
	button,
	expect,
	lowContrast,
	noSidewaysScroll,
	seed,
	shot,
	studyPage,
	test,
} from './helpers';

const TAGS = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ];

const inPlayer = ( page, run, value ) =>
	page.evaluate(
		( [ source, input ] ) =>
			// eslint-disable-next-line no-new-func
			new Function(
				'root',
				'input',
				`return ( ${ source } )( root, input )`
			)(
				document.querySelector( '.pressprimer-flashcards-player' )
					.shadowRoot,
				input
			),
		[ run.toString(), value ]
	);

async function check( page, name ) {
	// Contrast is only final once the card has turned.
	await page.waitForTimeout( 700 );

	if ( ! ( await page.evaluate( () => !! window.axe ) ) ) {
		await page.addScriptTag( { path: require.resolve( 'axe-core' ) } );
	}

	const problems = await page.evaluate(
		async ( values ) =>
			(
				await window.axe.run( '.pressprimer-flashcards-player', {
					runOnly: { type: 'tag', values },
				} )
			).violations.map(
				( { id, nodes } ) =>
					`${ id }: ${ nodes
						.map( ( { target, failureSummary } ) =>
							[ target.flat().join( ' ' ), failureSummary ].join(
								' '
							)
						)
						.join( ' | ' ) }`
			),
		TAGS
	);

	expect( problems, `${ name }: axe` ).toEqual( [] );
	expect( await lowContrast( page ), `${ name }: contrast` ).toEqual( [] );
	await noSidewaysScroll( page );

	// 2.5.8: at least 24 by 24 pixels. Ours are meant to be 44 high.
	expect(
		await inPlayer( page, ( root ) =>
			[ ...root.querySelectorAll( 'button' ) ]
				.filter( ( item ) => item.offsetHeight )
				.filter(
					( { offsetHeight, offsetWidth } ) =>
						offsetHeight < 44 || offsetWidth < 44
				)
				.map( ( item ) => item.textContent )
		),
		`${ name }: small targets`
	).toEqual( [] );
}

// 320 pixels is a 1280 pixel window at 400% zoom.
for ( const [ size, viewport ] of [
	[ 'wide', { width: 1280, height: 900 } ],
	[ '400% zoom', { width: 320, height: 640 } ],
] ) {
	for ( const theme of seed.themes ) {
		test( `${ theme } meets WCAG 2.2 AA, ${ size }`, async ( { as } ) => {
			const page = await as( '', { viewport } );

			await page.goto( studyPage( theme ) );
			await button( page, 'Start review' ).waitFor();
			await check( page, 'start' );
			await button( page, 'Start review' ).click();
			await check( page, 'question' );
			await button( page, 'Show answer' ).click();
			await check( page, 'answer' );

			// Studied yesterday too, so the finish screen shows the streak.
			await page.evaluate( () => {
				const key = Object.keys( window.localStorage ).find( ( name ) =>
					/^pressprimer_flashcards_\d+$/.test( name )
				);
				const store = JSON.parse(
					( key && window.localStorage.getItem( key ) ) || '{}'
				);
				const day = new Date();
				day.setDate( day.getDate() - 1 );
				store.days = [ day.toLocaleDateString( 'en-CA' ) ];
				window.localStorage.setItem(
					key || 'pressprimer_flashcards_1',
					JSON.stringify( store )
				);
			} );

			for ( let left = 4; left > 0; left-- ) {
				await page.keyboard.press( '3' );
				await page.waitForTimeout( 400 );
				if ( left > 1 ) {
					await page.keyboard.press( 'Space' );
					await page.waitForTimeout( 100 );
				}
			}
			await page.getByText( 'Session complete' ).waitFor();
			await expect( page.getByText( '2 days in a row' ) ).toBeVisible();
			await check( page, 'finish' );
			await shot( page, `a11y-${ theme }-${ viewport.width }-finish` );
		} );
	}
}

test( 'the other ways to study and My Decks meet WCAG 2.2 AA', async ( {
	as,
} ) => {
	const page = await as( '' );

	await page.goto( studyPage( 'cards' ) );
	await button( page, 'Start' ).waitFor();
	await check( page, 'cards, start' );
	await button( page, 'Start' ).click();
	await check( page, 'cards, question' );

	await page.goto( studyPage( 'check' ) );
	await button( page, 'Start' ).click();
	await button( page, 'Show answer' ).click();
	await check( page, 'right or wrong, answer' );
	await button( page, 'Missed it' ).click();

	await page.goto( studyPage( 'math' ) );
	await button( page, 'Start review' ).click();
	await button( page, 'Show answer' ).click();
	await check( page, 'math' );
	await button( page, /^Good/, false ).click();

	await page.goto( studyPage( 'my' ) );
	await page.getByRole( 'heading' ).first().waitFor();
	await check( page, 'my decks' );
} );

test( 'a whole session with the keyboard only @browsers', async ( {
	as,
}, info ) => {
	// Safari only tabs to buttons when its settings say so.
	test.skip( info.project.name === 'webkit' );
	const page = await as( '' );
	const focused = () =>
		inPlayer( page, ( root ) => {
			const item = root.activeElement;
			const style = item && window.getComputedStyle( item );

			return item && item.tagName === 'BUTTON'
				? [ item.innerText.trim(), parseFloat( style.outlineWidth ) ]
				: null;
		} );
	const tabTo = async ( name ) => {
		for ( let i = 0; i < 25; i++ ) {
			await page.keyboard.press( 'Tab' );
			const [ text, outline ] = ( await focused() ) || [];

			if ( text?.startsWith( name ) ) {
				expect( outline, 'focus shows' ).toBeGreaterThanOrEqual( 2 );
				return;
			}
		}
		throw new Error( `Tab never reached ${ name }` );
	};

	await page.goto( studyPage( 'default' ) );
	await button( page, 'Start review' ).waitFor();
	await tabTo( 'Start review' );
	await page.keyboard.press( 'Enter' );
	for ( let i = 0; i < 4; i++ ) {
		await tabTo( 'Show answer' );
		await page.keyboard.press( 'Enter' );
		await tabTo( 'Good' );
		await page.keyboard.press( 'Enter' );
		await page.waitForTimeout( 450 );
	}
	await page.getByText( 'Session complete' ).waitFor();
	await tabTo( 'Done' );
	await page.keyboard.press( 'Enter' );
	await page.getByText( 'You are caught up.' ).waitFor();
} );

test( 'a long card scrolls with the keyboard @browsers', async ( { as } ) => {
	const page = await as( '' );

	await page.goto( studyPage( 'long' ) );
	await button( page, 'Start review' ).click();
	await button( page, 'Show answer' ).click();

	const box = page.getByRole( 'group', { name: 'Answer', exact: true } );
	await expect( box ).toHaveAttribute( 'tabindex', '0' );
	await box.focus();
	await page.keyboard.press( 'PageDown' );
	await expect
		.poll( () => box.evaluate( ( element ) => element.scrollTop ) )
		.toBeGreaterThan( 0 );
} );

test( 'nothing is cut off with more space between letters and lines', async ( {
	as,
} ) => {
	const page = await as( '', { viewport: { width: 390, height: 780 } } );

	for ( const theme of seed.themes ) {
		await page.goto( studyPage( theme ) );
		await button( page, 'Start review' ).waitFor();
		// The values from WCAG 1.4.12.
		await inPlayer( page, ( root ) => {
			const style = document.createElement( 'style' );
			style.textContent =
				'*{line-height:1.5!important;letter-spacing:.12em!important;word-spacing:.16em!important}p{margin-bottom:2em!important}';
			root.append( style );
		} );
		const cut = () =>
			inPlayer( page, ( root ) =>
				[ ...root.querySelectorAll( 'button, h2, dt, dd, .place' ) ]
					.filter(
						( item ) =>
							item.offsetHeight &&
							( item.scrollWidth > item.clientWidth + 1 ||
								item.scrollHeight > item.clientHeight + 2 )
					)
					.map( ( item ) => item.textContent )
			);

		expect( await cut(), `${ theme }, start` ).toEqual( [] );
		await button( page, 'Start review' ).click();
		await button( page, 'Show answer' ).click();
		await page.waitForTimeout( 600 );
		expect( await cut(), `${ theme }, answer` ).toEqual( [] );
		await noSidewaysScroll( page );
		await shot( page, `a11y-spacing-${ theme }` );
	}
} );

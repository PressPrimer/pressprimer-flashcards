import {
	button,
	cookiesOf,
	expect,
	noSidewaysScroll,
	seed,
	shot,
	studyPage,
	test,
} from './helpers';

const PHONE = { width: 390, height: 780 };

/**
 * Visible text whose contrast with its background is under 4.5 to 1.
 *
 * @param {Object} page Page.
 * @return {Promise<string[]>} Descriptions.
 */
const lowContrast = ( page ) =>
	page.evaluate( () => {
		const root = document.querySelector(
			'.pressprimer-flashcards-player'
		).shadowRoot;
		const parse = ( color ) => {
			const parts = color.match( /[\d.]+/g ).map( Number );
			return parts.length < 4 ? [ ...parts, 1 ] : parts;
		};
		const luminance = ( color ) =>
			color
				.slice( 0, 3 )
				.map( ( v ) => v / 255 )
				.map( ( v ) =>
					v <= 0.03928 ? v / 12.92 : ( ( v + 0.055 ) / 1.055 ) ** 2.4
				)
				.reduce(
					( sum, v, i ) => sum + v * [ 0.2126, 0.7152, 0.0722 ][ i ],
					0
				);
		// The red margin line of the notebook theme is never behind text.
		const isLine = ( color ) =>
			String( color.slice( 0, 3 ) ) === '217,115,122';
		const low = [];

		for ( const element of root.querySelectorAll(
			'button, h2, p, dt, dd, .place, .side:not([aria-hidden=true]) .side-label, .side:not([aria-hidden=true]) .content, .rating span, .ring span'
		) ) {
			let colors = [];

			for (
				let box = element;
				box && ! colors.length;
				box = box.parentElement
			) {
				const style = window.getComputedStyle( box );
				const gradient =
					style.backgroundImage.match( /rgba?\([^)]+\)/g ) || [];

				colors = [ ...gradient, style.backgroundColor ]
					.map( parse )
					.filter(
						( color ) => color[ 3 ] === 1 && ! isLine( color )
					);
			}

			const text = luminance(
				parse( window.getComputedStyle( element ).color )
			);

			for ( const color of colors.length
				? colors
				: [ [ 255, 255, 255 ] ] ) {
				const back = luminance( color );
				const ratio =
					( Math.max( back, text ) + 0.05 ) /
					( Math.min( back, text ) + 0.05 );

				if ( ratio < 4.5 ) {
					low.push(
						`${
							element.className || element.tagName
						} "${ element.textContent.slice(
							0,
							15
						) }" ${ ratio.toFixed( 2 ) }`
					);
					break;
				}
			}
		}

		return low;
	} );

const focusIn = ( page, name ) =>
	page.evaluate(
		( side ) =>
			!! document
				.querySelector( '.pressprimer-flashcards-player' )
				.shadowRoot.activeElement?.classList.contains( side ),
		name
	);

for ( const theme of [
	'clean',
	'midnight',
	'chalk',
	'bloom',
	'bold',
	'papercut',
	'riso',
] ) {
	for ( const [ size, viewport ] of [
		[ 'wide', { width: 820, height: 760 } ],
		[ 'phone', { width: 360, height: 740 } ],
	] ) {
		test( `${ theme } is readable, ${ size }`, async ( { as } ) => {
			const page = await as( '', { viewport } );
			const look = async ( name ) => {
				await page.waitForTimeout( 750 );
				expect( await lowContrast( page ), name ).toEqual( [] );
				await noSidewaysScroll( page );
			};

			await page.goto( studyPage( theme ) );
			await button( page, 'Start review' ).waitFor();
			await look( 'start' );
			await button( page, 'Start review' ).click();
			await look( 'front' );
			await button( page, 'Show answer' ).click();
			await look( 'back' );
			await shot( page, `player-${ theme }-${ size }` );

			// On to the third card, whose answer is long.
			for ( const wait of [ 400, 400 ] ) {
				await page.keyboard.press( '3' );
				await page.waitForTimeout( wait );
				await page.keyboard.press( 'Space' );
				await page.waitForTimeout( 100 );
			}
			await look( 'long answer' );

			// And to the fourth, whose answer is short.
			await page.keyboard.press( '3' );
			await page.waitForTimeout( 400 );
			await page.keyboard.press( 'Space' );
			await look( 'short answer' );
			const [ front, back ] = await page.evaluate( () => {
				const card = document.querySelector(
					'.pressprimer-flashcards-player'
				).shadowRoot;
				return [ '.front', '.back.side' ].map(
					( side ) => card.querySelector( side ).offsetWidth
				);
			} );
			expect( back, 'the answer is as wide as the question' ).toBe(
				front
			);
			await shot( page, `player-${ theme }-${ size }-short` );
		} );
	}
}

test( 'a guest studies a deck @browsers', async ( { as }, info ) => {
	const page = await as( '', {
		viewport: { width: 420, height: 760 },
		hasTouch: true,
	} );
	const front = page.getByRole( 'group', { name: /^Question/ } );
	const back = page.getByRole( 'group', { name: /^Answer/ } );

	await page.goto( studyPage( 'default' ) );
	await button( page, 'Start review' ).click();
	await front.waitFor();
	await expect( back ).toHaveCount( 0 );
	await page.waitForTimeout( 400 );
	await front.click( { position: { x: 60, y: 200 } } );
	await back.waitFor();
	expect( await focusIn( page, 'back' ) ).toBe( true );

	// Again keeps the card in the session.
	await page.keyboard.press( '1' );
	await page.waitForTimeout( 450 );
	await page.getByText( '4 cards left' ).first().waitFor();
	await page.keyboard.press( 'Space' );
	await page.waitForTimeout( 100 );

	// A swipe to the right means Good.
	for ( const [ type, x ] of [
		[ 'pointerdown', 100 ],
		[ 'pointermove', 150 ],
		[ 'pointermove', 240 ],
		[ 'pointerup', 240 ],
	] ) {
		await page.evaluate(
			( [ name, clientX ] ) =>
				document
					.querySelector( '.pressprimer-flashcards-player' )
					.shadowRoot.querySelector( '.back .content' )
					.dispatchEvent(
						new window.PointerEvent( name, {
							bubbles: true,
							composed: true,
							pointerType: 'touch',
							button: 0,
							clientX,
							clientY: 200,
						} )
					),
			[ type, x ]
		);
		await page.waitForTimeout( 50 );
	}
	await page.waitForTimeout( 400 );
	await page.getByText( '3 cards left' ).first().waitFor();

	for ( let i = 0; i < 3; i++ ) {
		await button( page, 'Show answer' ).click();
		await page.getByRole( 'button', { name: /^Good/ } ).click();
		await page.waitForTimeout( 450 );
	}
	await page.getByText( 'Session complete' ).waitFor();
	await page.getByText( /Next review (tomorrow|in \d+ days)/ ).waitFor();
	await button( page, 'Done' ).click();
	await page.getByText( 'You are caught up.' ).waitFor();
	await page.reload();
	await page.getByText( 'You are caught up.' ).waitFor();
	await button( page, 'Browse cards' ).click();
	await page.waitForTimeout( 350 );
	await page.keyboard.press( 'ArrowRight' );
	await page.getByText( 'Card 2 of 4' ).first().waitFor();
	await page.goto( studyPage( 'my' ) );
	await page.getByRole( 'button', { name: /Cell biology/ } ).waitFor();

	if ( info.project.name !== 'chromium' ) {
		return;
	}

	// After logging in, the guest can bring that progress along.
	await page.context().addCookies( cookiesOf( 'learner' ) );
	await page.goto( studyPage( 'default' ) );
	await button( page, 'Add it' ).click();
	await page.getByText( 'You are caught up.' ).waitFor();
	await page.reload();
	await page.getByText( 'You are caught up.' ).waitFor();
	await expect( button( page, 'Add it' ) ).toHaveCount( 0 );
	await page.goto( studyPage( 'my' ) );
	await page.getByRole( 'button', { name: /Cell biology five/ } ).click();
	await button( page, 'All my decks' ).waitFor();
} );

test( 'math, the explanation and a word after each card @browsers', async ( {
	as,
} ) => {
	const page = await as( '', { viewport: { width: 900, height: 900 } } );
	const status = page.locator( '.feedback' );

	// Another plugin's older KaTeX must not draw these cards, or be replaced.
	await page.addInitScript( () => {
		window.katex = { version: 'theirs' };
	} );
	await page.goto( studyPage( 'math' ) );
	await button( page, 'Start review' ).click();
	await page.locator( '.front .katex' ).waitFor();
	// The other side is turned away, and screen readers skip it.
	await expect( page.locator( '.back.side' ) ).toHaveAttribute( 'inert', '' );
	await button( page, 'Show answer' ).click();
	await page.locator( '.back .content .katex-display' ).waitFor();
	await expect( page.locator( '.back .explanation' ) ).toContainText(
		'Double the radius'
	);
	await expect( page.locator( '.back .explanation .katex' ) ).toHaveCount(
		1
	);
	// The fonts for math load from this site.
	await expect
		.poll( () =>
			page.evaluate( () =>
				[ ...document.fonts ].some(
					( { family, status: state } ) =>
						/KaTeX/.test( family ) && state === 'loaded'
				)
			)
		)
		.toBe( true );
	await shot( page, 'player-math' );

	await page.getByRole( 'button', { name: /^Again/ } ).click();
	await expect( status ).toHaveText(
		'No problem. You’ll see this card again soon.'
	);
	await shot( page, 'player-feedback' );
	await button( page, 'Show answer' ).click();

	// A wide formula shrinks to fit, and grows again when there is room.
	const cutOff = () =>
		page
			.locator( '.back .katex-display' )
			.evaluate( ( line ) => line.scrollWidth - line.clientWidth );
	const size = () =>
		page
			.locator( '.back .katex' )
			.evaluate( ( formula ) =>
				parseFloat( window.getComputedStyle( formula ).fontSize )
			);
	await expect.poll( cutOff ).toBeLessThanOrEqual( 0 );
	const large = await size();
	await page.setViewportSize( { width: 360, height: 780 } );
	await expect.poll( size ).toBeLessThan( large );
	await expect.poll( cutOff ).toBeLessThanOrEqual( 0 );
	await shot( page, 'player-math-phone' );
	await page.setViewportSize( { width: 900, height: 900 } );
	await expect.poll( size ).toBe( large );
	expect( await page.evaluate( () => window.katex.version ) ).toBe(
		'theirs'
	);
	await page.getByRole( 'button', { name: /^Good/ } ).click();
	await expect( status ).toHaveText( /^Got it\. Back in \d+ days?\.$/ );
	await expect( status ).toHaveText( '', { timeout: 6000 } );
} );

test( 'a failed save can be repeated', async ( { as } ) => {
	const page = await as( 'studier', { quiet: true } );
	const good = page.getByRole( 'button', { name: /^Good/ } );

	await page.goto( studyPage( 'default' ) );
	await button( page, 'Start review' ).click();
	await button( page, 'Show answer' ).click();
	const [ first ] = await Promise.all( [
		page.waitForResponse( /rating/ ),
		good.click(),
	] );
	expect( first.status() ).toBe( 200 );

	await page.waitForTimeout( 450 );
	await page.route( /rating/, ( route ) => route.abort() );
	await button( page, 'Show answer' ).click();
	await good.click();
	await button( page, 'Save again' ).waitFor();
	await page.unroute( /rating/ );
	const [ again ] = await Promise.all( [
		page.waitForResponse( /rating/ ),
		button( page, 'Save again' ).click(),
	] );
	expect( again.status() ).toBe( 200 );
	await page.reload();
	await button( page, 'Start review' ).waitFor();
	await expect( page.locator( 'dd' ).nth( 1 ) ).toHaveText( '2' );
} );

test( 'full screen on a phone @browsers', async ( { as }, info ) => {
	const page = await as( '', { viewport: PHONE } );
	const isFull = () =>
		page.evaluate( () => {
			const box = document
				.querySelector( '.pressprimer-flashcards-player' )
				.shadowRoot.querySelector( '.app' )
				.getBoundingClientRect();

			return (
				document.documentElement.style.overflow === 'hidden' &&
				box.x === 0 &&
				box.y === 0 &&
				box.width === window.innerWidth &&
				box.height === window.innerHeight
			);
		} );

	for ( const theme of [ 'papercut', 'clean' ] ) {
		await page.goto( studyPage( theme ) );
		// Page builders often trap fixed elements, and themes add bars on top.
		await page.addStyleTag( {
			content:
				'main{transform:translateZ(0);overflow:hidden;contain:paint}body::after{content:"";position:fixed;inset:0 0 auto;height:60px;background:red;z-index:2147483647}',
		} );
		await button( page, 'Start review' ).click();
		await expect.poll( isFull ).toBe( true );
		expect(
			await page.evaluate( () => {
				const player = document.querySelector(
					'.pressprimer-flashcards-player'
				);
				return (
					document.elementFromPoint( 5, 5 ) === player &&
					document.elementFromPoint( 385, 775 ) === player
				);
			} ),
			'above everything else'
		).toBe( true );
		await page.addStyleTag( {
			content: 'body::after{display:none!important}',
		} );
		await expect.poll( () => focusIn( page, 'front' ) ).toBe( true );

		// Safari only tabs to buttons when its settings say so.
		if ( info.project.name !== 'webkit' ) {
			for ( let i = 0; i < 6; i++ ) {
				await page.keyboard.press( 'Tab' );
				expect(
					await page.evaluate(
						() =>
							!! document.querySelector(
								'.pressprimer-flashcards-player'
							).shadowRoot.activeElement
					),
					'focus stays inside'
				).toBe( true );
			}
		}

		await button( page, 'Exit full screen' ).click();
		await expect.poll( isFull ).toBe( false );
		await expect( button( page, 'Show answer' ) ).toHaveCount( 1 );
		await button( page, 'Full screen' ).click();
		await expect.poll( isFull ).toBe( true );
		await button( page, 'Show answer' ).click();
		await page.keyboard.press( 'Escape' );
		await expect.poll( isFull ).toBe( false );
		await button( page, 'Full screen' ).click();
		await button( page, 'End' ).click();
		await expect.poll( isFull ).toBe( false );
	}

	await page.setViewportSize( { width: 1200, height: 800 } );
	await page.goto( studyPage( 'riso' ) );
	await page.evaluate( () => {
		document.documentElement.dir = 'rtl';
	} );
	await button( page, 'Start review' ).click();
	await button( page, 'Show answer' ).waitFor();
	expect( await isFull(), 'computers stay in the page' ).toBe( false );
	await expect
		.poll( () =>
			page.evaluate( () =>
				[ ...document.fonts ].some(
					( { family, status } ) =>
						/Bricolage/.test( family ) && status === 'loaded'
				)
			)
		)
		.toBe( true );
} );

test( 'choose a deck in the block editor', async ( { as } ) => {
	const page = await as( 'admin', { quiet: true } );

	await page.goto( '/wp-admin/post-new.php?post_type=page' );
	await page.waitForFunction(
		() =>
			window.wp?.data?.select( 'core/block-editor' ) &&
			window.wp.blocks.getBlockType( 'pressprimer-flashcards/deck' )
	);
	await page.evaluate( () => {
		const { blocks, data } = window.wp;
		const preferences = data.dispatch( 'core/preferences' );

		preferences.set( 'core/edit-post', 'welcomeGuide', false );
		preferences.set( 'core', 'enableChoosePatternModal', false );
		data.dispatch( 'core/block-editor' ).insertBlocks( [
			blocks.createBlock( 'pressprimer-flashcards/deck' ),
			blocks.createBlock( 'pressprimer-flashcards/my-decks' ),
		] );
	} );
	await page.waitForTimeout( 2500 );

	const canvas =
		page.frames().find( ( frame ) => frame.name() === 'editor-canvas' ) ||
		page.mainFrame();
	await canvas
		.getByRole( 'combobox', { name: 'Deck' } )
		.fill( 'Cell biology five' );
	await canvas.getByRole( 'option', { name: 'Cell biology five' } ).click();
	expect(
		await page.evaluate(
			() =>
				window.wp.data.select( 'core/block-editor' ).getBlocks()[ 0 ]
					.attributes.deckId
		)
	).toBe( seed.decks.study );
} );

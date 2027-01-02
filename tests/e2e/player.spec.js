import {
	button,
	cookiesOf,
	expect,
	lowContrast,
	newDeck,
	noSidewaysScroll,
	seed,
	shot,
	studyPage,
	test,
} from './helpers';

const PHONE = { width: 390, height: 780 };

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
	'atelier',
	'studio',
	'chalk',
	'selvedge',
	'bold',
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

test( 'simple cards, without ratings @browsers', async ( { as } ) => {
	const page = await as( '' );

	await page.goto( studyPage( 'cards' ) );
	await button( page, 'Start' ).waitFor();
	await expect( page.getByText( 'Due' ) ).toHaveCount( 0 );
	await shot( page, 'mode-cards-start' );
	await button( page, 'Start' ).click();
	await button( page, 'Flip' ).click();
	await expect( button( page, 'Good' ) ).toHaveCount( 0 );
	await expect( button( page, 'Got it' ) ).toHaveCount( 0 );
	await page.waitForTimeout( 700 );
	await shot( page, 'mode-cards' );
	await page.keyboard.press( 'ArrowRight' );
	await page.getByText( 'Card 2 of 3' ).first().waitFor();
	await page.waitForTimeout( 450 );
	await button( page, 'Next' ).click();
	await page.waitForTimeout( 450 );
	await button( page, 'Finish' ).click();
	await page.getByText( 'Deck complete' ).waitFor();
	await page.waitForTimeout( 450 );
	expect( await lowContrast( page ) ).toEqual( [] );
	await shot( page, 'mode-cards-finish' );
	await button( page, 'Start again' ).click();
	await page.getByText( 'Card 1 of 3' ).first().waitFor();

	// It is in My Decks, without anything due or known.
	await page.goto( studyPage( 'my' ) );
	const row = page.getByRole( 'button', { name: /Deck with cards/ } );
	await row.waitFor();
	await expect( row ).not.toContainText( /due|%|know/i );
} );

test( 'shuffle, swapped sides and own button texts @browsers', async ( {
	as,
} ) => {
	const admin = await as( 'admin' );
	const id = await newDeck( admin, `Options ${ Date.now() }`, 12, {
		status: 'published',
		study_mode: 'check',
		shuffle: true,
		swap_sides: true,
		button_labels: { missed: 'Not yet', got: 'Easy one' },
	} );
	const link = await admin.evaluate(
		( deck ) =>
			window.wp
				.apiFetch( {
					path: '/wp/v2/pages',
					method: 'POST',
					data: {
						title: 'Options',
						status: 'publish',
						content: `[pressprimer_flashcards_deck id="${ deck }"]`,
					},
				} )
				.then( ( page ) => page.link ),
		id
	);
	const page = await as( '' );
	const question = page.getByRole( 'group', { name: /^Question/ } );

	await page.goto( link );
	await button( page, 'Start' ).waitFor();
	// The author decides, so there is nothing to change here.
	await expect( button( page, 'Shuffle' ) ).toHaveCount( 0 );
	await expect( button( page, 'Swap sides' ) ).toHaveCount( 0 );
	await shot( page, 'options' );
	await button( page, 'Start' ).click();
	await expect( question ).toContainText( 'Meaning' );
	await button( page, 'Show answer' ).click();
	await expect(
		page.getByRole( 'group', { name: /^Answer/ } )
	).toContainText( 'Term' );
	await button( page, 'Easy one' ).waitFor();
	await shot( page, 'options-buttons' );
	await button( page, 'Not yet' ).click();
	await page.waitForTimeout( 450 );
	await button( page, 'End' ).click();

	await button( page, 'Browse cards' ).click();
	const seen = [];
	for ( let i = 0; i < 12; i++ ) {
		await page
			.getByText( `Card ${ i + 1 } of 12` )
			.first()
			.waitFor();
		seen.push(
			( await question.locator( '.content' ).textContent() ).trim()
		);
		await page.keyboard.press( 'ArrowRight' );
	}
	const terms = Array.from(
		{ length: 12 },
		( _, i ) => `Meaning ${ i + 1 }`
	);
	expect( [ ...seen ].sort() ).toEqual( [ ...terms ].sort() );
	expect( seen ).not.toEqual( terms );
} );

test( 'chosen decks are listed before anyone starts them', async ( { as } ) => {
	const admin = await as( 'admin' );
	const stamp = Date.now();
	const first = await newDeck( admin, `B ${ stamp }`, 2, {
		status: 'published',
		study_mode: 'spaced',
	} );
	const second = await newDeck( admin, `A ${ stamp }`, 1, {
		status: 'published',
		study_mode: 'cards',
	} );
	const link = await admin.evaluate(
		( decks ) =>
			window.wp
				.apiFetch( {
					path: '/wp/v2/pages',
					method: 'POST',
					data: {
						title: 'Chosen',
						status: 'publish',
						content: `[pressprimer_flashcards_my_decks decks="${ decks }"]`,
					},
				} )
				.then( ( page ) => page.link ),
		`${ first },${ second }`
	);

	for ( const who of [ '', 'studier' ] ) {
		const page = await as( who );
		const rows = page.locator( '.deck-row' );

		await page.goto( link );
		await expect( rows ).toHaveCount( 2 );
		await expect( rows.nth( 0 ) ).toContainText( `B ${ stamp }` );
		await expect( rows.nth( 0 ) ).toContainText( 'Not started' );
		await expect( rows.nth( 1 ) ).toContainText( `A ${ stamp }` );
		await shot( page, `chosen-decks-${ who || 'guest' }` );
		await rows.nth( 0 ).click();
		await button( page, 'Start review' ).click();
		await button( page, 'Show answer' ).click();
		await page.getByRole( 'button', { name: /^Good/ } ).click();
		await page.waitForTimeout( 600 );
		await page.reload();
		await expect( rows.nth( 0 ) ).toContainText( 'Caught up' );
		await expect( rows.nth( 1 ) ).toContainText( 'Not started' );
	}
} );

test( 'without JavaScript a message shows', async ( { browser, baseURL } ) => {
	const context = await browser.newContext( {
		javaScriptEnabled: false,
		baseURL,
	} );
	const page = await context.newPage();

	await page.goto( studyPage( 'default' ) );
	const message = page.getByText( 'Turn on JavaScript to study' ).first();
	await expect( message ).toBeHidden();
	await expect( message ).toBeVisible( { timeout: 8000 } );
	await context.close();
} );

for ( const who of [ '', 'studier' ] ) {
	test( `right or wrong, as ${ who || 'a guest' } @browsers`, async ( {
		as,
	} ) => {
		const page = await as( who );
		const answer = async ( label ) => {
			await button( page, 'Show answer' ).click();
			await button( page, label ).click();
			await page.waitForTimeout( 450 );
		};

		await page.goto( studyPage( 'check' ) );
		await button( page, 'Start' ).click();
		await button( page, 'Show answer' ).click();
		await expect( button( page, 'Good' ) ).toHaveCount( 0 );
		await page.waitForTimeout( 700 );
		expect( await lowContrast( page ) ).toEqual( [] );
		await shot( page, `mode-check-${ who || 'guest' }` );
		await page.keyboard.press( '1' );
		await page.waitForTimeout( 450 );
		await page.getByText( 'Card 2 of 3' ).first().waitFor();
		await answer( 'Got it' );
		await answer( 'Got it' );
		await page.getByText( 'You knew 2 of 3' ).waitFor();
		await shot( page, `mode-check-${ who || 'guest' }-finish` );

		// Only the missed card comes back.
		await button( page, 'Study the ones I missed' ).click();
		await page.getByText( 'Card 1 of 1' ).first().waitFor();
		await answer( 'Got it' );
		await page.getByText( 'You knew 1 of 1' ).waitFor();
		await page.getByText( 'You got every card right.' ).waitFor();
		await expect( button( page, 'Study the ones I missed' ) ).toHaveCount(
			0
		);

		// The result is still there on the next visit.
		await page.reload();
		await page.getByText( 'You know 3' ).waitFor();
		await page.goto( studyPage( 'my' ) );
		await expect(
			page.getByRole( 'button', { name: /Deck with check/ } )
		).toContainText( 'You know 3 of 3' );
	} );
}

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

	for ( const theme of [ 'selvedge', 'atelier', 'clean' ] ) {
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
		.poll(
			() =>
				page.evaluate( () =>
					[ ...document.fonts ].some(
						( { family, status } ) =>
							/Bricolage/.test( family ) && status === 'loaded'
					)
				),
			// Fonts can be slow while other tests run.
			{ timeout: 20000 }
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

	// The other block takes a list.
	await page.evaluate( () => {
		const { select, dispatch } = window.wp.data;
		const [ , list ] = select( 'core/block-editor' ).getBlocks();

		dispatch( 'core/block-editor' ).selectBlock( list.clientId );
	} );
	const picker = page.getByRole( 'combobox', { name: 'Decks to show' } );
	if ( ! ( await picker.isVisible() ) ) {
		await page
			.getByRole( 'button', { name: 'Settings', exact: true } )
			.click();
	}
	await picker.fill( 'Cell biology five' );
	await page.getByRole( 'option', { name: 'Cell biology five' } ).click();
	await button( page, 'Remove Cell biology five' ).waitFor();
	await shot( page, 'block-my-decks' );
	expect(
		await page.evaluate(
			() =>
				window.wp.data.select( 'core/block-editor' ).getBlocks()[ 1 ]
					.attributes.decks
		)
	).toEqual( [ seed.decks.study ] );
} );

/**
 * Publishes a deck on a page of its own.
 *
 * @param {Object}   admin An administrator's page.
 * @param {string}   title Title.
 * @param {Object[]} cards Cards.
 * @return {Promise<string>} Address.
 */
const publish = async ( admin, title, cards ) => {
	const id = await newDeck( admin, title, cards, {
		status: 'published',
		study_mode: 'cards',
	} );

	return admin.evaluate(
		( deck ) =>
			window.wp
				.apiFetch( {
					path: '/wp/v2/pages',
					method: 'POST',
					data: {
						title: 'Deck',
						status: 'publish',
						content: `[pressprimer_flashcards_deck id="${ deck }"]`,
					},
				} )
				.then( ( page ) => page.link ),
		id
	);
};

test( 'images and long text get smaller instead of scrolling @browsers', async ( {
	as,
} ) => {
	const admin = await as( 'admin' );
	const image =
		'<img src="/wp-content/plugins/pressprimer-flashcards/assets/images/reports-mascot.png" alt="Mascot" width="1200" height="1200">';
	const words = ( count ) =>
		'Seven words that fill up a card. '.repeat( count );
	const link = await publish( admin, `Fit ${ Date.now() }`, [
		{ front: `${ image }<br>What does this picture show?`, back: 'Short' },
		{ front: words( 14 ), back: 'Text' },
		{ front: words( 60 ), back: 'Too long' },
	] );
	const page = await as( '' );
	const box = page.locator( '.front .scroll' );
	const size = () =>
		page
			.locator( '.front .content' )
			.evaluate( ( text ) =>
				parseFloat( window.getComputedStyle( text ).fontSize )
			);
	const scrolls = () =>
		box.evaluate( ( item ) => item.scrollHeight > item.clientHeight + 1 );

	await page.goto( link );
	await button( page, 'Start' ).click();
	const picture = page.locator( '.front img' );
	await expect
		.poll( () => picture.evaluate( ( item ) => item.naturalWidth ) )
		.toBeGreaterThan( 0 );
	await expect.poll( scrolls ).toBe( false );
	expect( ( await picture.boundingBox() ).height ).toBeGreaterThan( 119 );
	await shot( page, 'fit-image' );

	await page.keyboard.press( 'ArrowRight' );
	await expect( box ).toContainText( 'Seven words' );
	await expect.poll( scrolls ).toBe( false );
	expect( await size() ).toBeGreaterThanOrEqual( 15 );
	await shot( page, 'fit-text' );

	// Too long for any readable size: the usual size, and it scrolls.
	await page.keyboard.press( 'ArrowRight' );
	await expect.poll( scrolls ).toBe( true );
	await expect( box ).toHaveAttribute( 'tabindex', '0' );
	expect( await size() ).toBeGreaterThanOrEqual( 18 );
	await shot( page, 'fit-scroll' );
} );

test( 'links on cards open in a new tab', async ( { as } ) => {
	const admin = await as( 'admin' );
	const link = await publish( admin, `Links ${ Date.now() }`, [
		{ front: '<a href="/?s=more">Read more</a>', back: 'Done' },
	] );
	const page = await as( '' );

	await page.goto( link );
	await button( page, 'Start' ).click();
	const [ opened ] = await Promise.all( [
		page.waitForEvent( 'popup' ),
		page
			.getByRole( 'link', { name: 'Read more (opens in a new tab)' } )
			.click(),
	] );
	expect( opened.url() ).toContain( 's=more' );
	// The card is still there, and not flipped.
	await page.getByRole( 'group', { name: /^Question/ } ).waitFor();
} );

test( 'the animation at the end is the one in the settings', async ( {
	as,
} ) => {
	const admin = await as( 'admin' );
	const link = await publish( admin, `End ${ Date.now() }`, [
		{ front: 'One', back: 'Two' },
	] );

	for ( const kind of [ 'balloons', 'fireworks', 'none', 'confetti' ] ) {
		const page = await as( '' );

		// Only in this browser: the other tests share the site.
		await page.addInitScript( ( value ) => {
			let settings;
			Object.defineProperty( window, 'pressprimer_flashcards_player', {
				get: () => settings,
				set: ( data ) => {
					settings = { ...data, celebration: value };
				},
			} );
		}, kind );
		await page.goto( link );
		await button( page, 'Start' ).click();
		await button( page, 'Finish' ).click();
		await page.getByText( 'Deck complete' ).waitFor();
		await expect( page.locator( '.confetti' ) ).toHaveCount(
			kind === 'none' ? 0 : 1
		);
		if ( kind !== 'none' ) {
			await expect( page.locator( '.confetti' ) ).toHaveAttribute(
				'data-kind',
				kind
			);
		}
		await shot( page, `end-${ kind }` );
	}
} );

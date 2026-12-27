import {
	button,
	expect,
	field,
	focusedLabel,
	newDeck,
	noSidewaysScroll,
	openDeck,
	rest,
	saved,
	screen,
	shot,
	test,
} from './helpers';

const cells = [
	{ front: 'What does a mitochondrion do?', back: 'It makes ATP.' },
	{ front: 'Osmosis', back: 'Movement of water across a membrane.' },
	{ front: 'Mitosis', back: '<ol><li>Prophase</li><li>Metaphase</li></ol>' },
];

const cardsOf = async ( page, id ) =>
	( await rest( page, `/decks/${ id }` ) ).cards;

test( 'write cards with the keyboard @browsers', async ( { as }, info ) => {
	const page = await as( 'admin' );
	const id = await newDeck( page, 'Keys' );

	await openDeck( page, id );
	await expect( field( page, 'Front of card 1' ) ).toBeFocused();

	await page.keyboard.type( 'x < 3 & y', { delay: 4 } );
	// Enter moves on at once: a fast typist's next letter must not land in
	// the old field.
	expect(
		await field( page, 'Front of card 1' ).evaluate( ( front ) => {
			front.dispatchEvent(
				new window.KeyboardEvent( 'keydown', {
					key: 'Enter',
					bubbles: true,
					cancelable: true,
				} )
			);
			return front.ownerDocument.activeElement.getAttribute(
				'aria-label'
			);
		} )
	).toBe( 'Back of card 1' );
	await page.keyboard.type( 'line one' );
	await page.keyboard.press( 'Shift+Enter' );
	await page.keyboard.type( 'line two' );
	await page.keyboard.press( 'Enter' );
	await expect( field( page, 'Front of card 2' ) ).toBeFocused();

	await page.keyboard.type( 'bold ' );
	await button( page, 'Bold' ).click();
	await page.keyboard.type( 'word' );
	await page.keyboard.press( 'Enter' );
	await expect( field( page, 'Back of card 2' ) ).toBeFocused();
	await button( page, 'Bulleted list' ).click();
	await page.keyboard.type( 'one' );
	await page.keyboard.press( 'Enter' );
	await page.keyboard.type( 'two' );
	await page.keyboard.press( 'Tab' );
	await page.keyboard.type( 'a, b, a' );
	await saved( page );

	const cards = await cardsOf( page, id );
	expect( cards ).toHaveLength( 2 );
	expect( cards[ 0 ].front ).toBe( 'x &lt; 3 &amp; y' );
	expect( cards[ 0 ].back ).toMatch( /^line one<br ?\/?>line two$/ );
	expect( cards[ 1 ].front ).toMatch(
		/^bold (&nbsp;)?<(b|strong)>word<\/\2>$/
	);
	expect( cards[ 1 ].back ).toMatch(
		/<ul>\s*<li>one<\/li>\s*<li>two<\/li>\s*<\/ul>/
	);
	expect( cards[ 1 ].tags ).toEqual( [ 'a', 'b' ] );

	// Pasted HTML loses its styles and scripts.
	await field( page, 'Front of card 3' ).click();
	await page.evaluate( () => {
		const clipboardData = new window.DataTransfer();
		clipboardData.setData(
			'text/html',
			'<div style="color:red"><b>Hi</b><img src="x" onerror="window.hacked=1"></div><script>window.hacked=1</script>'
		);
		document.querySelector( ':focus' ).dispatchEvent(
			new window.ClipboardEvent( 'paste', {
				clipboardData,
				bubbles: true,
				cancelable: true,
			} )
		);
	} );
	await page.waitForTimeout( 200 );
	expect( await page.evaluate( () => window.hacked ) ).toBeUndefined();

	// Only Chromium hands a made-up clipboard to the page.
	if ( info.project.name === 'chromium' ) {
		const html = await field( page, 'Front of card 3' ).innerHTML();
		expect( html ).toContain( '<b>Hi</b>' );
		expect( html ).not.toMatch( /style|onerror|script/ );
	}
} );

test( 'pictures, links, theme and preview', async ( { as } ) => {
	const page = await as( 'admin' );
	const id = await newDeck( page, 'Look', cells );
	const preview = () =>
		page.evaluate(
			() =>
				document.querySelector( '.pressprimer-flashcards-preview' )
					.firstElementChild.shadowRoot.innerHTML
		);

	await openDeck( page, id );
	await field( page, 'Front of card 2' ).click();
	await page.keyboard.press( 'End' );
	await button( page, 'Image' ).click();
	await page.getByRole( 'tab', { name: 'Media Library' } ).click();
	await page.locator( '.attachment' ).first().click();
	await button( page, 'Add to card' ).click();
	await page.waitForTimeout( 300 );
	await saved( page );

	let card = ( await cardsOf( page, id ) )[ 1 ];
	expect( card.front ).toMatch( /^Osmosis.*<img/ );
	expect( card.front ).toContain( 'alt="A cell"' );

	await field( page, 'Back of card 2' ).click();
	await page.keyboard.press( 'ControlOrMeta+a' );
	await button( page, 'Link' ).click();
	await page.waitForTimeout( 450 );
	await page.keyboard.type( 'example.com' );
	await page.keyboard.press( 'Enter' );
	await page.waitForTimeout( 500 );
	await saved( page );
	card = ( await cardsOf( page, id ) )[ 1 ];
	expect( card.back ).toMatch(
		/<a href="https:\/\/example\.com"[^>]*>Movement/
	);

	await page.locator( 'label', { hasText: /^Papercut$/ } ).click();
	await page
		.locator( '#pressprimer-flashcards-description' )
		.fill( 'The parts of a cell.' );
	await saved( page );
	await expect.poll( preview ).toContain( 'papercut' );
	expect( await preview() ).toContain( 'Osmosis' );
	expect( await rest( page, `/decks/${ id }` ) ).toMatchObject( {
		theme: 'papercut',
		description: 'The parts of a cell.',
	} );

	await field( page, 'Front of card 1' ).click();
	await shot( page, 'editor', { fullPage: true } );
	await page.setViewportSize( { width: 390, height: 844 } );
	await page.waitForTimeout( 400 );
	await noSidewaysScroll( page );
	await shot( page, 'editor-phone' );
} );

test( 'paste a list and import a large CSV', async ( { as } ) => {
	const page = await as( 'admin' );
	const id = await newDeck( page, 'Many', 3 );

	await openDeck( page, id );
	await button( page, 'Add Many Cards', false ).click();
	await page
		.locator( '#pressprimer-flashcards-paste' )
		.fill(
			'Paris - Capital of France\nwell-being - health\nTerm 1 - repeat\noops'
		);
	await page
		.getByText( '1 line is missing a front or back and will be left out.' )
		.waitFor();
	await shot( page, 'add-many-cards' );
	await button( page, 'Add 2 cards' ).click();
	await page.getByText( '2 cards added.' ).waitFor();
	expect(
		( await cardsOf( page, id ) ).map( ( { front } ) => front )
	).toEqual( [ 'Term 1', 'Term 2', 'Term 3', 'Paris', 'well-being' ] );

	const rows = [
		'Back;Front;Tags',
		...Array.from(
			{ length: 1100 },
			( _, i ) => `answer ${ i };question ${ i };x, y`
		),
		`"'=1+1";"naïve ""q""";`,
	];
	await button( page, 'Add Many Cards', false ).click();
	await page.getByRole( 'tab', { name: 'Import CSV' } ).click();
	await page
		.locator( 'input[type=file]' )
		.last()
		.setInputFiles( {
			name: 'big.csv',
			mimeType: 'text/csv',
			buffer: Buffer.from( rows.join( '\r\n' ), 'latin1' ),
		} );
	await button( page, 'Add 1101 cards' ).click( { timeout: 20000 } );
	await page.getByText( '1101 cards added.' ).waitFor( { timeout: 40000 } );

	const cards = await cardsOf( page, id );
	expect( cards ).toHaveLength( 1106 );
	expect( cards[ 5 ] ).toMatchObject( {
		front: 'question 0',
		tags: [ 'x', 'y' ],
	} );
	expect( cards[ 1104 ].front ).toBe( 'question 1099' );
	expect( cards[ 1105 ] ).toMatchObject( {
		front: 'naïve "q"',
		back: '=1+1',
	} );

	await field( page, 'Front of card 1' ).click();
	const start = Date.now();
	await page.keyboard.type( 'abcdefghij' );
	expect( Date.now() - start, 'typing in a large deck' ).toBeLessThan( 4000 );
	await saved( page );
} );

test( 'reorder, delete and find cards', async ( { as } ) => {
	const page = await as( 'admin' );
	const id = await newDeck( page, 'Order', 8 );
	const order = async () =>
		( await cardsOf( page, id ) )
			.map( ( { front } ) => front.replace( 'Term ', '' ) )
			.join( '' );
	const handle = page.getByRole( 'button', { name: /^Move card 1 / } );

	await openDeck( page, id );
	await handle.focus();
	await page.keyboard.press( 'ArrowDown' );
	await expect.poll( () => focusedLabel( page ) ).toMatch( /Move card 2/ );
	await page.keyboard.press( 'ArrowDown' );
	await expect.poll( () => focusedLabel( page ) ).toMatch( /Move card 3/ );
	await saved( page );
	expect( await order() ).toBe( '23145678' );

	await handle.dragTo(
		page.locator( '.pressprimer-flashcards-row' ).nth( 3 )
	);
	await page.waitForTimeout( 200 );
	await saved( page );
	expect( await order() ).toBe( '31425678' );

	await button( page, 'Delete card 2' ).click();
	await button( page, 'Delete' ).click();
	await page.waitForTimeout( 150 );
	await saved( page );
	expect( await order() ).toBe( '3425678' );

	await page.getByPlaceholder( 'Find a card' ).fill( 'term 5' );
	await expect( page.locator( '.pressprimer-flashcards-row' ) ).toHaveCount(
		1
	);
	await field( page, 'Back of card 4' ).click();
	await page.keyboard.press( 'End' );
	await page.keyboard.type( '!' );
	await page.getByPlaceholder( 'Find a card' ).fill( '' );
	await saved( page );
	expect( ( await cardsOf( page, id ) )[ 3 ].back ).toMatch( /5.*!/ );
} );

test( 'nothing typed is lost when saving fails', async ( { as } ) => {
	const page = await as( 'admin', { quiet: true } );
	const id = await newDeck( page, 'Failure', 2 );
	const back = () => button( page, 'All Decks', false ).click();

	await openDeck( page, id );
	await field( page, 'Front of card 3' ).click();
	await page.keyboard.type( 'Only a front' );
	await field( page, 'Deck title' ).focus();
	await page.getByText( 'Add a back to save this card.' ).waitFor();
	await back();
	await page
		.getByText( 'One card isn’t saved yet.', { exact: false } )
		.waitFor();
	await expect( field( page, 'Back of card 3' ) ).toBeFocused();

	await page.route( /cards|decks/, ( route ) =>
		route.request().method() === 'GET' ? route.continue() : route.abort()
	);
	await page.keyboard.type( 'and a back' );
	await field( page, 'Deck title' ).fill( 'Renamed' );
	await page.getByText( /^Not saved\./ ).waitFor();
	await expect( button( page, 'Try again' ) ).toHaveCount( 2 );
	await expect( field( page, 'Back of card 3' ) ).toHaveText( 'and a back' );

	await page.unroute( /cards|decks/ );
	await button( page, 'Try again' ).last().click();
	await button( page, 'Try again' ).first().click();
	await saved( page );
	const deck = await rest( page, `/decks/${ id }` );
	expect( deck.title ).toBe( 'Renamed' );
	expect( deck.cards[ 2 ].back ).toBe( 'and a back' );

	await field( page, 'Deck title' ).fill( '' );
	await back();
	await page.getByText( 'Give the deck a title.' ).first().waitFor();
	await field( page, 'Deck title' ).fill( 'Quick' );
	await back();
	await page.waitForURL( /flashcards-decks$/ );
	expect( ( await rest( page, `/decks/${ id }` ) ).title ).toBe( 'Quick' );
} );

test( 'teachers and learners see only what they may', async ( { as } ) => {
	const teacher = await as( 'teacher' );
	await teacher.goto( screen( 'decks', '&tests_reset=done' ) );
	await teacher.getByText( 'No decks found.', { exact: false } ).waitFor();
	await expect(
		teacher.locator( '#adminmenu a[href*="flashcards-settings"]' )
	).toHaveCount( 0 );
	await expect(
		teacher.getByRole( 'columnheader', { name: 'Author' } )
	).toHaveCount( 0 );

	await teacher.getByRole( 'link', { name: 'Add New' } ).click();
	await field( teacher, 'What is this deck about?' ).fill(
		'Mine < new & deck'
	);
	await teacher.keyboard.press( 'Enter' );
	await expect( field( teacher, 'Deck title' ) ).toHaveValue(
		'Mine < new & deck'
	);
	await expect( field( teacher, 'Front of card 1' ) ).toBeFocused();
	await expect( button( teacher, 'Image' ) ).toHaveCount( 0 );

	const learner = await as( 'learner', { quiet: true } );
	for ( const name of [ '', 'decks', 'reports', 'settings' ] ) {
		expect( ( await learner.goto( screen( name ) ) ).status() ).toBe( 403 );
	}
} );

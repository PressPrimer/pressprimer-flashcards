import fs from 'fs';
import {
	button,
	expect,
	field,
	focusedLabel,
	newDeck,
	noSidewaysScroll,
	openDeck,
	rest,
	save,
	screen,
	shot,
	test,
	tool,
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
	// Typing starts before the text editor has loaded, and nothing is lost.
	await field( page, 'Front of card 1' ).focus();
	await page.keyboard.type( 'x < 3 & y', { delay: 4 } );
	// Ctrl+Enter moves on at once: a fast typist's next letter must not land in
	// the old field.
	expect(
		await field( page, 'Front of card 1' ).evaluate( ( front ) => {
			front.dispatchEvent(
				new window.KeyboardEvent( 'keydown', {
					key: 'Enter',
					keyCode: 13,
					ctrlKey: true,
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
	// Enter only starts a new line, whether the text editor is ready or not.
	await page.keyboard.press( 'Enter' );
	await page.keyboard.type( 'line two' );
	await expect( field( page, 'Back of card 1' ) ).toBeFocused();
	await tool( page, /^Bold/ ).waitFor();
	await page.keyboard.press( 'Enter' );
	await page.keyboard.type( 'line three' );
	await page.keyboard.press( 'Shift+Enter' );
	await page.keyboard.type( 'line four' );
	await page.keyboard.press( 'Control+Enter' );
	await expect( field( page, 'Front of card 2' ) ).toBeFocused();

	await page.keyboard.type( 'bold ' );
	await tool( page, /^Bold/ ).click();
	await page.keyboard.type( 'word' );
	await page.keyboard.press( 'Control+Enter' );
	await expect( field( page, 'Back of card 2' ) ).toBeFocused();
	await tool( page, /^Bullet/ ).click();
	await page.keyboard.type( 'one' );
	await page.keyboard.press( 'Enter' );
	await page.keyboard.type( 'two' );
	await page.keyboard.press( 'Control+Enter' );
	await expect( field( page, 'Front of card 3' ) ).toBeFocused();
	await page.getByRole( 'combobox', { name: 'Tags for card 2' } ).focus();
	await page.keyboard.type( 'a,b,a,' );
	await page.keyboard.press( 'Escape' );
	await save( page );

	const cards = await cardsOf( page, id );
	expect( cards ).toHaveLength( 2 );
	expect( cards[ 0 ].front ).toBe( 'x &lt; 3 &amp; y' );
	expect( cards[ 0 ].back ).toMatch(
		/^line one<br ?\/?>line two<br ?\/?>line three<br ?\/?>line four$/
	);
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
		expect( html ).toMatch( /<(b|strong)>Hi<\/\1>/ );
		expect( html ).not.toMatch( /color|onerror|script/ );
	}
} );

test( 'click and type while the text editor is still loading', async ( {
	as,
} ) => {
	const page = await as( 'admin' );
	const id = await newDeck( page, 'Slow', 3 );

	await page.route(
		/tinymce\/(themes|plugins|skins|langs)/,
		async ( route ) => {
			await new Promise( ( resolve ) => setTimeout( resolve, 400 ) );
			await route.continue().catch( () => {} );
		}
	);
	await openDeck( page, id );

	for ( const number of [ 1, 3, 2 ] ) {
		await field( page, `Front of card ${ number }` ).click();
		await page.keyboard.press( 'End' );
		await page.keyboard.type( '!' );
	}

	await tool( page, 'Bold' ).waitFor();
	await page.keyboard.type( '?' );
	await save( page );
	expect(
		( await cardsOf( page, id ) ).map( ( { front } ) => front )
	).toEqual( [ 'Term 1!', 'Term 2!?', 'Term 3!' ] );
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
	await tool( page, 'Image' ).click();
	await page.getByRole( 'tab', { name: 'Media Library' } ).click();
	await page.locator( '.attachment' ).first().click();
	await button( page, 'Add to card' ).click();
	await page.waitForTimeout( 300 );
	await save( page );

	let card = ( await cardsOf( page, id ) )[ 1 ];
	expect( card.front ).toMatch( /^Osmosis.*<img/ );
	expect( card.front ).toContain( 'alt="A cell"' );

	await field( page, 'Back of card 2' ).click();
	await page.keyboard.press( 'ControlOrMeta+a' );
	await tool( page, /link/ ).click();
	await page
		.locator( '.mce-window input' )
		.first()
		.fill( 'https://example.com' );
	await page
		.locator( '.mce-window' )
		.getByRole( 'button', { name: 'Ok' } )
		.first()
		.click();
	await save( page );
	card = ( await cardsOf( page, id ) )[ 1 ];
	expect( card.back ).toMatch(
		/<a href="https:\/\/example\.com\/?"[^>]*>Movement/
	);

	await page.locator( 'label', { hasText: /^Atelier$/ } ).click();
	await page
		.locator( '#pressprimer-flashcards-description' )
		.fill( 'The parts of a cell.' );
	await save( page );
	await expect.poll( preview ).toContain( 'atelier' );
	expect( await preview() ).toContain( 'Osmosis' );
	expect( await rest( page, `/decks/${ id }` ) ).toMatchObject( {
		theme: 'atelier',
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
	test.setTimeout( 120000 );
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
	await page.getByText( '2 cards added.', { exact: false } ).waitFor();
	await save( page );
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
	await page.getByRole( 'tab', { name: 'Import a file' } ).click();
	await page
		.locator( 'input[type=file]' )
		.last()
		.setInputFiles( {
			name: 'big.csv',
			mimeType: 'text/csv',
			buffer: Buffer.from( rows.join( '\r\n' ), 'latin1' ),
		} );
	await button( page, 'Add 1101 cards' ).click( { timeout: 20000 } );
	await page.getByText( '1101 cards added.', { exact: false } ).waitFor();
	// Three requests with up to 500 cards each. The integration tests check
	// that these stay cheap; a slow test machine only needs patience.
	await save( page, 45000 );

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
	await save( page );
} );

test( 'a deck moves to another site as JSON and XML', async ( { as } ) => {
	const page = await as( 'admin' );
	const id = await newDeck(
		page,
		'Moving',
		[
			{
				front: '<b>Bold</b>, 1 &lt; 2',
				back: '<ul><li>one</li></ul>',
				explanation: 'Why',
				tags: [ 'x' ],
			},
			{ front: 'Two', back: '2' },
		],
		{
			description: 'About it',
			theme: 'riso',
			accent: '#0a7d5a',
			study_mode: 'check',
		}
	);

	for ( const format of [ 'JSON', 'XML' ] ) {
		await openDeck( page, id );
		await button( page, 'Export' ).click();
		await shot( page, 'export' );
		await page
			.getByRole( 'radio', { name: new RegExp( `^${ format }` ) } )
			.check();
		const download = page.waitForEvent( 'download' );
		await page
			.getByRole( 'dialog' )
			.getByRole( 'button', { name: 'Export' } )
			.click();
		const file = await download;
		expect( file.suggestedFilename() ).toBe(
			`moving.${ format.toLowerCase() }`
		);

		await page.goto( screen( 'decks', '&action=new' ) );
		await button( page, 'Add Many Cards', false ).click();
		await page.getByRole( 'tab', { name: 'Import a file' } ).click();
		await page
			.locator( 'input[type=file]' )
			.last()
			.setInputFiles( {
				name: file.suggestedFilename(),
				mimeType: 'text/plain',
				buffer: fs.readFileSync( await file.path() ),
			} );
		await button( page, 'Add 2 cards' ).click();
		await expect( field( page, 'Title' ) ).toHaveValue( 'Moving' );
		await save( page );
		const made = new URL( page.url() ).searchParams.get( 'deck' );
		const deck = await rest( page, `/decks/${ made }` );
		expect( Number( made ) ).not.toBe( id );
		expect( deck ).toMatchObject( {
			title: 'Moving',
			description: 'About it',
			theme: 'riso',
			accent: '#0a7d5a',
			study_mode: 'check',
		} );
		expect( deck.cards[ 0 ] ).toMatchObject( {
			front: '<b>Bold</b>, 1 &lt; 2',
			back: '<ul><li>one</li></ul>',
			explanation: 'Why',
			tags: [ 'x' ],
		} );
	}
} );

test( 'a deck has its own mode, buttons, order and sides', async ( { as } ) => {
	const page = await as( 'admin' );
	const id = await newDeck( page, 'Own options', 2 );

	await openDeck( page, id );
	await field( page, 'Text for “Good”' ).fill( 'I knew it' );
	await page.getByRole( 'switch', { name: 'Shuffle cards' } ).click();
	await page.getByRole( 'switch', { name: 'Swap sides' } ).click();
	await expect(
		page.locator( '.pressprimer-flashcards-preview .front' )
	).toContainText( 'Meaning 1' );
	await shot( page, 'editor-options' );
	await save( page );
	await openDeck( page, id );
	await expect( field( page, 'Text for “Good”' ) ).toHaveValue( 'I knew it' );
	expect( await rest( page, `/decks/${ id }` ) ).toMatchObject( {
		shuffle: true,
		swap_sides: true,
		button_labels: { good: 'I knew it', again: '' },
	} );

	// Cards only has no answer buttons, so there is no text to set.
	await page
		.locator( '#pressprimer-flashcards-mode' )
		.click( { force: true } );
	await page
		.locator( '.ant-select-item:visible', { hasText: /^Cards only$/ } )
		.click();
	await expect( field( page, 'Text for “Good”' ) ).toHaveCount( 0 );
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
	await save( page );
	expect( await order() ).toBe( '23145678' );

	await button( page, 'Collapse All' ).click();
	await handle.dragTo(
		page.locator( '.pressprimer-flashcards-row' ).nth( 3 )
	);
	await page.waitForTimeout( 200 );
	await save( page );
	expect( await order() ).toBe( '31425678' );

	await button( page, 'Remove card 2' ).click();
	await button( page, 'Remove' ).click();
	await page.waitForTimeout( 150 );
	await save( page );
	expect( await order() ).toBe( '3425678' );

	await button( page, 'Expand All' ).click();
	await page.getByPlaceholder( 'Find a card' ).fill( 'term 5' );
	await expect( page.locator( '.pressprimer-flashcards-row' ) ).toHaveCount(
		1
	);
	await field( page, 'Back of card 4' ).click();
	await page.keyboard.press( 'End' );
	await page.keyboard.type( '!' );
	await page.getByPlaceholder( 'Find a card' ).fill( '' );
	await save( page );
	expect( ( await cardsOf( page, id ) )[ 3 ].back ).toMatch( /5.*!/ );
} );

test( 'nothing typed is lost when saving fails', async ( { as } ) => {
	const page = await as( 'admin', { quiet: true } );
	const id = await newDeck( page, 'Failure', 2 );
	const click = () => button( page, 'Save Deck' ).first().click();

	await openDeck( page, id );
	await field( page, 'Front of card 3' ).click();
	await page.keyboard.type( 'Only a front' );
	await click();
	await page
		.getByText( 'Add a back to this card', { exact: false } )
		.waitFor();
	await expect( field( page, 'Back of card 3' ) ).toBeFocused();
	await page.keyboard.type( 'and a back' );
	await field( page, 'Title' ).fill( '' );
	await click();
	await page.getByText( 'Give the deck a title.' ).waitFor();
	await expect( field( page, 'Title' ) ).toBeFocused();
	await field( page, 'Title' ).fill( 'Renamed' );

	// The title goes through, the cards do not.
	await page.route( /cards/, ( route ) =>
		route.request().method() === 'GET' ? route.continue() : route.abort()
	);
	await click();
	await page
		.getByText( 'Not everything was saved.', { exact: false } )
		.waitFor();
	await expect( field( page, 'Back of card 3' ) ).toHaveText( 'and a back' );

	await page.unroute( /cards/ );
	await save( page );
	const deck = await rest( page, `/decks/${ id }` );
	expect( deck.title ).toBe( 'Renamed' );
	expect( deck.cards.map( ( { back } ) => back ) ).toEqual( [
		'Meaning <b>1</b>',
		'Meaning <b>2</b>',
		'and a back',
	] );

	// Leaving asks first only when something would be lost.
	await field( page, 'Title' ).fill( 'Quick' );
	await button( page, 'Cancel' ).first().click();
	await page.getByText( 'Leave without saving?' ).last().waitFor();
	await button( page, 'Keep Editing' ).click();
	await save( page );
	await button( page, 'Cancel' ).first().click();
	await page.waitForURL( /flashcards-decks$/ );
	expect( ( await rest( page, `/decks/${ id }` ) ).title ).toBe( 'Quick' );
} );

test( 'create a deck, collapse cards and resize a field', async ( { as } ) => {
	const page = await as( 'admin' );

	await page.goto( screen( 'decks', '&action=new' ) );
	await page.getByRole( 'heading', { name: 'Create New Deck' } ).waitFor();
	await expect( field( page, 'Title' ) ).toBeFocused();
	await shot( page, 'editor-new', { fullPage: true } );
	await page.keyboard.type( 'Brand new' );
	await field( page, 'Front of card 1' ).click();
	await page.keyboard.type( 'One' );
	await page.keyboard.press( 'Control+Enter' );
	await page.keyboard.type( 'Uno' );
	await button( page, 'Add explanation to card 1' ).click();
	await expect( field( page, 'Explanation for card 1' ) ).toBeFocused();
	await page.keyboard.type( 'Used for counting.' );
	await save( page );
	await page.getByRole( 'heading', { name: 'Edit Deck' } ).waitFor();
	const id = Number( new URL( page.url() ).searchParams.get( 'deck' ) );
	expect( ( await cardsOf( page, id ) )[ 0 ] ).toMatchObject( {
		front: 'One',
		back: 'Uno',
		explanation: 'Used for counting.',
	} );

	// A second save changes the card instead of adding another.
	await field( page, 'Back of card 1' ).click();
	await page.keyboard.press( 'End' );
	await page.keyboard.type( '!' );
	await save( page );
	expect( ( await cardsOf( page, id ) ).map( ( { back } ) => back ) ).toEqual(
		[ 'Uno!' ]
	);

	const front = field( page, 'Front of card 1' );
	const before = await front.boundingBox();
	await page.mouse.move(
		before.x + before.width - 4,
		before.y + before.height - 4
	);
	await page.mouse.down();
	await page.mouse.move(
		before.x + before.width - 4,
		before.y + before.height + 400,
		{ steps: 5 }
	);
	await page.mouse.up();
	expect( ( await front.boundingBox() ).height ).toBeGreaterThan(
		before.height + 350
	);

	const toggle = page.getByRole( 'button', { name: /^Card 1/ } );
	await toggle.click();
	await expect( front ).toHaveCount( 0 );
	await expect( toggle ).toContainText( 'OneUno!' );
	await toggle.click();
	await expect( front ).toHaveText( 'One' );
} );

test( 'write math and see it drawn', async ( { as } ) => {
	const page = await as( 'admin' );
	const id = await newDeck( page, 'Math', [
		{ front: 'Area of a circle', back: 'x' },
	] );
	const katex = page.locator( '.pressprimer-flashcards-preview .katex' );

	await openDeck( page, id );
	await field( page, 'Back of card 1' ).click();
	await page.keyboard.press( 'ControlOrMeta+a' );
	await tool( page, 'Math' ).click();
	await field( page, 'LaTeX' ).fill( 'a < \\pi r^2' );
	await page
		.locator( '.pressprimer-flashcards-math-preview .katex' )
		.waitFor();
	await shot( page, 'math-window' );
	await button( page, 'Insert' ).click();
	await expect( field( page, 'Back of card 1' ) ).toHaveText(
		'\\(a < \\pi r^2\\)'
	);
	await expect( katex.first() ).toBeAttached();
	await save( page );
	expect( ( await cardsOf( page, id ) )[ 0 ].back ).toBe(
		'\\(a &lt; \\pi r^2\\)'
	);
	await page.goto( screen( 'cards', '&s=Area+of+a+circle' ) );
	await page.locator( '#the-list .katex' ).first().waitFor();
} );

test( 'reuse cards from the library', async ( { as } ) => {
	const page = await as( 'admin' );
	const word = `Shared ${ Date.now() }`;
	const first = await newDeck( page, `${ word } source`, [
		{
			front: word,
			back: 'Same everywhere',
			categories: [ 'Reuse > Deep' ],
		},
	] );
	const second = await newDeck( page, 'Borrower', 1 );

	await openDeck( page, second );
	await button( page, 'Add from Library', false ).click();
	await page.getByRole( 'searchbox', { name: 'Search cards' } ).fill( word );
	await page.getByRole( 'checkbox', { name: word } ).check();
	await shot( page, 'library' );
	await button( page, 'Add 1 card' ).click();
	await page
		.getByText( `Also in: ${ word } source.`, { exact: false } )
		.waitFor();
	await field( page, 'Back of card 2' ).click();
	await page.keyboard.press( 'End' );
	await page.keyboard.type( ' now' );
	await save( page );
	expect( ( await cardsOf( page, first ) )[ 0 ].back ).toBe(
		'Same everywhere now'
	);

	await button( page, 'Remove card 2' ).click();
	await page.getByText( 'It stays in your card library.' ).waitFor();
	await button( page, 'Remove' ).click();
	await save( page );
	expect( await cardsOf( page, second ) ).toHaveLength( 1 );
	expect( await cardsOf( page, first ) ).toHaveLength( 1 );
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
	await field( teacher, 'Title' ).fill( 'Mine < new & deck' );
	await field( teacher, 'Front of card 1' ).click();
	await tool( teacher, 'Math' ).waitFor();
	await expect( tool( teacher, 'Image' ) ).toHaveCount( 0 );
	await save( teacher );
	await teacher.goto( screen( 'decks' ) );
	await teacher.getByRole( 'link', { name: 'Mine < new & deck' } ).waitFor();

	const learner = await as( 'learner', { quiet: true } );
	for ( const name of [
		'',
		'decks',
		'cards',
		'categories',
		'tags',
		'reports',
		'settings',
	] ) {
		expect( ( await learner.goto( screen( name ) ) ).status() ).toBe( 403 );
	}
} );

test( 'draft cards with AI', async ( { as } ) => {
	const page = await as( 'drafter' );
	const window = page.getByRole( 'dialog', { name: 'Draft with AI' } );

	await page.goto( screen( 'decks', '&tests_reset=done' ) );
	const id = await newDeck( page, 'Photosynthesis', [
		{
			front: 'What gas do plants take in for photosynthesis?',
			back: 'CO2',
		},
	] );

	await openDeck( page, id );
	await button( page, 'Draft with AI' ).click();
	await expect( button( window, 'Draft Cards' ) ).toBeDisabled();
	await field( window, 'Paste a lesson, article or notes' ).fill(
		'Photosynthesis turns light, water and carbon dioxide into sugar and oxygen.'
	);
	await window.getByLabel( 'Number of cards' ).fill( '4' );
	await expect( window ).toContainText( 'are sent to OpenAI.' );
	await expect( window ).toContainText( 'You can draft 12 more cards' );
	await shot( page, 'ai-draft' );
	await button( window, 'Draft Cards' ).click();
	await expect(
		window.getByRole( 'heading', { name: '3 drafts to check' } )
	).toBeFocused();
	await expect( window ).toContainText( 'You got fewer cards' );
	await window.locator( '.katex' ).first().waitFor();
	await expect( window ).toContainText( '<strong>' );
	await shot( page, 'ai-review' );

	// Closing leaves the deck as it was: one card, and an empty one to fill in.
	await button( window, 'Cancel' ).click();
	await expect( field( page, 'Front of card 3' ) ).toHaveCount( 0 );

	// Again from a topic, which starts as the deck's title.
	await button( page, 'Draft with AI' ).click();
	await window.getByRole( 'tab', { name: 'From a topic' } ).click();
	await expect( field( window, 'Topic' ) ).toHaveValue( 'Photosynthesis' );
	await expect( window ).toContainText( 'You can draft 9 more cards' );
	await window.getByLabel( 'Number of cards' ).fill( '4' );
	await button( window, 'Draft Cards' ).click();
	await window.getByRole( 'checkbox', { name: /Which HTML tag/ } ).uncheck();
	await button( window, 'Add 2 cards' ).click();
	await page
		.getByText( '2 cards added. Save the deck to keep them.' )
		.waitFor();
	expect( await cardsOf( page, id ) ).toHaveLength( 1 );
	await save( page );

	const cards = await cardsOf( page, id );
	expect( cards ).toHaveLength( 3 );
	expect( cards[ 1 ].back ).toContain( '\\(6CO_2 + 6H_2O' );
	expect( cards[ 2 ].explanation ).toContain( 'chlorophyll' );

	// Six are left this month, so a window can't ask for more.
	await button( page, 'Draft with AI' ).click();
	await expect( window.getByLabel( 'Number of cards' ) ).toHaveValue( '6' );
	await page.setViewportSize( { width: 390, height: 844 } );
	await noSidewaysScroll( page );
	await shot( page, 'ai-draft-phone' );
} );

test( 'AI stays out of sight until it works', async ( { as } ) => {
	const teacher = await as( 'teacher' );

	await teacher.goto( screen( 'decks' ) );
	await openDeck( teacher, await newDeck( teacher, 'No AI' ) );
	await button( teacher, 'Add Many Cards' ).waitFor();
	await expect( teacher.locator( 'body' ) ).not.toContainText(
		/with AI|API key/
	);
} );

test( 'spaces and lines typed as the text editor starts are kept @browsers', async ( {
	as,
} ) => {
	const page = await as( 'admin' );
	const front = field( page, 'Front' );

	for ( const [ keys, text ] of [
		[ [ 'Space' ], /^one\stwo$/ ],
		[ [ 'Enter' ], /^one\ntwo$/ ],
		[ [ 'Space', 'ArrowLeft', 'ArrowLeft' ], /^ontwoe\s?$/ ],
	] ) {
		let start;
		const started = new Promise( ( resolve ) => {
			start = resolve;
		} );

		// Hold the text editor back until the keys are pressed.
		await page.route( /tinymce\/themes\//, async ( route ) => {
			await started;
			await route.continue();
		} );
		await page.goto( screen( 'cards', '&action=new' ), {
			waitUntil: 'commit',
		} );
		await front.click();
		await page.keyboard.type( 'one' );
		for ( const key of keys ) {
			await page.keyboard.press( key );
		}
		await expect( tool( page, /^Bold/ ) ).toHaveCount( 0 );
		start();
		await tool( page, /^Bold/ ).waitFor();
		await page.keyboard.type( 'two' );
		expect(
			await front.evaluate( ( { innerText } ) => innerText ),
			keys.join()
		).toMatch( text );
		await page.evaluate( () =>
			window.addEventListener(
				'beforeunload',
				( event ) => event.stopImmediatePropagation(),
				true
			)
		);
		await page.unrouteAll();
	}
} );

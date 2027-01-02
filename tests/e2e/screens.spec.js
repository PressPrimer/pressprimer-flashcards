import fs from 'fs';
import {
	button,
	expect,
	field,
	newDeck,
	noSidewaysScroll,
	openDeck,
	rest,
	save,
	screen,
	seed,
	shot,
	test,
} from './helpers';

const search = async ( page, text ) => {
	await page.getByRole( 'searchbox', { name: 'Search Decks' } ).fill( text );
	await button( page, 'Search Decks' ).click();
	await page.waitForURL( /[?&]s=/ );
};

test( 'deck list: search, filter, sort, export and duplicate', async ( {
	as,
} ) => {
	const page = await as( 'admin' );
	const rows = page.locator( '#the-list tr' );
	const name = `Export ${ Date.now() }`;

	await newDeck( page, name, 3 );
	await page.goto( screen( 'decks' ) );
	await expect( rows ).toHaveCount( 20 );
	await expect(
		page.getByRole( 'columnheader', { name: 'Author' } ).first()
	).toBeVisible();
	await shot( page, 'decks' );

	await page
		.getByRole( 'combobox', { name: 'Filter by status' } )
		.selectOption( 'published' );
	await button( page, 'Filter' ).click();
	await expect( rows.first() ).toContainText( 'Published' );
	await expect( page.locator( '#the-list' ) ).not.toContainText( 'Draft' );

	await page.goto( screen( 'decks', '&s=filler&orderby=title&order=asc' ) );
	await expect( rows.first() ).toContainText( 'Filler 1' );

	await page.goto( screen( 'decks' ) );
	await search( page, name );
	await rows.first().hover();
	const download = page.waitForEvent( 'download' );
	await button( page, 'Export', true ).click();
	await page.getByRole( 'radio', { name: /^CSV/ } ).check();
	await page
		.getByRole( 'dialog' )
		.getByRole( 'button', { name: 'Export' } )
		.click();
	const file = await download;
	expect( file.suggestedFilename() ).toBe(
		`${ name.toLowerCase().replace( ' ', '-' ) }.csv`
	);
	expect( fs.readFileSync( await file.path(), 'utf8' ) ).toMatch(
		/^\ufefffront,back,explanation,categories,tags\r\n"?Term 1/
	);

	await rows.first().hover();
	await rows.first().getByRole( 'link', { name: 'Duplicate' } ).click();
	await page.getByText( '1 deck duplicated.', { exact: false } ).waitFor();
	const copy = page.getByRole( 'link', {
		name: `${ name } (Copy)`,
	} );
	await copy.click();
	await field( page, 'Title' ).waitFor();
	await expect( field( page, 'Back of card 3' ) ).toContainText(
		'Meaning 3'
	);
} );

test( 'deck list: delete one deck, then several', async ( { as } ) => {
	const page = await as( 'admin' );
	const rows = page.locator( '#the-list tr' );

	await newDeck( page, 'Zebra to delete', 1, { status: 'private' } );
	await newDeck( page, 'Bulk one', 1 );
	await newDeck( page, 'Bulk two', 1 );
	await page.goto( screen( 'decks', '&s=zebra' ) );
	await rows.first().hover();
	await rows
		.first()
		.getByRole( 'link', { name: 'Delete', exact: true } )
		.click();
	await page.getByText( 'Delete “Zebra to delete”?' ).last().waitFor();
	await button( page, 'Cancel' ).click();
	await expect( rows ).toHaveCount( 1 );
	await rows.first().hover();
	await rows
		.first()
		.getByRole( 'link', { name: 'Delete', exact: true } )
		.click();
	await page
		.getByRole( 'dialog' )
		.getByRole( 'button', { name: 'Delete' } )
		.click();
	await page.getByText( '1 deck deleted.', { exact: false } ).waitFor();

	await page.goto( screen( 'decks', '&s=bulk' ) );
	const apply = button( page, 'Apply' ).first();
	await page.locator( '#bulk-action-selector-top' ).selectOption( 'delete' );
	await apply.click();
	await page.getByText( 'Select the decks to delete.' ).waitFor();
	await page.getByLabel( 'Select Bulk one' ).check();
	await page.getByLabel( 'Select Bulk two' ).check();
	await apply.click();
	await page.getByText( 'Delete 2 decks?' ).last().waitFor();
	await page
		.getByRole( 'dialog' )
		.getByRole( 'button', { name: 'Delete' } )
		.click();
	await page.getByText( '2 decks deleted.', { exact: false } ).waitFor();
	await page.goto( screen( 'decks', '&s=bulk' ) );
	await page.getByText( 'No decks found.', { exact: false } ).waitFor();
} );

test( 'dashboard adds up only your own decks', async ( { as } ) => {
	const page = await as( 'reporter' );

	await page.goto( screen() );
	const totals = page.locator( '.pressprimer-flashcards-totals' );
	await expect( totals ).toHaveText(
		'1Published Decks6Cards2Learners38%Average Mastery'
	);
	await expect(
		page.locator( '.pressprimer-flashcards-hard li' ).first()
	).toHaveText( 'OsmosisReported deck, missed 5 times' );
	await expect(
		page.getByRole( 'link', { name: 'Open Settings' } )
	).toHaveCount( 0 );
	// Only administrators are asked for an email address.
	await expect( field( page, 'Email address' ) ).toHaveCount( 0 );
} );

test( 'dashboard for administrators, and dismissing the email offer', async ( {
	as,
} ) => {
	const page = await as( 'admin' );

	await page.goto( screen( '', '&tests_reset=done' ) );
	await page.getByText( 'Osmosis' ).waitFor();
	await expect( field( page, 'Email address' ) ).toHaveValue( '' );
	await shot( page, 'dashboard', { fullPage: true } );
	await page.setViewportSize( { width: 390, height: 844 } );
	await noSidewaysScroll( page );
	await shot( page, 'dashboard-phone', { fullPage: true } );

	await Promise.all( [
		page.waitForResponse( /email-optin/ ),
		button( page, 'Dismiss' ).click(),
	] );
	await page.goto( screen() );
	await page.getByText( 'Osmosis' ).waitFor();
	await expect( field( page, 'Email address' ) ).toHaveCount( 0 );
} );

test( 'study activity as a chart and a table', async ( { as } ) => {
	const page = await as( 'reporter' );
	const panel = page.locator( '.pressprimer-flashcards-activity' );
	const line = panel.locator( '.recharts-line-curve' );
	const tip = panel.locator( '.pressprimer-flashcards-chart-tip' );

	await page.goto( screen( 'reports' ) );
	await line.waitFor();
	await expect( panel ).toContainText( '70 cards reviewed in this period' );
	await shot( page, 'activity' );

	// Today is at the right edge: 12 cards by 2 learners.
	const box = await panel.locator( '.recharts-cartesian-grid' ).boundingBox();
	const today = () =>
		page.mouse.move( box.x + box.width - 1, box.y + box.height / 2 );
	await today();
	await expect( tip ).toContainText( '12 Cards Reviewed' );
	await panel.getByText( 'Active Learners' ).click();
	await today();
	await expect( tip ).toContainText( '2 Active Learners' );

	await button( page, 'Show as table' ).click();
	await expect( panel.locator( 'tr.ant-table-row' ) ).toHaveCount( 3 );
	await expect( panel.locator( 'tr.ant-table-row' ).first() ).toContainText(
		/122$/
	);
	await button( page, 'Show as chart' ).click();

	await panel.locator( '.ant-select' ).click();
	await page.locator( '.ant-select-item', { hasText: '90 days' } ).click();
	await expect( panel ).toContainText( '100 cards reviewed in this period' );
	await line.waitFor();
	await page.setViewportSize( { width: 390, height: 844 } );
	await noSidewaysScroll( page );
	await shot( page, 'activity-phone', { fullPage: true } );
} );

test( 'email offer at a milestone, then the review request', async ( {
	as,
} ) => {
	const page = await as( 'veteran' );
	const offer = page.getByRole( 'region', { name: /reviewed 100 cards/ } );

	// The dashboard has its own form, so the offer waits for another screen.
	await page.goto( screen( '', '&tests_reset=done' ) );
	await page.getByText( 'Quick Actions' ).waitFor();
	await expect( offer ).toHaveCount( 0 );
	await expect( field( page, 'Email address' ) ).toHaveCount( 1 );

	await page.goto( screen( 'decks' ) );
	await expect( offer.getByLabel( 'Email address' ) ).toHaveValue( '' );
	await shot( page, 'milestone' );
	await page.setViewportSize( { width: 390, height: 844 } );
	await noSidewaysScroll( page );
	await page.setViewportSize( { width: 1360, height: 900 } );
	await Promise.all( [
		page.waitForResponse( /email-optin/ ),
		button( page, 'Dismiss this notice' ).click(),
	] );
	await expect( offer ).toHaveCount( 0 );
	await page.reload();
	await page.getByRole( 'heading', { name: 'Decks' } ).waitFor();
	await expect( offer ).toHaveCount( 0 );

	// A week later it is time for the review request.
	await page.goto( screen( 'reports', '&tests_later=1' ) );
	await expect( offer ).toContainText( 'Are you enjoying the plugin?' );
	await shot( page, 'review-request' );
	const love = page.getByRole( 'link', { name: 'Yes, I love it!' } );
	await expect( love ).toHaveAttribute(
		'href',
		'https://wordpress.org/support/plugin/pressprimer-flashcards/reviews/#new-post'
	);
	await Promise.all( [
		page.waitForResponse( /review-request/ ),
		button( page, 'Remind me later' ).click(),
	] );
	await page.goto( screen( 'reports' ) );
	await page.getByText( 'Results by' ).waitFor();
	await expect( offer ).toHaveCount( 0 );
} );

test( 'reports: results, hardest cards, search and sort', async ( { as } ) => {
	const page = await as( 'reporter' );

	await page.goto( screen( 'reports' ) );
	const rows = page.locator( 'tr.ant-table-row' );
	await expect( rows ).toHaveCount( 2 );
	await expect( rows.first() ).toContainText( /Reported deck.*4.*2.*38%.*6/ );
	await expect( rows.last() ).toContainText( 'Draft' );

	await button( page, 'Expand row' ).click();
	await expect(
		page.locator( '.ant-table-expanded-row tr.ant-table-row' ).first()
	).toHaveText( 'Osmosis52' );
	await shot( page, 'reports', { fullPage: true } );

	await page.getByPlaceholder( 'Search decks' ).fill( 'unstud' );
	await expect( page.getByText( 'Reported deck' ) ).toHaveCount( 0 );
	await expect( page.getByText( 'Unstudied deck' ) ).toHaveCount( 1 );
	await page.getByPlaceholder( 'Search decks' ).fill( '' );
	await page.getByText( 'Reported deck' ).waitFor();
	await page.getByRole( 'columnheader', { name: 'Deck' } ).click();
	await expect( rows.first() ).toContainText( 'Unstudied deck' );
	await page.setViewportSize( { width: 390, height: 844 } );
	await noSidewaysScroll( page );
} );

test( 'settings are kept', async ( { as } ) => {
	const page = await as( 'admin' );
	const count = page.locator( '#pressprimer-flashcards-new-cards' );

	await page.goto( screen( 'settings' ) );
	await rest( page, '/settings', {
		method: 'POST',
		data: { new_cards_per_session: 10, default_theme: 'clean' },
	} );
	await page.reload();
	await count.fill( '7' );
	await shot( page, 'settings', { fullPage: true } );
	await button( page, 'Appearance' ).click();
	await page.locator( 'label', { hasText: /^Midnight$/ } ).click();
	await page
		.locator( '#pressprimer-flashcards-font' )
		.click( { force: true } );
	await page.locator( '.ant-select-item', { hasText: 'Georgia' } ).click();
	await page
		.locator( '#pressprimer-flashcards-font-size' )
		.click( { force: true } );
	await page
		.locator( '.ant-select-item:visible', { hasText: /^20 px$/ } )
		.click();
	await expect(
		page.locator( '.pressprimer-flashcards-preview .app' )
	).toHaveCSS( 'font-family', /Georgia/ );
	await page.getByText( 'Default Theme' ).waitFor();
	await page
		.locator( '#pressprimer-flashcards-celebration' )
		.click( { force: true } );
	await page.locator( '.ant-select-item', { hasText: 'Balloons' } ).click();
	await button( page, 'Play Animation' ).waitFor();
	await shot( page, 'appearance', { fullPage: true } );
	await button( page, 'Save Settings' ).click();
	await page.getByText( 'Settings saved.' ).waitFor();
	await page.reload();
	await expect( count ).toHaveValue( '7' );
	await button( page, 'Appearance' ).click();
	expect( await rest( page, '/settings' ) ).toMatchObject( {
		font: 'georgia',
		font_size: 20,
		celebration: 'balloons',
	} );
	await expect(
		page.getByRole( 'radio', { name: 'Midnight' } )
	).toBeChecked();

	// The other tests see the usual look.
	await rest( page, '/settings', {
		method: 'POST',
		data: {
			default_theme: 'clean',
			font: '',
			font_size: 0,
			celebration: 'confetti',
		},
	} );

	await button( page, 'Advanced' ).click();
	await page.getByRole( 'switch' ).click();
	await expect( page.getByRole( 'switch' ) ).toBeChecked();
} );

test( 'every theme shows after one with its own fonts', async ( { as } ) => {
	const page = await as( 'admin' );
	const surface = page.locator(
		'.pressprimer-flashcards-player .surface, .pressprimer-flashcards-preview .surface'
	);

	await page.goto( screen( 'settings' ) );
	await button( page, 'Appearance' ).click();
	for ( const name of [
		'Selvedge',
		'Clean',
		'Riso',
		'Atelier',
		'Chalk',
		'Studio',
		'Selvedge',
	] ) {
		await page
			.getByRole( 'radio', { name: new RegExp( name ) } )
			.first()
			.check( { force: true } );
		await expect( surface.first(), name ).toHaveCSS(
			'visibility',
			'visible'
		);
	}
} );

test( 'study mode, integrations, danger zone and tooltips', async ( {
	as,
} ) => {
	const page = await as( 'admin' );

	await page.goto( screen( 'settings' ) );
	await expect(
		page.getByRole( 'radio', { name: /^Spaced practice/ } )
	).toBeChecked();
	await page.getByRole( 'radio', { name: /^Right or wrong/ } ).waitFor();
	const help = button( page, 'Help: New cards in each review session' );
	await help.focus();
	await page.getByRole( 'tooltip' ).waitFor();
	await shot( page, 'settings-general', { fullPage: true } );

	await expect( field( page, 'Text for “Again”' ) ).toHaveAttribute(
		'placeholder',
		'Again'
	);
	await expect( field( page, 'Text for “Got it”' ) ).toBeVisible();

	await button( page, 'Integrations' ).click();
	for ( const name of [
		'LearnDash',
		'LifterLMS',
		'Tutor LMS',
		'LearnPress',
		'PressPrimer Quiz',
	] ) {
		await page.getByText( `${ name } Not Detected` ).waitFor();
	}
	await shot( page, 'settings-integrations', { fullPage: true } );

	await button( page, 'Advanced' ).click();
	await page.getByText( 'This action cannot be undone!' ).waitFor();
	await expect(
		page.getByRole( 'switch', { name: 'Remove Data on Uninstall' } )
	).not.toBeChecked();
	await shot( page, 'settings-advanced', { fullPage: true } );
} );

test( 'an AI key is added and removed', async ( { as } ) => {
	// A refused key is a failed request, which browsers report.
	const page = await as( 'admin', { quiet: true } );
	const key = page.locator( '#pressprimer-flashcards-api-key' );

	await page.goto( screen( 'settings' ) );
	await rest( page, '/ai/key?provider=openai', { method: 'DELETE' } );
	await rest( page, '/settings', {
		method: 'POST',
		data: { ai_model_openai: '' },
	} );
	await page.goto( screen( 'decks', '&action=new' ) );
	await expect( button( page, 'Draft with AI' ) ).toBeDisabled();
	await shot( page, 'ai-no-key', { fullPage: true } );
	await page.getByRole( 'link', { name: 'Set Up AI' } ).click();
	await page.getByText( 'No API key added' ).waitFor();
	await shot( page, 'integrations-no-key', { fullPage: true } );

	await key.fill( 'sk-wrong-key' );
	await button( page, 'Save Key' ).click();
	await page.getByText( 'OpenAI does not accept this API key.' ).waitFor();
	await key.fill( 'sk-tests-0123456789abcdef' );
	await button( page, 'Save Key' ).click();
	await page.getByText( 'sk-test...cdef' ).waitFor();
	await expect( key ).toHaveValue( '' );

	await page
		.locator( '#pressprimer-flashcards-model' )
		.click( { force: true } );
	await page.locator( '.ant-select-item', { hasText: 'gpt-6-luna' } ).click();
	await page.getByRole( 'switch' ).click();
	await shot( page, 'integrations', { fullPage: true } );
	await page.getByRole( 'switch' ).click();
	await button( page, 'Save Settings' ).click();
	await page.getByText( 'Settings saved.' ).waitFor();
	expect( await rest( page, '/settings' ) ).toMatchObject( {
		ai_model_openai: 'gpt-6-luna',
	} );
	expect( await page.content() ).not.toContain( 'sk-tests-0123' );

	// A model the provider has stopped offering.
	await page.route( /ai(\/|%2F)models/, ( route ) =>
		route.fulfill( { json: [ { id: 'gpt-7', label: 'gpt-7' } ] } )
	);
	await button( page, 'Refresh' ).click();
	await page.getByText( 'Model list updated.' ).waitFor();
	await page
		.getByText( 'gpt-6-luna is no longer offered to your account.', {
			exact: false,
		} )
		.waitFor();
	await page.unroute( /ai(\/|%2F)models/ );
	await button( page, 'Refresh' ).click();
	await expect(
		page.getByText( 'is no longer offered', { exact: false } )
	).toHaveCount( 0 );
	await page.setViewportSize( { width: 390, height: 844 } );
	await noSidewaysScroll( page );
	await page.setViewportSize( { width: 1360, height: 900 } );

	await button( page, 'Remove' ).click();
	await page.locator( '.ant-popconfirm .ant-btn-primary' ).click();
	await page.getByText( 'No API key added' ).waitFor();
} );

test( 'status can be read and copied', async ( { as } ) => {
	const page = await as( 'admin', {
		permissions: [ 'clipboard-read', 'clipboard-write' ],
	} );

	await page.goto( screen( 'settings' ) );
	await button( page, 'Status' ).click();
	await page.getByRole( 'heading', { name: 'Database Tables' } ).waitFor();
	await expect( page.getByText( 'Problem', { exact: true } ) ).toHaveCount(
		0
	);
	await expect( button( page, 'Save Settings' ) ).toHaveCount( 0 );
	await shot( page, 'status', { fullPage: true } );
	await button( page, 'Copy System Status' ).click();
	await page.getByText( 'System status copied to clipboard.' ).waitFor();
	const text = await page.evaluate( () =>
		window.navigator.clipboard.readText()
	);
	expect( text ).toMatch( /^### PressPrimer Flashcards - System Status ###/ );
	expect( text ).toMatch(
		/## Database Tables\nwp_pressprimer_flashcards_decks: \d+ rows/
	);
} );

test( 'setup tour builds a real deck and page', async ( { as } ) => {
	// Quiet: the browser logs the mistyped email address as an error.
	const page = await as( 'newcomer', { quiet: true } );
	const next = button( page, 'Next' );
	const tour = page.locator( '.pressprimer-flashcards-spot' );

	await page.goto( screen( '', '&tests_reset=welcome' ) );
	await page.getByText( 'Let’s build your first flashcard deck' ).waitFor();
	await shot( page, 'tour-1-welcome' );
	await button( page, 'Let’s Go!' ).click();

	await page.getByText( 'Name your deck' ).waitFor();
	await shot( page, 'tour-2-create' );
	await expect( next ).toBeDisabled();
	await field( page, 'Title' ).fill( 'Tour deck' );
	await next.click();

	await page.getByText( 'Add a few cards' ).waitFor();
	await expect( next ).toBeDisabled();
	await field( page, 'Front of card 1' ).click();
	await page.keyboard.type( 'Bonjour' );
	await field( page, 'Back of card 1' ).click();
	await page.keyboard.type( 'Hello' );
	await expect( next ).toBeEnabled();
	// The box stays in sight and beside the fields, however long the text gets.
	const fields = page.locator( '#pressprimer-flashcards-cardlist' );
	const seen = async () => {
		const box = await tour.boundingBox();
		const list = await fields.boundingBox();

		expect( box.y ).toBeGreaterThan( 32 );
		expect( box.y + box.height ).toBeLessThanOrEqual( 900 );
		expect( box.x ).toBeGreaterThan( list.x + list.width );
		expect( box.x + box.width ).toBeLessThanOrEqual( 1360 );
	};
	await seen();
	for ( let line = 0; line < 14; line++ ) {
		await page.keyboard.press( 'Enter' );
		await page.keyboard.type( `And line ${ line }` );
	}
	await seen();
	await shot( page, 'tour-3-typing' );
	await field( page, 'Front of card 2' ).click();
	await seen();
	await button( page, 'Next' ).click( { trial: true } );
	await shot( page, 'tour-3-cards' );
	// A slow request must not overwrite the step saved after it.
	const step = ( request ) => request.postDataJSON()?.step;
	const stored = page.waitForResponse(
		( response ) =>
			response.url().includes( 'onboarding' ) &&
			step( response.request() ) === 'publish'
	);
	await page.route( /onboarding/, async ( route ) => {
		if ( step( route.request() ) === 'theme' ) {
			await new Promise( ( resolve ) => setTimeout( resolve, 1500 ) );
		}
		await route.continue();
	} );
	await next.click();

	await page.getByText( 'Pick a look' ).waitFor();
	await page.locator( 'label', { hasText: /^Riso print$/ } ).click();
	await shot( page, 'tour-4-theme' );
	await next.click();

	await page.getByText( 'Publish it' ).waitFor();
	await expect( tour ).toBeInViewport( { ratio: 1 } );
	await expect( button( page, 'Save Deck' ).first() ).toBeInViewport();
	await expect( next ).toBeDisabled();
	await page
		.locator( '#pressprimer-flashcards-details .ant-select' )
		.first()
		.click();
	await page.locator( '.ant-select-item', { hasText: 'Published' } ).click();
	await expect( next ).toBeDisabled();
	await save( page );
	await stored;
	await page.waitForTimeout( 500 );
	// The tour waits where it was after a reload.
	await page.reload();
	await page.getByText( 'Publish it' ).waitFor();
	await expect( next ).toBeEnabled();
	await shot( page, 'tour-5-publish' );
	await next.click();

	await button( page, 'Create the Page' ).click();
	const link = page.getByRole( 'link', { name: 'View the Page' } );
	await link.waitFor();
	await shot( page, 'tour-6-page' );
	// WordPress makes links blue, which can't be read on a blue button.
	await expect( link ).toHaveCSS( 'color', 'rgb(255, 255, 255)' );
	await link.hover();
	await expect( link ).toHaveCSS( 'color', 'rgb(255, 255, 255)' );
	const url = await link.getAttribute( 'href' );
	const [ opened ] = await Promise.all( [
		page.waitForEvent( 'popup' ),
		link.click(),
	] );
	await opened.close();
	await expect( button( page, 'Continue' ) ).toHaveClass( /ant-btn-primary/ );
	await shot( page, 'tour-6-back' );
	await button( page, 'Continue' ).click();

	await page.getByText( 'You’re all set!' ).waitFor();
	const email = field( page, 'Email address' );
	await expect( email ).toHaveValue( '' );
	await shot( page, 'tour-7-complete' );
	await email.fill( 'nope' );
	await button( page, 'Sign me up!' ).click();
	await page.getByText( 'Enter a valid email address.' ).waitFor();
	await email.fill( 'new@example.com' );
	await button( page, 'Sign me up!' ).click();
	await page.getByText( 'You’re in!', { exact: false } ).waitFor();
	await Promise.all( [
		page.waitForResponse( /onboarding/ ),
		button( page, 'Close Tour' ).click(),
	] );

	await page.goto( screen() );
	await page.getByText( 'Quick Actions' ).waitFor();
	await expect( page.getByRole( 'dialog' ) ).toHaveCount( 0 );
	// Signed up once, so never asked again.
	await expect( field( page, 'Email address' ) ).toHaveCount( 0 );
	await button( page, 'Watch Onboarding Tour' ).click();
	await page.getByText( 'Let’s build your first flashcard deck' ).waitFor();

	await page.goto( url );
	await button( page, 'Start review' ).click();
	await page.getByText( 'Bonjour' ).waitFor();
} );

test( 'the tour on a small screen', async ( { as } ) => {
	const page = await as( 'skipper', {
		viewport: { width: 700, height: 760 },
	} );

	await page.goto( screen( '', '&tests_reset=welcome' ) );
	await shot( page, 'tour-small-1' );
	await button( page, 'Let’s Go!' ).click();
	await field( page, 'Title' ).fill( 'Small' );
	await button( page, 'Next' ).click();
	await field( page, 'Back of card 1' ).click();
	await page.keyboard.type( 'Text' );
	await shot( page, 'tour-small-3' );

	const tour = page.locator( '.pressprimer-flashcards-spot' );
	await expect( tour ).toBeInViewport( { ratio: 1 } );
	// The box is below the field in use, not over it.
	await expect
		.poll( async () => {
			const box = await tour.boundingBox();
			const used = await field( page, 'Back of card 1' ).boundingBox();
			return box.y - used.y - used.height;
		} )
		.toBeGreaterThan( 0 );
} );

test( 'the tour can be skipped for good', async ( { as } ) => {
	const page = await as( 'skipper' );

	await page.goto( screen( '', '&tests_reset=welcome' ) );
	await Promise.all( [
		page.waitForResponse( /onboarding/ ),
		button( page, 'Skip Tour' ).click(),
	] );
	await page.goto( screen( 'decks' ) );
	await page.getByRole( 'heading', { name: 'Decks' } ).waitFor();
	await openDeck( page, seed.decks.export );
	await expect( page.getByRole( 'dialog' ) ).toHaveCount( 0 );
	expect( await rest( page, '/dashboard' ) ).toHaveProperty( 'totals' );
} );

test( 'card library: write, find, categorize and delete', async ( { as } ) => {
	const page = await as( 'admin' );
	const rows = page.locator( '#the-list tr' );
	const word = `Lonely ${ Date.now() }`;

	await page.goto( screen( 'cards', '&action=new' ) );
	await page.getByRole( 'heading', { name: 'Create New Card' } ).waitFor();
	await field( page, 'Front' ).click();
	await page.keyboard.type( word );
	await button( page, 'Save Card' ).first().click();
	await page.getByText( 'A card needs a front and a back.' ).waitFor();
	await expect( field( page, 'Back' ) ).toBeFocused();
	await page.keyboard.type( 'By itself' );
	await page.getByRole( 'combobox', { name: 'Categories' } ).focus();
	await page.keyboard.type( `${ word } group` );
	await page
		.locator( '.ant-select-item-option-active', { hasText: word } )
		.waitFor();
	await page.keyboard.press( 'Enter' );
	await page
		.locator( '.ant-select-selection-item', { hasText: word } )
		.waitFor();
	await page.keyboard.press( 'Escape' );
	await shot( page, 'card-editor', { fullPage: true } );
	await button( page, 'Save Card' ).first().click();
	await page.getByText( 'Card saved.' ).waitFor();
	await page.getByRole( 'heading', { name: 'Edit Card' } ).waitFor();

	await page.goto( screen( 'cards' ) );
	await shot( page, 'cards' );
	await page.goto( screen( 'cards', `&s=${ encodeURIComponent( word ) }` ) );
	await expect( rows ).toHaveCount( 1 );
	await expect( rows.first() ).toContainText( `${ word } group` );
	await page
		.getByRole( 'combobox', { name: 'Filter by deck' } )
		.selectOption( '-1' );
	await button( page, 'Filter' ).click();
	await expect( rows.first() ).toContainText( word );

	// A click before the script has loaded still asks first.
	const list = page.url();
	await page.goto(
		await page.evaluate(
			() => document.querySelector( '[data-delete-card]' ).href
		)
	);
	await page.getByRole( 'heading', { name: 'Delete 1 card?' } ).waitFor();
	await page.goto( list );
	await expect( rows.first() ).toContainText( word );

	await rows.first().hover();
	await rows
		.first()
		.getByRole( 'link', { name: 'Delete', exact: true } )
		.click();
	await page
		.getByText( 'This removes them from every deck', { exact: false } )
		.waitFor();
	await page
		.getByRole( 'dialog' )
		.getByRole( 'button', { name: 'Delete' } )
		.click();
	await page.getByText( '1 card deleted.' ).waitFor();
} );

test( 'categories: add, use, change and delete', async ( { as } ) => {
	const page = await as( 'admin' );
	const rows = page.locator( '#the-list tr' );
	const name = `Group ${ Date.now() }`;

	await page.goto( screen( 'categories' ) );
	await field( page, 'Name' ).fill( name );
	await button( page, 'Add New Category' ).click();
	await page.getByText( 'Category added.' ).waitFor();
	await field( page, 'Name' ).fill( `${ name } child` );
	await page
		.getByRole( 'combobox', { name: 'Parent Category' } )
		.selectOption( { label: name } );
	await button( page, 'Add New Category' ).click();
	await page.getByText( 'Category added.' ).waitFor();
	await shot( page, 'categories', { fullPage: true } );

	// The same name again is refused, and what was typed stays.
	await field( page, 'Name' ).fill( name );
	await button( page, 'Add New Category' ).click();
	await page.locator( '.notice-error' ).waitFor();
	await expect( field( page, 'Name' ) ).toHaveValue( name );

	await newDeck( page, name, [ { front: name, back: 'b' } ] );
	await page.goto( screen( 'cards', `&s=${ encodeURIComponent( name ) }` ) );
	await page.getByRole( 'checkbox', { name: `Select ${ name }` } ).check();
	await page
		.locator( '#bulk-action-selector-top' )
		.selectOption( { label: `${ name } > ${ name } child` } );
	await button( page, 'Apply' ).first().click();
	await page.getByText( '1 card added to the category.' ).waitFor();

	await page.goto(
		screen( 'categories', `&s=${ encodeURIComponent( name ) }` )
	);
	await expect( rows ).toHaveCount( 2 );
	await expect( rows.last() ).toContainText( '1' );
	page.once( 'dialog', ( dialog ) => dialog.accept() );
	await rows.first().hover();
	await rows
		.first()
		.getByRole( 'link', { name: 'Delete', exact: true } )
		.click();
	await page.getByText( '1 category deleted.', { exact: false } ).waitFor();

	await page.goto( screen( 'tags' ) );
	await page.getByRole( 'heading', { name: 'Tags', exact: true } ).waitFor();
	await page.setViewportSize( { width: 390, height: 844 } );
	await noSidewaysScroll( page );
} );

test( 'reports by tag', async ( { as } ) => {
	const page = await as( 'reporter' );

	await page.goto( screen( 'reports' ) );
	await page.locator( 'label', { hasText: /^Tags$/ } ).click();
	const row = page.locator( 'tr.ant-table-row', { hasText: 'organelles' } );
	// One card, studied by two people who both mastered it.
	await expect( row ).toContainText( /organelles.*1.*2.*100%.*1/ );
	await button( page, 'Expand row' ).first().click();
	await expect( page.locator( '.ant-table-expanded-row' ) ).toContainText(
		'What does a mitochondrion do?'
	);
	await shot( page, 'reports-tags', { fullPage: true } );
} );

test( 'AI can come from WordPress instead of a key', async ( { as } ) => {
	const page = await as( 'admin' );
	const choose = async () => {
		await page.goto( screen( 'settings', '&tab=integrations' ) );
		await page.getByText( 'WordPress Connectors', { exact: true } ).click();
	};

	// Not saved, because the tests share one site.
	await choose();
	await page
		.getByText( 'No AI provider is connected to WordPress' )
		.waitFor();
	await expect(
		page.locator( '#pressprimer-flashcards-api-key' )
	).toHaveCount( 0 );
	await expect(
		page.getByRole( 'link', { name: 'Open Settings > Connectors' } )
	).toHaveAttribute( 'href', /options-connectors\.php$/ );
	await shot( page, 'integrations-connector', { fullPage: true } );

	await page.route(
		/pressprimer-flashcards(\/|%2F)v1(\/|%2F)ai(&|\?|$)/,
		async ( route ) => {
			const response = await route.fetch();
			const state = await response.json();
			state.providers.find(
				( { id } ) => id === 'wordpress'
			).connected = true;
			await route.fulfill( { response, json: state } );
		}
	);
	await choose();
	await page
		.getByText( 'An AI provider is connected to WordPress' )
		.waitFor();
} );

test( 'changes need a nonce', async ( { as } ) => {
	const page = await as( 'admin', { quiet: true } );
	const id = await newDeck( page, 'Keep this deck', 1 );

	for ( const [ name, query ] of [
		[ 'decks', `&action=delete&deck=${ id }&confirmed=1` ],
		[ 'decks', `&action=duplicate&deck=${ id }` ],
		[ 'cards', '&action=delete&card=1&confirmed=1' ],
		[ 'categories', '&action=delete&term=1' ],
		[ 'tags', '&action=delete&term=1&_wpnonce=wrong' ],
	] ) {
		const response = await page.goto( screen( name, query ) );
		expect( response.status(), name + query ).toBe( 403 );
	}

	await openDeck( page, id );
} );

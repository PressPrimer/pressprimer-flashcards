import fs from 'fs';
import {
	button,
	expect,
	field,
	noSidewaysScroll,
	openDeck,
	rest,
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
	await search( page, 'Cell biology basics' );
	await rows.first().hover();
	const download = page.waitForEvent( 'download' );
	await button( page, 'Export CSV' ).click();
	const file = await download;
	expect( file.suggestedFilename() ).toBe( 'cell-biology-basics.csv' );
	expect( fs.readFileSync( await file.path(), 'utf8' ) ).toMatch(
		/^\ufefffront,back,tags\r\n"What does/
	);

	await rows.first().hover();
	await rows.first().getByRole( 'link', { name: 'Duplicate' } ).click();
	await page.getByText( '1 deck duplicated.', { exact: false } ).waitFor();
	const copy = page.getByRole( 'link', {
		name: 'Cell biology basics (Copy)',
	} );
	await copy.click();
	await field( page, 'Deck title' ).waitFor();
	await expect( field( page, 'Back of card 3' ) ).toContainText(
		'Telophase'
	);
} );

test( 'deck list: delete one deck, then several', async ( { as } ) => {
	const page = await as( 'admin' );
	const rows = page.locator( '#the-list tr' );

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
	await page.getByText( '1 deck deleted.' ).waitFor();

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
	await page.getByText( '2 decks deleted.' ).waitFor();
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
	).toHaveText( 'OsmosisReported deck, forgotten 5 times' );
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

	await page.goto( screen() );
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
	await page.reload();
	await page.getByText( 'Osmosis' ).waitFor();
	await expect( field( page, 'Email address' ) ).toHaveCount( 0 );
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
	await count.fill( '7' );
	await page.locator( 'label', { hasText: /^Midnight$/ } ).click();
	await shot( page, 'settings', { fullPage: true } );
	await button( page, 'Save Settings' ).click();
	await page.getByText( 'Settings saved.' ).waitFor();
	await page.reload();
	await expect( count ).toHaveValue( '7' );
	await expect(
		page.getByRole( 'radio', { name: 'Midnight' } )
	).toBeChecked();

	await button( page, 'Advanced' ).click();
	await page.getByRole( 'switch' ).click();
	await page
		.getByText( 'Deleting the plugin will remove', { exact: false } )
		.waitFor();
	await shot( page, 'settings-advanced' );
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

	await page.goto( screen() );
	await page.getByText( 'Let’s build your first deck' ).waitFor();
	await shot( page, 'tour-1-welcome' );
	await button( page, 'Let’s Go!' ).click();

	await page.getByText( 'Name your deck' ).waitFor();
	await shot( page, 'tour-2-create' );
	await field( page, 'What is this deck about?' ).fill( 'Tour deck' );
	await button( page, 'Create Deck' ).click();

	await page.getByText( 'Add a few cards' ).waitFor();
	await expect( next ).toBeDisabled();
	await field( page, 'Front of card 1' ).click();
	await page.keyboard.type( 'Bonjour' );
	await page.keyboard.press( 'Enter' );
	await page.keyboard.type( 'Hello' );
	await page.keyboard.press( 'Enter' );
	await expect( next ).toBeEnabled();
	// The tour must not cover the next card.
	await field( page, 'Front of card 2' ).click();
	await shot( page, 'tour-3-cards' );
	await next.click();

	await page.getByText( 'Pick a look' ).waitFor();
	await page.locator( 'label', { hasText: /^Riso print$/ } ).click();
	await shot( page, 'tour-4-theme' );
	// The tour waits where it was after a reload.
	await field( page, 'Deck title' ).waitFor();
	await page.waitForTimeout( 1200 );
	await page.reload();
	await page.getByText( 'Pick a look' ).waitFor();
	await expect( next ).toBeEnabled();
	await next.click();

	await page.getByText( 'Publish it' ).waitFor();
	await expect( next ).toBeDisabled();
	await page
		.locator( '#pressprimer-flashcards-details .ant-select' )
		.first()
		.click();
	await page.locator( '.ant-select-item', { hasText: 'Published' } ).click();
	await expect( next ).toBeEnabled();
	await shot( page, 'tour-5-publish' );
	await next.click();

	await button( page, 'Create the Page' ).click();
	const link = page.getByRole( 'link', { name: 'View the Page' } );
	await link.waitFor();
	await shot( page, 'tour-6-page' );
	const url = await link.getAttribute( 'href' );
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
	await page.getByText( 'Let’s build your first deck' ).waitFor();

	await page.goto( url );
	await button( page, 'Start review' ).click();
	await page.getByText( 'Bonjour' ).waitFor();
} );

test( 'the tour can be skipped for good', async ( { as } ) => {
	const page = await as( 'skipper' );

	await page.goto( screen() );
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

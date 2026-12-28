/**
 * Copying question banks: tests/bin/site.sh with pressprimer-quiz. The usual
 * browser tests have no Quiz and skip these.
 */
import {
	button,
	expect,
	field,
	noSidewaysScroll,
	openDeck,
	rest,
	save,
	screen,
	seed,
	shot,
	test,
} from './helpers';

test.skip( ! seed.quiz, 'needs PressPrimer Quiz' );

const choose = async ( page, name ) => {
	const dialog = page.getByRole( 'dialog', { name: 'Add from Quiz Bank' } );

	await button( page, 'Add from Quiz Bank' ).click();
	await dialog.getByRole( 'combobox' ).click();
	await page.locator( '.ant-select-item-option', { hasText: name } ).click();
	return dialog;
};

test( 'a bank becomes a deck', async ( { as } ) => {
	const page = await as( 'admin' );

	await page.goto( screen( 'decks', '&action=new' ) );
	const dialog = await choose( page, 'Cell questions' );
	await dialog.getByText( 'Red blood cells' ).waitFor();
	await dialog.getByLabel( 'Show the answer choices on the front' ).check();
	await dialog.getByText( 'Centriole' ).waitFor();
	await dialog.getByLabel( 'Show the answer choices on the front' ).uncheck();
	await expect( dialog.getByText( 'Centriole' ) ).toHaveCount( 0 );
	await shot( page, 'quiz-bank' );
	await dialog.getByRole( 'checkbox', { name: /Which of these/ } ).uncheck();
	await dialog.getByRole( 'button', { name: 'Add 2 cards' } ).click();

	await expect( field( page, 'Title' ) ).toHaveValue( 'Cell questions' );
	await save( page );
	const id = Number( new URL( page.url() ).searchParams.get( 'deck' ) );
	const { cards } = await rest( page, `/decks/${ id }` );
	expect( cards.map( ( { back } ) => back ) ).toEqual( [
		'Mitochondrion',
		'True',
	] );
	const { categories } = await rest( page, '/terms' );
	expect(
		categories.find(
			( { id: term } ) => term === cards[ 0 ].categories[ 0 ]
		).name
	).toBe( 'Cells' );
	expect( cards[ 0 ].explanation ).toContain( 'by respiration' );

	// The cards already in the deck are not selected the second time.
	await openDeck( page, id );
	const again = await choose( page, 'Cell questions' );
	await again.getByRole( 'button', { name: 'Add 1 card' } ).waitFor();
} );

test( 'a long bank is added whole, on a phone', async ( { as } ) => {
	const page = await as( 'admin', {
		viewport: { width: 390, height: 780 },
	} );

	await page.goto( screen( 'decks', '&action=new' ) );
	const dialog = await choose( page, 'Many questions' );
	await dialog.getByText( 'And 20 more cards' ).waitFor();
	await noSidewaysScroll( page );
	await shot( page, 'quiz-bank-phone' );
	await dialog.getByRole( 'button', { name: 'Add 120 cards' } ).click();
	await expect( dialog ).toHaveCount( 0 );
} );

test( 'only for people who can use Quiz', async ( { as } ) => {
	const page = await as( 'reporter' );

	await page.goto( screen( 'decks', '&action=new' ) );
	await field( page, 'Title' ).waitFor();
	await expect( button( page, 'Add from Quiz Bank' ) ).toHaveCount( 0 );
} );

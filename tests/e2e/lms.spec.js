/**
 * Decks in lessons, with a real LMS plugin: tests/bin/site.sh with PLUGIN.
 * The usual browser tests have no LMS and skip these.
 */
import { button, expect, rest, screen, seed, shot, test } from './helpers';

const { name, course, lessons } = seed.lms || {};
const COMPLETE = {
	'sfwd-lms': '.learndash_mark_complete_button:not([disabled])',
	lifterlms: '#llms_mark_complete',
	tutor: '[name=complete_lesson_btn]:not([disabled])',
	learnpress: '.lp-btn-complete-item',
}[ name ];

test.skip( ! seed.lms, 'needs an LMS plugin' );
// The scripts of the LMS plugins log errors of their own without the network.
const quiet = { quiet: true };

const player = ( page ) => page.locator( '.pressprimer-flashcards-player' );
const visit = async ( page, lesson ) => {
	await page.goto( lessons[ lesson ].url );
	await button( page, 'Start review' ).waitFor();
	expect( ( await player( page ).boundingBox() ).width ).toBeGreaterThan(
		500
	);
	// The lesson's own content must not end up inside the player.
	expect(
		await player( page ).evaluate( ( host ) =>
			[ ...host.children ].map( ( { tagName } ) => tagName ).join()
		)
	).toBe( 'P' );
};
const answer = async ( page ) => {
	await button( page, 'Show answer' ).click();
	await Promise.all( [
		page.waitForResponse( /rating/ ),
		page.keyboard.press( '3' ),
	] );
	await page.waitForTimeout( 450 );
};

test( 'a review completes a lesson', async ( { as } ) => {
	const page = await as( 'learner', quiet );

	await visit( page, 'session' );
	await expect( player( page ) ).toHaveCount( 1 );
	if ( name === 'sfwd-lms' ) {
		expect(
			( await page.locator( '.learndash-wrapper--modern' ).count() ) > 0
		).toBe( process.env.LAYOUT === 'modern' );
	}
	await page
		.getByText( 'Finish a review to complete this lesson.' )
		.waitFor();
	await expect( page.locator( COMPLETE ) ).toHaveCount( 0 );
	await shot( page, `lms-${ name }-start` );

	await button( page, 'Start review' ).click();
	await answer( page );
	await answer( page );
	await page.getByText( 'Lesson complete' ).waitFor();
	await shot( page, `lms-${ name }-finish` );

	await Promise.all( [
		page.waitForEvent( 'load' ),
		button( page, 'Continue' ).click(),
	] );
	await page.getByText( 'Lesson complete' ).first().waitFor();
	await expect( player( page ) ).toHaveCount( 1 );
	await shot( page, `lms-${ name }-after`, { fullPage: true } );
} );

test( 'every card completes a lesson', async ( { as } ) => {
	const page = await as( 'learner', quiet );

	await visit( page, 'all' );
	await page
		.getByText( 'Rate 2 more cards to complete this lesson.' )
		.waitFor();
	await button( page, 'Start review' ).click();
	await answer( page );
	await page.reload();
	await page
		.getByText( 'Rate 1 more card to complete this lesson.' )
		.waitFor();
	await page
		.getByRole( 'button', { name: /review/ } )
		.first()
		.click();
	await answer( page );
	await page.getByText( 'Lesson complete' ).waitFor();
} );

test( 'decks without ratings complete a lesson', async ( { as } ) => {
	const page = await as( 'learner', quiet );
	const open = async ( mode ) => {
		await page.goto( lessons[ mode ].url );
		await page
			.getByText( 'Go through all the cards to complete this lesson.' )
			.waitFor();
		await expect( page.locator( COMPLETE ) ).toHaveCount( 0 );
		await button( page, 'Start' ).click();
	};

	await open( 'cards' );
	await button( page, 'Next' ).click();
	await page.waitForTimeout( 450 );
	await button( page, 'Finish' ).click();
	await page.getByText( 'Lesson complete' ).waitFor();

	await open( 'check' );
	for ( const label of [ 'Missed it', 'Got it' ] ) {
		await button( page, 'Show answer' ).click();
		await button( page, label ).click();
		await page.waitForTimeout( 450 );
	}
	await page.getByText( 'Lesson complete' ).waitFor();
} );

test( 'the lesson’s own button waits for the deck', async ( { as } ) => {
	const page = await as( 'drafter', quiet );

	// Someone who is not in the course sees no deck.
	await page.goto( lessons.session.url );
	await expect( player( page ) ).toHaveCount( 0 );

	// Without a deck it is there, so the other tests look for the right one.
	const learner = await as( 'learner', quiet );
	await learner.goto( lessons.plain.url );
	await expect( learner.locator( COMPLETE ).first() ).toBeVisible();

	if ( name === 'learnpress' ) {
		await visit( learner, 'blocked' );
		const status = await learner.evaluate(
			async ( [ id, inCourse, nonce ] ) =>
				(
					await window.fetch( '/', {
						method: 'POST',
						body: new URLSearchParams( {
							'lp-load-ajax': 'user_complete_lesson',
							lesson_id: id,
							course_id: inCourse,
							nonce,
						} ),
					} )
				).status,
			[
				lessons.blocked.id,
				course,
				// The nonce that LearnPress's own button sends.
				await learner.evaluate( () => window.lpData.nonce ),
			]
		);
		expect( status ).toBe( 403 );
	}
} );

test( 'a teacher adds a deck to a lesson', async ( { as } ) => {
	const page = await as( 'admin', quiet );
	const id = lessons.empty.id;

	if ( name === 'tutor' ) {
		await page.goto(
			`/wp-admin/admin.php?page=create-course&course_id=${ course }#/curriculum`
		);
		await page.getByText( 'Topic', { exact: true } ).first().waitFor();
		if ( ! ( await page.getByText( 'Lesson empty' ).count() ) ) {
			await page.getByText( 'Topic', { exact: true } ).first().click();
		}
		await page.getByText( 'Lesson empty' ).first().click();
	} else {
		await page.goto( `/wp-admin/post.php?post=${ id }&action=edit` );
		const welcome = page.getByRole( 'button', { name: 'Close' } ).first();
		await page.waitForTimeout( 1500 );
		if ( await page.locator( '.edit-post-welcome-guide' ).count() ) {
			await welcome.click();
		}
	}

	// Tutor's box saves every change; a slow first save must not win.
	let saves = 0;
	await page.route(
		/flashcards(\/|%2F)v1(\/|%2F)lessons/,
		async ( route ) => {
			if ( route.request().method() !== 'GET' && ! saves++ ) {
				await new Promise( ( done ) => setTimeout( done, 800 ) );
			}
			await route.continue();
		}
	);

	const deck = page.getByRole( 'combobox', { name: 'Deck', exact: true } );
	await deck.waitFor( { state: 'attached' } );
	await deck.scrollIntoViewIfNeeded();
	await deck.click();
	await deck.fill( 'Deck emp' );
	await page.getByRole( 'option', { name: 'Deck empty' } ).click();
	await page
		.getByLabel( 'To complete the lesson' )
		.selectOption( { label: 'Study every card at least once' } );
	await shot( page, `lms-${ name }-editor` );

	if ( name === 'tutor' ) {
		await page.getByText( 'Saved.', { exact: true } ).waitFor();
	} else if ( await page.locator( '#publish' ).count() ) {
		await Promise.all( [
			page.waitForEvent( 'load' ),
			page.locator( '#publish' ).click(),
		] );
	} else {
		await Promise.all( [
			page.waitForResponse( /meta-box-loader/ ),
			page
				.getByRole( 'button', { name: /^(Save|Update)$/ } )
				.first()
				.click(),
		] );
	}

	await page.goto( screen( 'reports' ) );
	expect( await rest( page, `/lessons/${ id }` ) ).toMatchObject( {
		title: 'Deck empty',
		completion: 'all',
	} );
} );

import { cardsToCsv, linesToCards, parseCsv, rowsToCards } from './csv';
import { cleanHtml, fromImport, isBlank, toExport, toPlain } from './text';

describe( 'cleanHtml', () => {
	it( 'keeps formatting and removes everything else', () => {
		expect(
			cleanHtml(
				'<div style="color:red"><b onclick="x()">Hi</b><script>x</script><span class="z"> there</span></div>'
			)
		).toBe( '<p><b>Hi</b> there</p>' );
		expect( cleanHtml( '<a href="javascript:x()" class="y">a</a>' ) ).toBe(
			'<a>a</a>'
		);
		expect(
			cleanHtml( '<img src="https://a.test/x.png" onerror="x()">' )
		).toBe( '<img src="https://a.test/x.png">' );
	} );

	it( 'keeps colors, and drops them from pasted text', () => {
		const html =
			'<span style="color: red; position: fixed">a</span><p style="text-align: center">b</p>';
		expect( cleanHtml( html ) ).toBe(
			'<span style="color: red">a</span><p style="text-align: center">b</p>'
		);
		expect( cleanHtml( html, false ) ).toBe( 'a<p>b</p>' );
	} );

	it( 'turns the fixed spaces browsers add back into normal ones', () => {
		expect( cleanHtml( 'a&nbsp;<b>b</b>&nbsp;c' ) ).toBe( 'a <b>b</b> c' );
		expect( cleanHtml( 'Qui&nbsp;?' ) ).toBe( 'Qui&nbsp;?' );
	} );

	it( 'knows an empty side', () => {
		expect( cleanHtml( '<p><br></p>&nbsp;' ) ).toBe( '' );
		expect( isBlank( '<img src="x">' ) ).toBe( false );
	} );

	it( 'reads words from HTML', () => {
		expect( toPlain( '<p>a</p><ul><li>b</li></ul>' ) ).toBe( 'a\nb' );
	} );
} );

describe( 'CSV', () => {
	it( 'reads quotes, new lines and doubled quotes', () => {
		expect( parseCsv( 'a,"b, ""c""\nd"\r\n\r\ne,f' ) ).toEqual( [
			[ 'a', 'b, "c"\nd' ],
			[ 'e', 'f' ],
		] );
	} );

	it( 'finds semicolons and tabs', () => {
		expect( parseCsv( 'a;b,c' )[ 0 ] ).toHaveLength( 2 );
		expect( parseCsv( 'a;x\nb;y' )[ 1 ] ).toEqual( [ 'b', 'y' ] );
		expect( parseCsv( 'a\tb, c, d'.replace( /, /g, ' ' ) )[ 0 ][ 1 ] ).toBe(
			'b c d'
		);
	} );

	it( 'uses a header in any order and skips incomplete rows', () => {
		const { cards, skipped } = rowsToCards(
			parseCsv(
				'\ufeffAnswer,Question,Tags\nParis,France,"eu, city"\n,Peru,'
			)
		);
		expect( cards ).toEqual( [
			{
				front: 'France',
				back: 'Paris',
				explanation: '',
				categories: [],
				tags: [ 'eu', 'city' ],
			},
		] );
		expect( skipped ).toBe( 1 );
	} );

	it( 'gives back the same cards after export and import', () => {
		const cards = [
			{
				categories: [ 'Math > Algebra', 'Exams' ],
				explanation: 'Because <b>so</b>',
				front: 'a &lt; b &amp; c',
				back: 'line<br>two',
				tags: [ 'x', 'y' ],
			},
			{ front: '<b>bold</b>, "quoted"', back: '=SUM(1)', tags: [] },
			{ front: '-5', back: 'use &lt;b&gt; tags', tags: [] },
			{ front: 'AT&amp;amp;T', back: '日本 é', tags: [] },
		].map( ( card ) => ( { explanation: '', categories: [], ...card } ) );
		expect( rowsToCards( parseCsv( cardsToCsv( cards ) ) ).cards ).toEqual(
			cards
		);
		expect( cardsToCsv( cards ) ).toContain( `"'=SUM(1)"` );
		expect(
			cardsToCsv(
				[ { ...cards[ 1 ], categories: [ 7 ] } ],
				[ { id: 7, path: 'Math > Algebra' } ]
			)
		).toContain( '"Math > Algebra"' );
	} );
} );

describe( 'pasted lists', () => {
	it( 'finds the separator most lines use', () => {
		const list = linesToCards(
			'well-being - health\nParis - France, city\n\noops'
		);
		expect( list.separator ).toBe( ' - ' );
		expect( list.cards.map( ( { front } ) => front ) ).toEqual( [
			'well-being',
			'Paris',
		] );
		expect( list.skipped ).toBe( 1 );
	} );

	it( 'splits at the first separator only', () => {
		expect( linesToCards( 'E = mc = 2', '=' ).cards[ 0 ].back ).toBe(
			'mc = 2'
		);
	} );

	it( 'treats typed text as text', () => {
		expect( fromImport( 'x < 3 & y > 2' ) ).toBe(
			'x &lt; 3 &amp; y &gt; 2'
		);
		expect( toExport( 'x &lt; 3' ) ).toBe( 'x < 3' );
	} );
} );

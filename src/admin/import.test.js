import { TextDecoder, TextEncoder } from 'util';
import { cardsToCsv, linesToCards, parseCsv, rowsToCards } from './csv';
import { deckToJson, deckToXml, readCards } from './files';
import { cleanHtml, fromImport, isBlank, toExport, toPlain } from './text';

// Browsers have it; the test environment doesn't.
global.TextDecoder = TextDecoder;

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

describe( 'JSON and XML', () => {
	const deck = {
		title: 'Maths & "more"',
		description: 'One\nTwo',
		theme: 'riso',
		accent: '#0a7d5a',
		study_mode: 'check',
		shuffle: true,
		swap_sides: false,
		button_labels: {
			missed: 'Not <yet>',
			got: '',
			again: '',
			hard: '',
			good: '',
			easy: '',
		},
	};
	const cards = [
		{
			front: '<b>a</b> &lt; b',
			back: ']]&gt; é\\( x \\)',
			explanation: '<ul><li>1</li></ul>',
			categories: [ 'Math > Algebra' ],
			tags: [ 'x, y', 'z' ],
		},
		{ front: '1', back: '2', explanation: '', categories: [], tags: [] },
	];
	const saved = {
		...deck,
		id: 9,
		cards: [ { ...cards[ 0 ], categories: [ 7 ], id: 3 }, cards[ 1 ] ],
	};
	const terms = [ { id: 7, path: 'Math > Algebra' } ];
	const read = ( text ) =>
		readCards( Uint8Array.from( new TextEncoder().encode( text ) ) );

	it( 'keep the whole deck', () => {
		for ( const write of [ deckToJson, deckToXml ] ) {
			expect( read( write( saved, terms ) ) ).toEqual( {
				cards,
				skipped: 0,
				deck,
			} );
		}
	} );

	it( 'are cleaned when they are read', () => {
		expect(
			read(
				JSON.stringify( {
					deck: { title: 5, theme: 'x', accent: 'red' },
					cards: [
						{ front: '<script>x</script>a', back: 1, tags: 'no' },
						{ front: 'only' },
						null,
					],
				} )
			)
		).toEqual( {
			cards: [
				{
					front: 'a',
					back: '1',
					explanation: '',
					categories: [],
					tags: [],
				},
			],
			skipped: 2,
			deck: {
				title: '5',
				description: '',
				theme: '',
				accent: '',
				study_mode: '',
				shuffle: false,
				swap_sides: false,
				button_labels: {
					missed: '',
					got: '',
					again: '',
					hard: '',
					good: '',
					easy: '',
				},
			},
		} );
	} );

	it( 'that are damaged have no cards', () => {
		expect( read( '{"cards":[' ).cards ).toEqual( [] );
		expect( read( '<pressprimer-flashcards><cards>' ).cards ).toEqual( [] );
		expect( read( 'front,back\na,b' ).cards ).toHaveLength( 1 );
	} );
} );

describe( 'text files from Anki', () => {
	const read = ( text ) =>
		readCards( new TextEncoder().encode( text ).buffer );

	it( 'follow the settings at their start', () => {
		expect(
			read(
				'#separator:tab\n#html:true\n#guid column:1\n#deck column:2\n#tags column:5\nabc\tBiology\t<b>Osmosis</b> [sound:o.mp3]\t"Water, moving"\tcells week::1\nabd\tBiology\tFront<img src="cell.jpg">\tBack\t\nabe\tBiology\tOnly a front\t\t\n'
			)
		).toEqual( {
			cards: [
				{
					front: '<b>Osmosis</b>',
					back: 'Water, moving',
					explanation: '',
					categories: [],
					tags: [ 'cells', 'week::1' ],
				},
				{
					front: 'Front',
					back: 'Back',
					explanation: '',
					categories: [],
					tags: [],
				},
			],
			skipped: 1,
		} );
	} );

	it( 'are not mistaken for other lists', () => {
		expect( read( '#1,first\n#2,second' ).cards ).toHaveLength( 2 );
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

	it( 'reads terms and definitions copied from Quizlet', () => {
		expect(
			linesToCards(
				'le chat\tthe cat\nle chien - m.\tthe dog, dogs'
			).cards.map( ( { front, back } ) => [ front, back ] )
		).toEqual( [
			[ 'le chat', 'the cat' ],
			[ 'le chien - m.', 'the dog, dogs' ],
		] );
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

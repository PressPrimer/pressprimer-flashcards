import cases from '../../tests/fixtures/scheduler.json';
import { AGAIN, HARD, GOOD, EASY, initialState, rate } from './scheduler';

describe( 'scheduler', () => {
	it( 'matches every shared fixture case', () => {
		expect( cases.length ).toBeGreaterThan( 100 );
		cases.forEach( ( { state, rating, expected } ) =>
			expect( rate( state, rating ) ).toEqual( expected )
		);
	} );

	it( 'gives each button a longer wait than the last on a new card', () => {
		const waits = [ AGAIN, HARD, GOOD, EASY ].map(
			( rating ) => rate( initialState(), rating ).interval_days
		);
		expect( waits ).toEqual( [ 0, 1, 2, 4 ] );
	} );
} );

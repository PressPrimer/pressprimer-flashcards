<?php
/**
 * Scheduler tests. src/shared/scheduler.test.js runs the same fixture.
 *
 * @package PressPrimer_Flashcards
 * @subpackage Tests
 * @since 1.0.0
 */

use PHPUnit\Framework\TestCase;

class Test_Scheduler extends TestCase {

	public function test_matches_every_shared_fixture_case() {
		$cases = json_decode( file_get_contents( dirname( __DIR__ ) . '/fixtures/scheduler.json' ), true );
		$this->assertGreaterThan( 100, count( $cases ) );

		foreach ( $cases as $case ) {
			$this->assertEquals( $case['expected'], PressPrimer_Flashcards_Scheduler::rate( $case['state'], $case['rating'] ), json_encode( $case ) );
		}
	}

	public function test_add_days_crosses_months_and_daylight_saving() {
		$this->assertSame( '2027-03-01', PressPrimer_Flashcards_Scheduler::add_days( '2027-02-28', 1 ) );
		$this->assertSame( '2027-03-15', PressPrimer_Flashcards_Scheduler::add_days( '2027-03-13', 2 ) );
		$this->assertSame( '2026-12-31', PressPrimer_Flashcards_Scheduler::add_days( '2027-01-01', -1 ) );
	}
}

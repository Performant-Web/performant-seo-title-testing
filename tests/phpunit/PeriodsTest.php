<?php
/**
 * Pacific days, baseline and test periods, the "too recently" and deletion rules (SPEC §8, F2, F4, §9).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests;

use Performant\SeoTitleTesting\Periods;
use WP_UnitTestCase;

/**
 * Covers Periods. The clock is frozen per test, so no case depends on the real date.
 */
class PeriodsTest extends WP_UnitTestCase {

	public function tear_down() {
		Periods::freeze( null );
		parent::tear_down();
	}

	public function test_baseline_is_the_n_days_before_the_start_day() {
		$this->assertSame( array( '2026-02-16', '2026-03-01' ), Periods::baseline( '2026-03-02', 14 ) );
	}

	public function test_baseline_of_28_days_has_28_calendar_days_across_daylight_saving() {
		// The spring change (2026-03-08) falls inside the baseline: still 28 whole days.
		$this->assertSame( array( '2026-02-15', '2026-03-14' ), Periods::baseline( '2026-03-15', 28 ) );
	}

	public function test_test_period_starts_the_day_after_the_crawl_day() {
		$this->assertSame(
			array( '2026-03-05', '2026-03-18' ),
			Periods::test_period( '2026-03-04 10:00:00', 14 )
		);
	}

	public function test_crawl_after_midnight_utc_is_still_the_previous_pacific_day() {
		// 06:30 UTC on 03-05 is 22:30 on 03-04 in Los Angeles, so the crawl day is 03-04.
		$this->assertSame( '2026-03-04', Periods::day( '2026-03-05 06:30:00' ) );
		$this->assertSame(
			array( '2026-03-05', '2026-03-18' ),
			Periods::test_period( '2026-03-05 06:30:00', 14 )
		);
	}

	public function test_day_is_the_pacific_calendar_day_of_a_utc_time() {
		$this->assertSame( '2026-03-04', Periods::day( '2026-03-04 10:00:00' ) );
		$this->assertSame( '2026-03-03', Periods::day( '2026-03-04 03:00:00' ) );
	}

	public function test_today_is_the_pacific_day_of_the_frozen_clock() {
		// 2026-03-20 08:00 UTC is 01:00 on 03-20 in Los Angeles (PDT from 03-08).
		Periods::freeze( gmmktime( 8, 0, 0, 3, 20, 2026 ) );
		$this->assertSame( '2026-03-20', Periods::today() );
		$this->assertSame( '2026-03-20 08:00:00', Periods::now()->format( 'Y-m-d H:i:s' ) );
	}

	public function test_parse_crawl_time_reads_rfc3339_with_any_fraction() {
		$this->assertSame( '2026-03-04 10:00:00', Periods::parse_crawl_time( '2026-03-04T10:00:00Z' ) );
		$this->assertSame( '2026-03-04 10:00:00', Periods::parse_crawl_time( '2026-03-04T10:00:00.123Z' ) );
		$this->assertSame( '2026-03-04 10:00:00', Periods::parse_crawl_time( '2026-03-04T10:00:00.123456789Z' ) );
	}

	public function test_parse_crawl_time_returns_null_when_unparseable() {
		$this->assertNull( Periods::parse_crawl_time( 'yesterday' ) );
		$this->assertNull( Periods::parse_crawl_time( '2026-02-30T10:00:00Z' ) );
		$this->assertNull( Periods::parse_crawl_time( '' ) );
	}

	public function test_too_soon_and_earliest_start_after_a_restore() {
		// Restored on 2026-03-20 (Pacific): a new 14-day test can start on 2026-04-04.
		$restored = '2026-03-20 12:00:00';

		Periods::freeze( gmmktime( 12, 0, 0, 4, 3, 2026 ) );
		$this->assertTrue( Periods::too_soon( $restored, 14 ) );

		Periods::freeze( gmmktime( 12, 0, 0, 4, 4, 2026 ) );
		$this->assertFalse( Periods::too_soon( $restored, 14 ) );

		$this->assertSame( '2026-04-04', Periods::earliest_start( $restored, 14 ) );
	}

	public function test_no_earlier_change_is_never_too_soon() {
		Periods::freeze( gmmktime( 12, 0, 0, 4, 3, 2026 ) );
		$this->assertFalse( Periods::too_soon( null, 14 ) );
	}

	public function test_deletable_only_after_28_days() {
		Periods::freeze( gmmktime( 12, 0, 0, 4, 17, 2026 ) );
		$this->assertFalse( Periods::deletable( '2026-03-20 12:00:00' ) );

		Periods::freeze( gmmktime( 12, 0, 0, 4, 18, 2026 ) );
		$this->assertTrue( Periods::deletable( '2026-03-20 12:00:00' ) );
	}

	public function test_a_length_other_than_14_or_28_is_refused() {
		$this->expectException( \InvalidArgumentException::class );
		Periods::baseline( '2026-03-02', 7 );
	}

	public function test_test_period_of_28_days_across_autumn_daylight_saving() {
		// The autumn change is 2026-11-01: the 28-day test period is still 28 calendar days.
		$this->assertSame(
			array( '2026-10-20', '2026-11-16' ),
			Periods::test_period( '2026-10-19 12:00:00', 28 )
		);
	}
}

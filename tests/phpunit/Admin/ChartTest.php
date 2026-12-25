<?php
/**
 * The chart's day-by-day series (SPEC §8 F11).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Admin;

use Performant\SeoTitleTesting\Admin\Chart;
use WP_UnitTestCase;

/**
 * Covers Admin\Chart.
 */
class ChartTest extends WP_UnitTestCase {

	private const TEST = array(
		'baseline_start' => '2026-02-16',
		'baseline_end'   => '2026-03-01',
		'test_start'     => '2026-03-05',
		'test_end'       => '2026-03-18',
	);

	public function test_one_entry_per_day_and_the_days_between_are_not_counted() {
		$series = Chart::series( self::TEST, array(), array() );
		$dates  = array_column( $series['days'], 'date' );
		$this->assertCount( 31, $dates );
		$this->assertSame( '2026-02-16', $dates[0] );
		$this->assertSame( '2026-03-18', $dates[30] );
		$sorted = $dates;
		sort( $sorted );
		$this->assertSame( $sorted, $dates );
		$grey = array();
		foreach ( $series['days'] as $day ) {
			if ( ! $day['counted'] ) {
				$grey[] = $day['date'];
			}
		}
		$this->assertSame( array( '2026-03-02', '2026-03-03', '2026-03-04' ), $grey );
		$this->assertSame( array( '2026-02-16', '2026-03-01' ), $series['baseline'] );
		$this->assertSame( array( '2026-03-05', '2026-03-18' ), $series['test'] );
	}

	public function test_missing_days_are_zero_with_no_rate_and_the_rate_is_rounded() {
		$page   = array(
			'2026-03-02' => array(
				'clicks'      => 10,
				'impressions' => 400,
			),
			'2026-04-01' => array(
				'clicks'      => 9,
				'impressions' => 9,
			),
		);
		$rest   = array(
			'2026-03-02' => array(
				'clicks'      => 1,
				'impressions' => 3,
			),
		);
		$none   = array(
			'clicks'      => 0,
			'impressions' => 0,
			'ctr'         => null,
		);
		$series = Chart::series( self::TEST, $page, $rest );
		$days   = array_column( $series['days'], null, 'date' );
		$this->assertSame( $none, $days['2026-03-03']['page'] );
		$this->assertSame( 0.025, $days['2026-03-02']['page']['ctr'] );
		$this->assertSame( 0.3333, $days['2026-03-02']['rest']['ctr'] );
		$this->assertArrayNotHasKey( '2026-04-01', $days );
	}

	public function test_no_grey_days_when_the_periods_touch() {
		$test               = self::TEST;
		$test['test_start'] = '2026-03-02';
		foreach ( Chart::series( $test, array(), array() )['days'] as $day ) {
			$this->assertTrue( $day['counted'] );
		}
	}

	public function test_a_span_across_the_pacific_daylight_saving_change_has_every_date_once() {
		$test  = array(
			'baseline_start' => '2026-03-01',
			'baseline_end'   => '2026-03-14',
			'test_start'     => '2026-03-15',
			'test_end'       => '2026-03-28',
		);
		$dates = array_column( Chart::series( $test, array(), array() )['days'], 'date' );
		$this->assertCount( 28, $dates );
		$this->assertCount( 28, array_unique( $dates ) );
		$this->assertContains( '2026-03-08', $dates );
		$this->assertContains( '2026-03-09', $dates );
	}
}

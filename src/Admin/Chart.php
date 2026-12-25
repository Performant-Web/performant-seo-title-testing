<?php
/**
 * F11: the day-by-day series behind the chart of a finished test (SPEC §8 F11, §9).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Admin;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Turns the two date-grouped answers into one entry per day. No I/O; nothing is stored.
 */
final class Chart {

	/**
	 * The series.
	 *
	 * @param array<string, mixed>                                $test A test row.
	 * @param array<string, array{clicks: int, impressions: int}> $page The page's days, by date.
	 * @param array<string, array{clicks: int, impressions: int}> $rest The rest of the site's days, by date.
	 * @return array<string, mixed>
	 */
	public static function series( array $test, array $page, array $rest ): array {
		$baseline = array( (string) $test['baseline_start'], (string) $test['baseline_end'] );
		$period   = array( (string) $test['test_start'], (string) $test['test_end'] );
		$utc      = new DateTimeZone( 'UTC' );
		$day      = new DateTimeImmutable( $baseline[0], $utc );
		$days     = array();
		// Calendar arithmetic on dates, so a daylight-saving change never drops or repeats a day.
		$date = $baseline[0];
		while ( $date <= $period[1] ) {
			$days[] = array(
				'date'    => $date,
				'counted' => $date <= $baseline[1] || $date >= $period[0],
				'page'    => self::numbers( $page[ $date ] ?? array() ),
				'rest'    => self::numbers( $rest[ $date ] ?? array() ),
			);
			$day    = $day->modify( '+1 day' );
			$date   = $day->format( 'Y-m-d' );
		}
		return array(
			'days'     => $days,
			'baseline' => $baseline,
			'test'     => $period,
		);
	}

	/**
	 * One day's numbers; a missing day is 0 and 0, and a day with no impressions has no rate.
	 *
	 * @param array<string, mixed> $row The day's clicks and impressions, or nothing.
	 * @return array{clicks: int, impressions: int, ctr: float|null}
	 */
	private static function numbers( array $row ): array {
		$clicks      = (int) ( $row['clicks'] ?? 0 );
		$impressions = (int) ( $row['impressions'] ?? 0 );
		return array(
			'clicks'      => $clicks,
			'impressions' => $impressions,
			'ctr'         => $impressions > 0 ? round( $clicks / $impressions, 4 ) : null,
		);
	}
}

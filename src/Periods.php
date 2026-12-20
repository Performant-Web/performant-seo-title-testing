<?php
/**
 * Pacific days, the baseline and test periods, the "too recently" and deletion rules (SPEC §8, §9).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Date arithmetic only: no I/O, no hooks, no queries. Every day is a Pacific calendar day, because that is the
 * time zone of Search Console's dates. Day steps use calendar days, never 86400 seconds, so daylight saving
 * cannot make a period one hour short or long.
 */
final class Periods {

	private const PACIFIC = 'America/Los_Angeles';

	/**
	 * Test lengths the plugin offers (SPEC §8).
	 */
	private const LENGTHS = array( 14, 28 );

	/**
	 * Frozen clock as a Unix timestamp, or null for the real time. Only tests and the lab set this.
	 *
	 * @internal
	 * @var int|null
	 */
	private static ?int $frozen = null;

	/**
	 * Freeze the clock for tests and the lab. Pass null to go back to the real time.
	 *
	 * @internal
	 * @param int|null $timestamp Unix timestamp, or null.
	 */
	public static function freeze( ?int $timestamp ): void {
		self::$frozen = $timestamp;
	}

	/**
	 * The current time in UTC, or the frozen time.
	 */
	public static function now(): DateTimeImmutable {
		$utc = new DateTimeZone( 'UTC' );
		if ( null === self::$frozen ) {
			return new DateTimeImmutable( 'now', $utc );
		}
		return ( new DateTimeImmutable( '@' . self::$frozen ) )->setTimezone( $utc );
	}

	/**
	 * The Pacific day of a UTC time string (`Y-m-d H:i:s`, as stored in the table).
	 *
	 * @param string $utc UTC time.
	 * @return string Pacific day, `Y-m-d`.
	 */
	public static function day( string $utc ): string {
		$time = new DateTimeImmutable( $utc, new DateTimeZone( 'UTC' ) );
		return $time->setTimezone( new DateTimeZone( self::PACIFIC ) )->format( 'Y-m-d' );
	}

	/**
	 * Today's Pacific day.
	 */
	public static function today(): string {
		return self::day( self::now()->format( 'Y-m-d H:i:s' ) );
	}

	/**
	 * The N days ending the day before the start day.
	 *
	 * @param string $start_day Pacific day the test starts, `Y-m-d`.
	 * @param int    $n         Test length, 14 or 28.
	 * @return array{0:string,1:string} First and last day of the baseline, `Y-m-d`.
	 * @throws InvalidArgumentException When $n is not 14 or 28.
	 */
	public static function baseline( string $start_day, int $n ): array {
		self::assert_length( $n );
		return array( self::shift( $start_day, -$n ), self::shift( $start_day, -1 ) );
	}

	/**
	 * The N days starting the day after the crawl's Pacific day (F4 step 3).
	 *
	 * @param string $crawl_utc UTC time of Google's last crawl, `Y-m-d H:i:s`.
	 * @param int    $n         Test length, 14 or 28.
	 * @return array{0:string,1:string} First and last day of the test period, `Y-m-d`.
	 * @throws InvalidArgumentException When $n is not 14 or 28.
	 */
	public static function test_period( string $crawl_utc, int $n ): array {
		self::assert_length( $n );
		$first = self::shift( self::day( $crawl_utc ), 1 );
		return array( $first, self::shift( $first, $n - 1 ) );
	}

	/**
	 * Google's `lastCrawlTime` (RFC 3339, UTC, 0 to 9 fractional digits) as a UTC time string.
	 *
	 * @param string $rfc3339 The API's time.
	 * @return string|null UTC time, `Y-m-d H:i:s`, or null when it is not a valid time.
	 */
	public static function parse_crawl_time( string $rfc3339 ): ?string {
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(\.\d{1,9})?Z$/', $rfc3339, $m ) ) {
			return null;
		}
		// Leap seconds (60) are refused: no crawl time needs one, and the day arithmetic would not know them.
		$valid = checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) && (int) $m[4] <= 23 && (int) $m[5] <= 59 && (int) $m[6] <= 59;
		if ( ! $valid ) {
			return null;
		}
		return sprintf( '%s-%s-%s %s:%s:%s', $m[1], $m[2], $m[3], $m[4], $m[5], $m[6] );
	}

	/**
	 * The first Pacific day a new N-day test may start after a title change: the change's day plus N + 1 days,
	 * so the new baseline begins after the change.
	 *
	 * @param string $last_change_utc UTC time of the change, `Y-m-d H:i:s`.
	 * @param int    $n               Test length, 14 or 28.
	 * @return string Pacific day, `Y-m-d`.
	 * @throws InvalidArgumentException When $n is not 14 or 28.
	 */
	public static function earliest_start( string $last_change_utc, int $n ): string {
		self::assert_length( $n );
		return self::shift( self::day( $last_change_utc ), $n + 1 );
	}

	/**
	 * Whether a start today would have a baseline that still includes the change's day. No earlier change is
	 * never too soon.
	 *
	 * @param string|null $last_change_utc UTC time of the latest change, or null.
	 * @param int         $n               Test length, 14 or 28.
	 * @throws InvalidArgumentException When $n is not 14 or 28.
	 */
	public static function too_soon( ?string $last_change_utc, int $n ): bool {
		self::assert_length( $n );
		if ( null === $last_change_utc ) {
			return false;
		}
		return self::day( $last_change_utc ) >= self::shift( self::today(), -$n );
	}

	/**
	 * Whether a restored test's row may be deleted: its decided day is more than 28 days before today.
	 *
	 * @param string $decided_at_utc UTC time of the decision, `Y-m-d H:i:s`.
	 */
	public static function deletable( string $decided_at_utc ): bool {
		return self::day( $decided_at_utc ) < self::shift( self::today(), -28 );
	}

	/**
	 * Add whole calendar days to a Pacific day. Noon avoids any daylight-saving transition at midnight.
	 *
	 * @param string $day   Pacific day, `Y-m-d`.
	 * @param int    $steps Days to add; negative subtracts.
	 * @return string Pacific day, `Y-m-d`.
	 */
	private static function shift( string $day, int $steps ): string {
		$date = new DateTimeImmutable( $day . ' 12:00:00', new DateTimeZone( self::PACIFIC ) );
		$sign = $steps < 0 ? '-' : '+';
		return $date->modify( $sign . abs( $steps ) . ' days' )->format( 'Y-m-d' );
	}

	/**
	 * Refuse a test length the plugin does not offer.
	 *
	 * @param int $n Test length.
	 * @throws InvalidArgumentException When the length is not 14 or 28.
	 */
	private static function assert_length( int $n ): void {
		if ( ! in_array( $n, self::LENGTHS, true ) ) {
			throw new InvalidArgumentException( 'Test length must be 14 or 28 days.' );
		}
	}
}

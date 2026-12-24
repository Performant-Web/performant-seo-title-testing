<?php
/**
 * The daily check's Google steps (SPEC F4 steps 3 to 6, F5).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Jobs;

use Performant\SeoTitleTesting\Core\Jobs;
use Performant\SeoTitleTesting\Google\Client;
use Performant\SeoTitleTesting\Google\Property;
use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Periods;
use Performant\SeoTitleTesting\Tests;
use Performant\SeoTitleTesting\Verdict;
use WP_Error;

/**
 * Steps 3 (crawl), 4 (ready?), 5 (numbers, in two batches) and 6 (result). Answers wait in the job
 * progress until the one guarded write of step 6, so an owner's action never leaves half a result.
 */
final class Measure {

	public const CRAWL  = 3;
	public const READY  = 4;
	public const PAGE   = 5;
	public const REST   = 6;
	public const LIMIT  = 'google_429';
	private const FIELD = array( 'clicks', 'impr' );

	/**
	 * Run one of steps 3 to 6.
	 *
	 * @param array<string, mixed> $progress Progress, `step` set.
	 * @param array<string, mixed> $test     The row.
	 * @return array<string, mixed> Progress.
	 */
	public static function step( array $progress, array $test ): array {
		$property = (string) get_option( Property::PROPERTY_OPTION, '' );
		$client   = new Client( (bool) ( $progress['retry_used'] ?? false ) );
		$step     = (int) $progress['step'];
		if ( self::CRAWL === $step && Tests::WAITING !== $test['state'] ) {
			$step = self::READY;
		}
		$answer = match ( $step ) {
			self::CRAWL => self::crawl( $progress, $test, $client, $property ),
			self::READY => self::ready( $progress, $test, $client, $property ),
			self::PAGE  => self::page( $progress, $test, $client, $property ),
			default     => self::rest( $progress, $test, $client, $property ),
		};
		$progress               = $answer + $progress;
		$progress['retry_used'] = $client->retry_used();
		return $progress;
	}

	/**
	 * Step 3.
	 *
	 * @param array<string, mixed> $progress Progress.
	 * @param array<string, mixed> $test     The row.
	 * @param Client               $client   The run's client.
	 * @param string               $property The property.
	 * @return array<string, mixed> Progress changes.
	 */
	private static function crawl( array $progress, array $test, Client $client, string $property ): array {
		$found = $client->inspect( $property, (string) $test['url'] );
		if ( is_wp_error( $found ) ) {
			return self::fail( $progress, $test, $found );
		}
		self::clear_flags();
		$fields = array( 'inspect_link' => $found['link'] ) + self::ok();
		$crawl  = $found['crawl'];
		if ( null === $crawl || $crawl <= (string) $test['seen_at'] ) {
			return self::end( $progress, $fields );
		}
		list( $start, $end ) = Periods::test_period( $crawl, (int) $test['length_days'] );
		$fields             += array(
			'crawl_at'   => $crawl,
			'test_start' => $start,
			'test_end'   => $end,
			'state'      => Tests::MEASURING,
		);
		if ( ! self::write( $progress, $fields ) ) {
			return array( 'done' => true );
		}
		return array(
			'state' => Tests::MEASURING,
			'step'  => self::READY,
			'done'  => false,
		);
	}

	/**
	 * Step 4.
	 *
	 * @param array<string, mixed> $progress Progress.
	 * @param array<string, mixed> $test     The row (re-read, so a crawl found in step 3 is in it).
	 * @param Client               $client   The run's client.
	 * @param string               $property The property.
	 * @return array<string, mixed> Progress changes.
	 */
	private static function ready( array $progress, array $test, Client $client, string $property ): array {
		$test = Tests::get( (int) $test['id'] ) ?? $test;
		if ( Periods::today() <= (string) $test['test_end'] ) {
			return self::end( $progress, self::ok() );
		}
		$final = $client->finality( $property, (string) $test['test_start'], (string) $test['test_end'] );
		if ( is_wp_error( $final ) ) {
			return self::fail( $progress, $test, $final );
		}
		self::clear_flags();
		if ( $final['incomplete'] ) {
			return self::end( $progress, self::ok() );
		}
		return array(
			'step' => self::PAGE,
			'done' => false,
		);
	}

	/**
	 * Step 5a: the page's baseline and test numbers.
	 *
	 * @param array<string, mixed> $progress Progress.
	 * @param array<string, mixed> $test     The row.
	 * @param Client               $client   The run's client.
	 * @param string               $property The property.
	 * @return array<string, mixed> Progress changes.
	 */
	private static function page( array $progress, array $test, Client $client, string $property ): array {
		$test = Tests::get( (int) $test['id'] ) ?? $test;
		$got  = self::pair( $client, $property, $test, false );
		if ( is_wp_error( $got ) ) {
			return self::fail( $progress, $test, $got );
		}
		return array(
			'page' => $got,
			'step' => self::REST,
			'done' => false,
		);
	}

	/**
	 * Step 5b and step 6: the rest of the site's numbers, then the result.
	 *
	 * @param array<string, mixed> $progress Progress.
	 * @param array<string, mixed> $test     The row.
	 * @param Client               $client   The run's client.
	 * @param string               $property The property.
	 * @return array<string, mixed> Progress changes.
	 */
	private static function rest( array $progress, array $test, Client $client, string $property ): array {
		$test = Tests::get( (int) $test['id'] ) ?? $test;
		$rest = self::pair( $client, $property, $test, true );
		if ( is_wp_error( $rest ) ) {
			return self::fail( $progress, $test, $rest );
		}
		self::clear_flags();
		return self::finish( $progress, $test, (array) $progress['page'], $rest );
	}

	/**
	 * Step 6: compute and store the result.
	 *
	 * @param array<string, mixed> $progress Progress.
	 * @param array<string, mixed> $test     The row.
	 * @param array<string, mixed> $page     The page's numbers.
	 * @param array<string, mixed> $rest     The rest of the site's numbers.
	 * @return array<string, mixed> Progress changes.
	 */
	private static function finish( array $progress, array $test, array $page, array $rest ): array {
		$n = array();
		foreach ( array( 'page' => $page, 'rest' => $rest ) as $group => $numbers ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			foreach ( array( 'base', 'test' ) as $period ) {
				foreach ( self::FIELD as $field ) {
					$n[ "{$group}_{$period}_{$field}" ] = (int) $numbers[ $period ][ $field ];
				}
			}
		}
		$base_pos = $page['base']['position'];
		$test_pos = $page['test']['position'];
		$out      = Verdict::compute(
			$n + array(
				'page_base_pos' => (float) $base_pos,
				'page_test_pos' => (float) $test_pos,
			)
		);
		$fields   = $n + array(
			'page_base_pos' => $base_pos,
			'page_test_pos' => $test_pos,
			'verdict'       => $out['verdict'],
			'diff'          => $out['diff'],
			'diff_low'      => $out['diff_low'],
			'diff_high'     => $out['diff_high'],
			'state'         => Tests::FINISHED,
			'finished_at'   => Periods::now()->format( 'Y-m-d H:i:s' ),
		) + self::ok();
		if ( self::write( $progress, $fields ) ) {
			Jobs::unschedule( DailyJob::HOOK );
			do_action( 'perftitle_test_finished', (int) $test['id'], Tests::get( (int) $test['id'] ) );
		}
		return array( 'done' => true );
	}

	/**
	 * The page's or the rest's numbers for the baseline and the test period: two calls.
	 *
	 * @param Client               $client   The run's client.
	 * @param string               $property The property.
	 * @param array<string, mixed> $test     The row.
	 * @param bool                 $rest     Whether it is the rest of the site.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function pair( Client $client, string $property, array $test, bool $rest ) {
		$out = array();
		foreach ( array(
			'base' => array( $test['baseline_start'], $test['baseline_end'] ),
			'test' => array( $test['test_start'], $test['test_end'] ),
		) as $period => $days ) {
			$got = $client->numbers( $property, (string) $test['url'], (string) $days[0], (string) $days[1], $rest );
			if ( is_wp_error( $got ) ) {
				return $got;
			}
			$out[ $period ] = array(
				'clicks'   => $got['clicks'],
				'impr'     => $got['impressions'],
				'position' => $got['position'],
			);
		}
		return $out;
	}

	/**
	 * A run that ends with nothing more to do: the check is written as made.
	 *
	 * @param array<string, mixed> $progress Progress.
	 * @param array<string, mixed> $fields   Fields.
	 * @return array<string, mixed> Progress changes.
	 */
	private static function end( array $progress, array $fields ): array {
		self::write( $progress, $fields );
		return array( 'done' => true );
	}

	/**
	 * A failed run (F4's answer table): count it and keep the reason.
	 *
	 * @param array<string, mixed> $progress Progress.
	 * @param array<string, mixed> $test     The row.
	 * @param WP_Error             $error    The client's error.
	 * @return array<string, mixed> Progress changes.
	 */
	private static function fail( array $progress, array $test, WP_Error $error ): array {
		$now = gmdate( 'Y-m-d H:i:s' );
		if ( 'perftitle_google_forbidden' === $error->get_error_code() ) {
			Lifecycle::set_state( Client::STATE_403, $now );
		} elseif ( 'perftitle_google_limit' === $error->get_error_code() ) {
			Lifecycle::set_state( self::LIMIT, $now );
		}
		return self::end(
			$progress,
			array(
				'fail_count'   => (int) $test['fail_count'] + 1,
				'last_error'   => mb_substr( $error->get_error_message(), 0, 255 ),
				'last_checked' => Periods::now()->format( 'Y-m-d H:i:s' ),
			)
		);
	}

	/**
	 * Fields of a run that went well.
	 *
	 * @return array<string, mixed>
	 */
	private static function ok(): array {
		return array(
			'fail_count'   => 0,
			'last_error'   => null,
			'last_checked' => Periods::now()->format( 'Y-m-d H:i:s' ),
		);
	}

	/**
	 * A 200 from Google clears the two conditions behind the status header.
	 */
	private static function clear_flags(): void {
		Lifecycle::set_state( Client::STATE_403, null );
		Lifecycle::set_state( self::LIMIT, null );
	}

	/**
	 * A write guarded by the state the run started from (rule b).
	 *
	 * @param array<string, mixed> $progress Progress.
	 * @param array<string, mixed> $fields   Fields.
	 */
	private static function write( array $progress, array $fields ): bool {
		return Tests::transition( (int) ( $progress['test_id'] ?? 0 ), array( (string) ( $progress['state'] ?? '' ) ), $fields );
	}
}

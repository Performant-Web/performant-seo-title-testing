<?php
/**
 * The status header (SPEC §8 F8, CORE C3): one line, green, amber, red or grey, with its cause.
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting;

use DateTimeImmutable;
use DateTimeZone;
use Performant\SeoTitleTesting\Admin\Labels;
use Performant\SeoTitleTesting\Google\Client;
use Performant\SeoTitleTesting\Google\Credentials;
use Performant\SeoTitleTesting\Jobs\Measure;

/**
 * Picks the first matching line of F8's table, top to bottom. Reads stored data only: it never asks Google or the site.
 */
final class Status {

	/**
	 * The status header.
	 *
	 * @return array{colour: string, text: string, condition: string, test_id: ?int, empty: bool}
	 */
	public static function header(): array {
		if ( ! Lifecycle::table_exists() ) {
			return self::line( 'red', 'table', Lifecycle::table_error_text() );
		}
		$state = self::state();
		if ( ! empty( $state[ Client::STATE_403 ] ) ) {
			/* translators: %s: the service account's email address. */
			$text = sprintf( __( 'The key no longer has access to this property. In Search Console → Settings → Users and permissions, add %s.', 'performant-seo-title-testing' ), Credentials::email() );
			return self::line( 'red', 'google-403', $text );
		}
		$open    = Tests::open();
		$running = Tests::running();
		return self::stopped( $open )
			?? self::unconfirmed( $running )
			?? self::limit( $state )
			?? self::failing( $running )
			?? self::finished( $open )
			?? self::running( $running )
			?? self::idle();
	}

	/**
	 * F2's `unconfirmed` text.
	 *
	 * @param string $found The title the page shows now.
	 */
	public static function unconfirmed_text( string $found ): string {
		/* translators: %s: the title the page shows now. */
		return sprintf( __( "The page still shows '%s'. Either a page cache is serving an old copy (clear the cache for this page), or the theme or another plugin sets the title after this plugin does. Press Check title when it is fixed, or Restore to give up.", 'performant-seo-title-testing' ), $found );
	}

	/**
	 * F2's empty-state text.
	 *
	 * @param string $days The number of days, as plain text or markup.
	 */
	public static function empty_text( string $days ): string {
		/* translators: %s: the number of days, in a span the form updates. */
		return sprintf( __( "No tests yet. A test changes one page's title, waits for Google to re-read the page, then compares %1\$s days of Search Console numbers with the %1\$s days before.", 'performant-seo-title-testing' ), $days );
	}

	/**
	 * Build a header.
	 *
	 * @param string   $colour    red, amber, green or grey.
	 * @param string   $condition The line's slug.
	 * @param string   $text      The text.
	 * @param int|null $test_id   The test it is about.
	 * @param bool     $is_empty  True for the never-had-a-test text.
	 * @return array{colour: string, text: string, condition: string, test_id: ?int, empty: bool}
	 */
	private static function line( string $colour, string $condition, string $text, ?int $test_id = null, bool $is_empty = false ): array {
		return array(
			'colour'    => $colour,
			'text'      => $text,
			'condition' => $condition,
			'test_id'   => $test_id,
			'empty'     => $is_empty,
		);
	}

	/**
	 * The stored conditions.
	 *
	 * @return array<string, mixed>
	 */
	private static function state(): array {
		$state = json_decode( (string) get_option( Lifecycle::STATE_OPTION, '' ), true );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Line 3: the open test stopped for a reason other than the owner.
	 *
	 * @param array<string, mixed>|null $open The open test.
	 * @return array{colour: string, text: string, condition: string, test_id: ?int, empty: bool}|null
	 */
	private static function stopped( ?array $open ): ?array {
		if ( ! $open || Tests::STOPPED !== $open['state'] || Tests::STOP_OWNER === $open['stop_reason'] ) {
			return null;
		}
		/* translators: 1: a page address, 2: why it stopped. */
		$text = sprintf( __( 'The test on %1$s stopped: %2$s. Its test title is still on the page. Keep it or restore the original.', 'performant-seo-title-testing' ), $open['url'], Labels::state( $open ) );
		return self::line( 'amber', 'stopped', $text, (int) $open['id'] );
	}

	/**
	 * Line 4: the running test's title is not on the page yet.
	 *
	 * @param array<string, mixed>|null $running The running test.
	 * @return array{colour: string, text: string, condition: string, test_id: ?int, empty: bool}|null
	 */
	private static function unconfirmed( ?array $running ): ?array {
		if ( ! $running || Tests::UNCONFIRMED !== $running['state'] ) {
			return null;
		}
		$text = __( 'The page is not showing the test title yet.', 'performant-seo-title-testing' ) . ' ' . self::unconfirmed_text( (string) $running['found_title'] );
		return self::line( 'amber', 'unconfirmed', $text, (int) $running['id'] );
	}

	/**
	 * Line 5: Google's limit, for 24 hours after the 429.
	 *
	 * @param array<string, mixed> $state The stored conditions.
	 * @return array{colour: string, text: string, condition: string, test_id: ?int, empty: bool}|null
	 */
	private static function limit( array $state ): ?array {
		$when = (string) ( $state[ Measure::LIMIT ] ?? '' );
		if ( '' === $when ) {
			return null;
		}
		$at = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $when, new DateTimeZone( 'UTC' ) );
		if ( ! $at || Periods::now()->getTimestamp() - $at->getTimestamp() >= DAY_IN_SECONDS ) {
			return null;
		}
		return self::line( 'amber', 'google-429', __( "Google's limit for this property is used up for now. The check runs again tomorrow.", 'performant-seo-title-testing' ) );
	}

	/**
	 * Line 6: three failed daily checks.
	 *
	 * @param array<string, mixed>|null $running The running test.
	 * @return array{colour: string, text: string, condition: string, test_id: ?int, empty: bool}|null
	 */
	private static function failing( ?array $running ): ?array {
		if ( ! $running || (int) $running['fail_count'] < 3 ) {
			return null;
		}
		/* translators: 1: a number of failures, 2: the last error. */
		$text = sprintf( __( 'The daily check has failed %1$d times: %2$s', 'performant-seo-title-testing' ), (int) $running['fail_count'], (string) $running['last_error'] );
		return self::line( 'amber', 'failing', $text, (int) $running['id'] );
	}

	/**
	 * Line 7: the open test has finished.
	 *
	 * @param array<string, mixed>|null $open The open test.
	 * @return array{colour: string, text: string, condition: string, test_id: ?int, empty: bool}|null
	 */
	private static function finished( ?array $open ): ?array {
		if ( ! $open || Tests::FINISHED !== $open['state'] ) {
			return null;
		}
		$verdict = '' === (string) $open['verdict'] ? Labels::state( $open ) : Verdict::label( (string) $open['verdict'] );
		/* translators: 1: a page address, 2: the verdict. */
		$text = sprintf( __( 'The test on %1$s has finished: %2$s. Keep the test title or restore the original.', 'performant-seo-title-testing' ), $open['url'], $verdict );
		return self::line( 'green', 'finished', $text, (int) $open['id'] );
	}

	/**
	 * Line 8: a test is running.
	 *
	 * @param array<string, mixed>|null $running The running test.
	 * @return array{colour: string, text: string, condition: string, test_id: ?int, empty: bool}|null
	 */
	private static function running( ?array $running ): ?array {
		if ( ! $running ) {
			return null;
		}
		/* translators: 1: a page address, 2: the test's state. */
		$text = sprintf( __( 'Test running on %1$s: %2$s', 'performant-seo-title-testing' ), $running['url'], Labels::state( $running ) );
		return self::line( 'green', 'running', $text, (int) $running['id'] );
	}

	/**
	 * Line 9: nothing to say; F2's empty state when there has never been a test.
	 *
	 * @return array{colour: string, text: string, condition: string, test_id: ?int, empty: bool}
	 */
	private static function idle(): array {
		if ( array_sum( Tests::counts() ) > 0 ) {
			return self::line( 'grey', 'idle', __( 'No test is running.', 'performant-seo-title-testing' ) );
		}
		return self::line( 'grey', 'idle', self::empty_text( '14' ), null, true );
	}
}

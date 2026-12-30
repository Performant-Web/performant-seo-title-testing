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
use Performant\SeoTitleTesting\Core\Events;
use Performant\SeoTitleTesting\Core\Jobs;
use Performant\SeoTitleTesting\Google\Client;
use Performant\SeoTitleTesting\Google\Credentials;
use Performant\SeoTitleTesting\Google\Property;
use Performant\SeoTitleTesting\Jobs\DailyJob;
use Performant\SeoTitleTesting\Jobs\Measure;
use Performant\SeoTitleTesting\Title\Store;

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
		if ( ! Lifecycle::table_ready() ) {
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

	/**
	 * The diagnostics block's fields, in order (CORE C8). Nothing here can hold the key, a URL or a title.
	 *
	 * @return array<string, string>
	 */
	public static function diagnostics(): array {
		global $wpdb;
		$header = self::header();
		$yoast  = defined( 'WPSEO_VERSION' ) ? 'active ' . WPSEO_VERSION : 'no';
		$rank   = defined( 'RANK_MATH_VERSION' ) ? 'active ' . RANK_MATH_VERSION : 'no';
		$home   = (array) wp_parse_url( home_url() );
		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';
		$google = array(
			'connected' => 'connected',
			'key_saved' => 'key saved',
		);
		return array(
			'WordPress'         => get_bloginfo( 'version' ),
			'PHP'               => PHP_VERSION,
			'Database server'   => (string) $wpdb->db_server_info(),
			'Web server'        => '' === $server ? 'unknown' : $server,
			'Site address'      => ( $home['scheme'] ?? '' ) . '://' . ( $home['host'] ?? '' ),
			'Multisite'         => self::yes( is_multisite() ),
			'Plugin version'    => PERFTITLE_VERSION,
			'Keep data'         => '1' === (string) get_option( Lifecycle::KEEP_DATA_OPTION, '0' ) ? 'on' : 'off',
			'Database version'  => (string) get_option( Lifecycle::VERSION_OPTION, '' ),
			'Table up to date'  => self::yes( Lifecycle::table_ready() ),
			'Active plugins'    => self::plugins(),
			'Theme'             => wp_get_theme()->get( 'Name' ) . ' ' . wp_get_theme()->get( 'Version' ),
			'Google'            => $google[ Property::state() ] ?? 'no key',
			'OpenSSL available' => self::yes( Credentials::openssl_available() ),
			'Yoast SEO'         => $yoast,
			'Rank Math'         => $rank,
			'Description tests' => self::description_plugins(),
			'Tests by state'    => self::counted( Tests::counts(), array( Tests::UNCONFIRMED, Tests::WAITING, Tests::MEASURING, Tests::FINISHED, Tests::STOPPED ) ),
			'Tests by verdict'  => self::counted( Tests::verdict_counts(), array( 'higher', 'lower', 'unclear', 'too-little', 'no-data', 'position-moved' ) ),
			'Applied titles'    => (string) (int) get_option( Store::APPLIED_OPTION, 0 ),
			'Running test'      => self::running_test(),
			'Daily check runs'  => function_exists( 'as_enqueue_async_action' ) ? 'Action Scheduler' : 'WP-Cron',
			'Next daily check'  => self::next_check(),
			'Status'            => $header['condition'] . ' (' . $header['colour'] . ')',
			'Log'               => self::log_lines(),
		);
	}

	/**
	 * Which active SEO plugins enable description tests (F13): "Yoast SEO", "Rank Math", both, or "none".
	 */
	public static function description_plugins(): string {
		$names = array_keys(
			array_filter(
				array(
					'Yoast SEO' => defined( 'WPSEO_VERSION' ),
					'Rank Math' => defined( 'RANK_MATH_VERSION' ),
				)
			)
		);
		return $names ? implode( ' and ', $names ) : 'none';
	}

	/**
	 * The block as plain text, one `Label: value` line per field; the log's lines follow on their own lines.
	 */
	public static function diagnostics_text(): string {
		$lines = array();
		foreach ( self::diagnostics() as $label => $value ) {
			$lines[] = $label . ': ' . $value;
		}
		return implode( "\n", $lines );
	}

	/**
	 * Site Health → Info: one section with the same fields (`debug_information`).
	 *
	 * @param array<string, mixed> $info WordPress's sections.
	 * @return array<string, mixed>
	 */
	public static function site_health( array $info ): array {
		$fields = array();
		foreach ( self::diagnostics() as $label => $value ) {
			$fields[ sanitize_key( $label ) ] = array(
				'label'   => $label,
				'value'   => $value,
				'private' => false,
			);
		}
		$info['performant-seo-title-testing'] = array(
			'label'  => __( 'SEO Title Testing', 'performant-seo-title-testing' ),
			'fields' => $fields,
		);
		return $info;
	}

	/**
	 * Yes or no.
	 *
	 * @param bool $value A flag.
	 */
	private static function yes( bool $value ): string {
		return $value ? 'yes' : 'no';
	}

	/**
	 * Active plugins, names and versions only.
	 */
	private static function plugins(): string {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$active = array_merge( (array) get_option( 'active_plugins', array() ), is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array() );
		$all    = get_plugins();
		$names  = array();
		foreach ( $active as $file ) {
			if ( isset( $all[ $file ] ) ) {
				$names[] = $all[ $file ]['Name'] . ' ' . $all[ $file ]['Version'];
			}
		}
		return implode( ', ', $names );
	}

	/**
	 * Counts as `name N, name N`, in the given order, zeros included.
	 *
	 * @param array<string, int> $counts Name => count.
	 * @param string[]           $names  The names to show.
	 */
	private static function counted( array $counts, array $names ): string {
		$parts = array();
		foreach ( $names as $name ) {
			$parts[] = $name . ' ' . ( $counts[ $name ] ?? 0 );
		}
		return implode( ', ', $parts );
	}

	/**
	 * The running test's state and failure count, or "none".
	 */
	private static function running_test(): string {
		$running = Tests::running();
		return $running ? $running['state'] . ', fail_count ' . (int) $running['fail_count'] : 'none';
	}

	/**
	 * The next daily check in UTC, or "not scheduled".
	 */
	private static function next_check(): string {
		$next = function_exists( 'as_next_scheduled_action' ) ? as_next_scheduled_action( DailyJob::HOOK, array(), Jobs::GROUP ) : false;
		$next = is_int( $next ) ? $next : wp_next_scheduled( DailyJob::HOOK );
		return $next ? gmdate( 'Y-m-d H:i:s', (int) $next ) . ' UTC' : 'not scheduled';
	}

	/**
	 * The last 20 log entries: time, kind and a few safe fields; never a URL, a title or a path.
	 */
	private static function log_lines(): string {
		$lines = array();
		foreach ( Events::last( 20 ) as $entry ) {
			$parts = array( $entry['time'] . ' UTC', $entry['kind'] );
			foreach ( array( 'action', 'reason', 'status', 'ms' ) as $key ) {
				if ( isset( $entry['data'][ $key ] ) && is_scalar( $entry['data'][ $key ] ) && '' !== (string) $entry['data'][ $key ] ) {
					$parts[] = $key . '=' . preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $entry['data'][ $key ] );
				}
			}
			$lines[] = implode( ' ', $parts );
		}
		return $lines ? "\n" . implode( "\n", $lines ) : 'none';
	}
}

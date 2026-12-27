<?php
/**
 * The diagnostics block and Site Health info (SPEC §8 F8, CORE C8).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests;

use Performant\SeoTitleTesting\Core\Events;
use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Status;
use Performant\SeoTitleTesting\Tests;
use WP_UnitTestCase;

/**
 * Covers Status::diagnostics(), diagnostics_text() and site_health().
 */
class DiagnosticsTest extends WP_UnitTestCase {

	private const KEY = '-----BEGIN PRIVATE KEY-----lab-private-material-----END PRIVATE KEY-----';

	public function set_up() {
		parent::set_up();
		Lifecycle::migrate(); // Not ensure(): that trusts a stored version, and a test may leave one without its table.
		global $wpdb;
		$wpdb->query( 'DELETE FROM `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		$key = array(
			'client_email' => 'lab@example.iam.gserviceaccount.com',
			'private_key'  => self::KEY,
		);
		update_option( 'perftitle_google_key', wp_json_encode( $key ), false );
		update_option( 'perftitle_google_property', 'https://secret-property.example/', false );
		update_option( 'perftitle_applied', 3 );
		set_transient( 'perftitle_token', 'lab-token' );
		delete_option( 'perftitle_events' );
	}

	private function test_row( string $state, string $verdict = '', int $fails = 0 ): void {
		Tests::create(
			array(
				'post_id'        => 0,
				'url'            => 'https://leak-url.example/page/' . $state . $verdict,
				'original_title' => 'Leak original',
				'test_title'     => 'Leak test',
				'found_title'    => 'Leak found',
				'length_days'    => 14,
				'state'          => $state,
				'verdict'        => $verdict,
				'fail_count'     => $fails,
				'started_at'     => '2026-05-01 10:00:00',
			)
		);
	}

	public function test_text_has_the_counts_and_leaks_nothing() {
		$this->test_row( 'measuring', '', 2 );
		$this->test_row( 'finished', 'higher' );
		$this->test_row( 'finished', 'unclear' );
		$change = array(
			'action' => 'applied',
			'before' => 'Leak before',
			'after'  => 'Leak after',
			'reason' => '',
		);
		for ( $i = 0; $i < 25; $i++ ) {
			Events::record( 'title_change', $change );
		}
		$call = array(
			'host'    => 'leak-host.example',
			'status'  => 200,
			'ms'      => 12,
			'purpose' => 'x',
		);
		Events::record( 'http', $call );
		$text = Status::diagnostics_text();
		$this->assertStringContainsString( 'Tests by state: unconfirmed 0, waiting 0, measuring 1, finished 2, stopped 0', $text );
		$this->assertStringContainsString( 'higher 1, lower 0, unclear 1, too-little 0, no-data 0, position-moved 0', $text );
		$this->assertStringContainsString( 'Applied titles: 3', $text );
		$this->assertStringContainsString( 'Google: connected', $text );
		$this->assertStringContainsString( 'fail_count 2', $text );
		$this->assertStringContainsString( 'status=200 ms=12', $text );
		$this->assertLessThanOrEqual( 20, substr_count( $text, ' UTC title_change' ) + substr_count( $text, ' UTC http' ) );
		foreach ( array( 'lab-private-material', 'lab-token', 'lab@example', 'secret-property', 'leak-url', 'Leak', 'leak-host' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $text );
		}
	}

	public function test_names_yoast_when_active() {
		if ( ! defined( 'WPSEO_VERSION' ) ) {
			$this->markTestSkipped( 'Yoast SEO is not installed in this image.' );
		}
		$this->assertStringContainsString( 'Yoast SEO: active ' . WPSEO_VERSION, Status::diagnostics_text() );
	}

	public function test_site_health_section_matches() {
		if ( ! has_filter( 'debug_information', array( Status::class, 'site_health' ) ) ) {
			add_filter( 'debug_information', array( Status::class, 'site_health' ) ); // Plugin::boot() adds it on admin requests only.
		}
		$info    = apply_filters( 'debug_information', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$section = $info['performant-seo-title-testing'];
		$values  = array_column( $section['fields'], 'value', 'label' );
		$this->assertSame( Status::diagnostics(), $values );
	}
}

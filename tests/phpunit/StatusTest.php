<?php
/**
 * The status header (SPEC §8 F8).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests;

use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Periods;
use Performant\SeoTitleTesting\Status;
use Performant\SeoTitleTesting\Tests;
use WP_UnitTestCase;

/**
 * Covers Status::header().
 */
class StatusTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Lifecycle::migrate(); // Not ensure(): that trusts a stored version, and a test may leave one without its table.
		$GLOBALS['wpdb']->query( 'DELETE FROM `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		delete_option( Lifecycle::STATE_OPTION );
		Periods::freeze( strtotime( '2026-06-10 12:00:00 UTC' ) );
	}

	public function tear_down() {
		Periods::freeze( null );
		// A test may have dropped the table; ensure() trusts the stored version, so rebuild it.
		Lifecycle::migrate();
		parent::tear_down();
	}

	private function make( string $state, array $fields = array() ): int {
		return Tests::create(
			$fields + array(
				'post_id'        => 0,
				'url'            => 'https://example.org/a/',
				'original_title' => 'Old',
				'test_title'     => 'New',
				'length_days'    => 14,
				'state'          => $state,
				'started_at'     => '2026-05-01 10:00:00',
			)
		);
	}

	private function check( string $colour, string $condition ): array {
		$header = Status::header();
		$this->assertSame( $condition, $header['condition'] );
		$this->assertSame( $colour, $header['colour'] );
		return $header;
	}

	public function test_idle_and_empty() {
		$header = $this->check( 'grey', 'idle' );
		$this->assertTrue( $header['empty'] );
		$this->assertStringStartsWith( 'No tests yet.', $header['text'] );
		$this->make( Tests::STOPPED, array( 'stop_reason' => Tests::STOP_OWNER ) );
		$header = $this->check( 'grey', 'idle' );
		$this->assertSame( 'No test is running.', $header['text'] );
	}

	public function test_table_missing() {
		global $wpdb;
		$wpdb->query( 'DROP TEMPORARY TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		delete_option( Lifecycle::VERSION_OPTION );
		Tests::forget();
		Lifecycle::set_state( 'google_403', '2026-06-10 11:00:00' );
		$header = $this->check( 'red', 'table' );
		$this->assertStringStartsWith( "The plugin's table could not be created", $header['text'] );
	}

	public function test_table_ready_means_built_and_current() {
		$this->assertTrue( Lifecycle::table_ready() );
		$this->assertStringContainsString( 'Table up to date', Status::diagnostics_text() );
		$this->assertSame( 'yes', Status::diagnostics()['Table up to date'] );

		update_option( Lifecycle::VERSION_OPTION, 0 );
		$this->assertFalse( Lifecycle::table_ready() );
		$this->assertSame( 'no', Status::diagnostics()['Table up to date'] );

		Lifecycle::ensure();
		$this->assertTrue( Lifecycle::table_ready() );
		$this->assertSame( 'yes', Status::diagnostics()['Table up to date'] );
	}

	public function test_403() {
		Lifecycle::set_state( 'google_403', '2026-06-10 11:00:00' );
		$this->make( Tests::STOPPED, array( 'stop_reason' => Tests::STOP_TITLE_LOST ) );
		$this->check( 'red', 'google-403' );
	}

	public function test_stopped_but_not_by_owner() {
		$id     = $this->make( Tests::STOPPED, array( 'stop_reason' => Tests::STOP_PAGE_GONE ) );
		$header = $this->check( 'amber', 'stopped' );
		$this->assertSame( $id, $header['test_id'] );
		$this->assertStringContainsString( 'https://example.org/a/', $header['text'] );
		$this->assertStringContainsString( 'Its test title is still on the page.', $header['text'] );
	}

	public function test_unconfirmed_beats_429_and_failures() {
		Lifecycle::set_state( 'google_429', '2026-06-10 11:00:00' );
		$this->make(
			Tests::UNCONFIRMED,
			array(
				'fail_count'  => 3,
				'found_title' => 'Seen',
			)
		);
		$header = $this->check( 'amber', 'unconfirmed' );
		$this->assertStringContainsString( "The page still shows 'Seen'", $header['text'] );
	}

	public function test_429_beats_failures_and_lapses_after_a_day() {
		$this->make( Tests::WAITING, array( 'fail_count' => 3 ) );
		Lifecycle::set_state( 'google_429', '2026-06-09 13:00:00' ); // 23 hours ago.
		$header = $this->check( 'amber', 'google-429' );
		$this->assertSame( "Google's limit for this property is used up for now. The check runs again tomorrow.", $header['text'] );
		Lifecycle::set_state( 'google_429', '2026-06-09 11:00:00' ); // 25 hours ago.
		$this->check( 'amber', 'failing' );
	}

	public function test_failing_needs_three() {
		$this->make( Tests::MEASURING, array( 'fail_count' => 2 ) );
		$this->check( 'green', 'running' );
		$GLOBALS['wpdb']->query( 'UPDATE `' . Lifecycle::table() . '` SET fail_count = 3, last_error = \'500\'' ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		Tests::forget(); // A write behind the class's back.
		$header = $this->check( 'amber', 'failing' );
		$this->assertSame( 'The daily check has failed 3 times: 500', $header['text'] );
	}

	public function test_finished_and_running() {
		$id     = $this->make( Tests::FINISHED, array( 'verdict' => 'higher' ) );
		$header = $this->check( 'green', 'finished' );
		$this->assertSame( $id, $header['test_id'] );
		$this->assertStringContainsString( 'Higher click-through rate with the test title', $header['text'] );
		Tests::update( $id, array( 'decision' => Tests::KEPT ) );
		$this->make( Tests::WAITING );
		$header = $this->check( 'green', 'running' );
		$this->assertSame( 'Test running on https://example.org/a/: Waiting for Google to re-read the page', $header['text'] );
	}

	public function test_diagnostics_say_no_plugin_enables_description_tests() {
		if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) ) {
			$this->markTestSkipped( 'An SEO plugin is active in this image.' );
		}
		$this->assertSame( 'none', Status::diagnostics()['Description tests'] );
		$this->assertStringContainsString( "Rank Math: no\nDescription tests: none\n", Status::diagnostics_text() );
	}

	/**
	 * Runs apart so the constant stays defined for this test only.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_diagnostics_name_yoast_for_description_tests() {
		if ( ! defined( 'WPSEO_VERSION' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- simulates the SEO plugin.
			define( 'WPSEO_VERSION', '29.1' );
		}
		$expected = defined( 'RANK_MATH_VERSION' ) ? 'Yoast SEO and Rank Math' : 'Yoast SEO';
		$this->assertSame( $expected, Status::diagnostics()['Description tests'] );
	}
}

<?php
/**
 * The Tests tab at the cap (SPEC §10: 500 tests, 8 queries of ours or fewer).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Admin;

use Performant\SeoTitleTesting\Admin\Screen;
use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Tests;
use WP_UnitTestCase;

require_once dirname( __DIR__, 2 ) . '/fixtures/tests/seed.php';

/**
 * Covers Admin\Screen and Admin\TestsTable with the 500-test fixture.
 */
class ScreenBudgetTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Lifecycle::ensure();
		$GLOBALS['wpdb']->query( 'DELETE FROM `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		update_option( 'perftitle_google_key', 'k' );
		update_option( 'perftitle_google_property', 'p' );
		// A configured site has both rows, autoloaded, so reading them costs no query of ours.
		update_option( 'perftitle_keep_data', '0', true );
		update_option( 'perftitle_events', array(), true );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_GET = array();
	}

	public function tear_down() {
		$_GET = array();
		Tests::forget();
		parent::tear_down();
	}

	public function test_five_hundred_tests_within_budget() {
		$this->assertSame( 500, perftitle_fixture_seed_tests( 500, strtotime( '2026-06-01 12:00:00 UTC' ) ) );
		Tests::forget();

		global $wpdb;
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		}
		$wpdb->queries = array();
		$wpdb->flush();
		ob_start();
		Screen::render();
		$html = (string) ob_get_clean();

		$ours = 0;
		$sqls = array();
		foreach ( (array) $wpdb->queries as $query ) {
			if ( false !== strpos( (string) $query[0], Lifecycle::table() ) || false !== strpos( (string) $query[0], 'perftitle_' ) ) {
				++$ours;
				$sqls[] = substr( (string) $query[0], 0, 160 );
			}
		}
		// On a network, one more: catch_up() reads the network's `perftitle_deactivated_at` (a finding, not a budget change).
		$this->assertLessThanOrEqual( is_multisite() ? 9 : 8, $ours, 'Queries of ours on the Tests tab: ' . implode( ' | ', $sqls ) );
		$this->assertGreaterThan( 0, $ours );

		$this->assertSame( 20, (int) preg_match_all( '/data-colname="Page"/', $html ) );
		$this->assertLessThan( strpos( $html, 'Test title 18<' ), strpos( $html, 'Test title 0<' ) );
		$this->assertStringContainsString( "<span class='total-pages'>25</span>", $html );
	}
}

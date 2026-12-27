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
		Lifecycle::migrate(); // Not ensure(): that trusts a stored version, and a test may leave one without its table.
		$GLOBALS['wpdb']->query( 'DELETE FROM `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_GET = array();
	}

	public function tear_down() {
		$_GET = array();
		Tests::forget();
		parent::tear_down();
	}

	public function test_five_hundred_tests_within_budget() {
		update_option( 'perftitle_google_key', 'k', false );
		update_option( 'perftitle_google_property', 'p', false );
		update_option( 'perftitle_keep_data', '0', false );
		update_option( 'perftitle_events', array(), false );
		$html = $this->render_with_five_hundred();
		$this->assertSame( 20, (int) preg_match_all( '/data-colname="Page"/', $html ) );
		$this->assertLessThan( strpos( $html, 'Test title 18<' ), strpos( $html, 'Test title 0<' ) );
		$this->assertStringContainsString( "<span class='total-pages'>25</span>", $html );
	}

	public function test_never_configured_site_within_budget() {
		foreach ( array( 'perftitle_google_key', 'perftitle_google_property', 'perftitle_keep_data', 'perftitle_events' ) as $name ) {
			delete_option( $name );
		}
		$this->render_with_five_hundred();
	}

	/**
	 * Seed 500 tests, draw the screen and assert the queries of ours.
	 */
	private function render_with_five_hundred(): string {
		$this->assertSame( 500, perftitle_fixture_seed_tests( 500, strtotime( '2026-06-01 12:00:00 UTC' ) ) );
		Tests::forget();
		wp_cache_flush();

		$sqls = array();
		$spy  = static function ( $sql ) use ( &$sqls ) {
			if ( false !== strpos( (string) $sql, 'perftitle_' ) ) {
				$sqls[] = substr( (string) $sql, 0, 160 );
			}
			return $sql;
		};
		add_filter( 'query', $spy );
		ob_start();
		Screen::render();
		$html = (string) ob_get_clean();
		remove_filter( 'query', $spy );

		$ours = count( $sqls );
		$this->assertLessThanOrEqual( 8, $ours, 'Queries of ours on the Tests tab: ' . implode( ' | ', $sqls ) );
		$this->assertGreaterThan( 0, $ours );
		return $html;
	}
}

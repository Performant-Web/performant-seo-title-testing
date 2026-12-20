<?php
/**
 * The event log (CORE C6): record, read by kind, 90-day retention, 1,000-entry cap (SPEC §8 F7, §9).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Core;

use Performant\SeoTitleTesting\Core\Events;
use Performant\SeoTitleTesting\Periods;
use WP_UnitTestCase;

/**
 * Covers Events. The clock is frozen per test, so no case depends on the real date.
 */
class EventsTest extends WP_UnitTestCase {

	private const BASE = 1782864000; // 2026-07-01 00:00:00 UTC.

	public function set_up() {
		parent::set_up();
		delete_option( 'perftitle_events' );
		Periods::freeze( self::BASE );
	}

	public function tear_down() {
		Periods::freeze( null );
		delete_option( 'perftitle_events' );
		parent::tear_down();
	}

	private function title_change( string $action ): array {
		return array(
			'test_id' => 7,
			'post_id' => 42,
			'action'  => $action,
			'before'  => 'Old title',
			'after'   => 'New title',
			'reason'  => '',
		);
	}

	public function test_a_recorded_title_change_comes_back_with_all_its_data() {
		Events::record( 'title_change', $this->title_change( 'applied' ) );

		$entries = Events::list( 'title_change', 1, 20 );

		$this->assertCount( 1, $entries );
		$this->assertSame( '2026-07-01 00:00:00', $entries[0]['time'] );
		$this->assertSame( 'title_change', $entries[0]['kind'] );
		$this->assertSame( $this->title_change( 'applied' ), $entries[0]['data'] );
	}

	public function test_list_is_newest_first_and_pages_at_per_page() {
		for ( $i = 1; $i <= 5; $i++ ) {
			Periods::freeze( self::BASE + $i * 60 );
			Events::record( 'title_change', array( 'n' => $i ) );
		}
		Events::record( 'google_call', array( 'n' => 99 ) );

		$first  = Events::list( 'title_change', 1, 2 );
		$second = Events::list( 'title_change', 2, 2 );
		$third  = Events::list( 'title_change', 3, 2 );

		$this->assertSame( array( 5, 4 ), array_column( array_column( $first, 'data' ), 'n' ) );
		$this->assertSame( array( 3, 2 ), array_column( array_column( $second, 'data' ), 'n' ) );
		$this->assertSame( array( 1 ), array_column( array_column( $third, 'data' ), 'n' ) );
		$this->assertSame( 5, Events::count( 'title_change' ) );
		$this->assertSame( 1, Events::count( 'google_call' ) );
	}

	public function test_missing_option_gives_empty_results() {
		$this->assertSame( array(), Events::list( 'title_change', 1, 20 ) );
		$this->assertSame( 0, Events::count( 'title_change' ) );
		$this->assertSame( array(), Events::last( 5 ) );
	}

	public function test_last_returns_the_newest_entries_of_every_kind() {
		Events::record( 'title_change', array( 'n' => 1 ) );
		Periods::freeze( self::BASE + 60 );
		Events::record( 'google_call', array( 'n' => 2 ) );
		Periods::freeze( self::BASE + 120 );
		Events::record( 'title_change', array( 'n' => 3 ) );

		$this->assertSame( array( 3, 2 ), array_column( array_column( Events::last( 2 ), 'data' ), 'n' ) );
	}

	public function test_the_cap_keeps_1000_entries_and_drops_the_oldest_by_time() {
		for ( $i = 0; $i < 1001; $i++ ) {
			Periods::freeze( self::BASE + $i );
			Events::record( 'title_change', array( 'n' => $i ) );
		}

		$this->assertSame( 1000, Events::count( 'title_change' ) );
		$oldest = Events::list( 'title_change', 1000, 1 );
		$this->assertSame( 1, $oldest[0]['data']['n'] );
	}

	public function test_an_entry_91_days_old_is_dropped_and_one_89_days_old_is_kept() {
		Periods::freeze( self::BASE - 91 * DAY_IN_SECONDS );
		Events::record( 'title_change', array( 'n' => 'old' ) );
		Periods::freeze( self::BASE - 89 * DAY_IN_SECONDS );
		Events::record( 'title_change', array( 'n' => 'recent' ) );

		Periods::freeze( self::BASE );
		Events::record( 'title_change', array( 'n' => 'now' ) );

		$this->assertSame(
			array( 'now', 'recent' ),
			array_column( array_column( Events::list( 'title_change', 1, 20 ), 'data' ), 'n' )
		);
	}

	public function test_secret_keys_are_never_stored() {
		Events::record(
			'google_call',
			array(
				'call'         => 'search',
				'key'          => 'AIza-secret',
				'private_key'  => 'pem',
				'token'        => 'abc',
				'access_token' => 'def',
			)
		);

		$this->assertSame( array( 'call' => 'search' ), Events::list( 'google_call', 1, 20 )[0]['data'] );
	}

	public function test_the_option_is_not_autoloaded() {
		Events::record( 'title_change', $this->title_change( 'applied' ) );

		global $wpdb;
		// The autoload column is the thing under test; the options API does not expose it.
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", 'perftitle_events' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		// WordPress stores "no" as "off" on newer versions.
		$this->assertContains( $autoload, array( 'no', 'off' ) );
	}
}

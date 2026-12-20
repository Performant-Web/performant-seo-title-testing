<?php
/**
 * The rows of the tests table (SPEC §9).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests;

use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Periods;
use Performant\SeoTitleTesting\Tests;
use WP_UnitTestCase;

/**
 * Covers Tests.
 */
class TestsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Periods::freeze( strtotime( '2026-06-15 12:00:00 UTC' ) );
		Lifecycle::ensure();
		$GLOBALS['wpdb']->query( 'DELETE FROM `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
	}

	public function tear_down() {
		Periods::freeze( null );
		parent::tear_down();
	}

	private function make( array $fields = array() ): int {
		return Tests::create(
			$fields + array(
				'post_id'        => 7,
				'url'            => 'https://example.org/a/',
				'original_title' => 'Old',
				'test_title'     => 'New',
				'length_days'    => 14,
				'baseline_start' => '2026-05-01',
				'baseline_end'   => '2026-05-14',
			)
		);
	}

	private function decided( string $decision, string $decided_at, string $started_at = '2026-05-01 10:00:00' ): int {
		return $this->make(
			array(
				'decision'   => $decision,
				'decided_at' => $decided_at,
				'started_at' => $started_at,
			)
		);
	}

	public function test_open_and_running_find_the_right_row() {
		$done    = $this->make(
			array(
				'state'    => Tests::FINISHED,
				'decision' => Tests::KEPT,
			)
		);
		$current = $this->make( array( 'state' => Tests::MEASURING ) );
		$this->assertSame( (string) $current, Tests::open()['id'] );
		$this->assertSame( (string) $current, Tests::running()['id'] );
		$this->assertSame( (string) $done, Tests::get( $done )['id'] );
	}

	public function test_open_is_null_when_every_test_is_decided() {
		$this->make(
			array(
				'state'    => Tests::FINISHED,
				'decision' => Tests::KEPT,
			)
		);
		$this->assertNull( Tests::open() );
		$this->assertNull( Tests::running() );
	}

	public function test_transition_needs_the_row_to_be_in_a_listed_state() {
		$id = $this->make( array( 'state' => Tests::WAITING ) );
		$this->assertFalse( Tests::transition( $id, array( Tests::MEASURING ), array( 'state' => Tests::FINISHED ) ) );
		$this->assertSame( Tests::WAITING, Tests::get( $id )['state'] );
		$fields = array(
			'state'   => Tests::MEASURING,
			'seen_at' => null,
		);
		$this->assertTrue( Tests::transition( $id, array( Tests::WAITING, Tests::MEASURING ), $fields ) );
		$this->assertSame( Tests::MEASURING, Tests::get( $id )['state'] );
		$this->assertTrue( Tests::update( $id, array( 'last_error' => 'x' ) ) );
	}

	public function test_last_title_change_uses_started_at_and_decided_at_of_restored_only() {
		$this->decided( Tests::RESTORED, '2026-03-20 10:00:00', '2026-03-01 10:00:00' );
		$this->decided( Tests::KEPT, '2026-05-30 10:00:00', '2026-04-01 10:00:00' );
		$this->assertSame( '2026-04-01 10:00:00', Tests::last_title_change( 7 ) );
		$this->assertNull( Tests::last_title_change( 99 ) );
		$this->assertCount( 2, Tests::for_post( 7 ) );
	}

	public function test_applied_for_post() {
		$this->make();
		$id = $this->make( array( 'applied' => 1 ) );
		$this->assertSame( (string) $id, Tests::applied_for_post( 7 )['id'] );
		$this->assertNull( Tests::applied_for_post( 8 ) );
	}

	public function test_make_room_deletes_the_lowest_id_deletable_row() {
		add_filter(
			'perftitle_max_tests',
			static function () {
				return 3;
			}
		);
		$this->assertTrue( Tests::make_room() );
		$kept   = $this->decided( Tests::KEPT, '2026-01-01 10:00:00' );
		$recent = $this->decided( Tests::RESTORED, '2026-06-10 10:00:00' );
		$open   = $this->make();
		$this->assertTrue( Tests::make_room() === false, 'Nothing deletable.' );
		$this->assertCount( 3, Tests::for_post( 7 ) );

		$old1 = $this->decided( Tests::RESTORED, '2026-04-01 10:00:00' );
		$old2 = $this->decided( Tests::RESTORED, '2026-03-01 10:00:00' );
		$this->assertTrue( Tests::make_room() );
		$this->assertNull( Tests::get( $old1 ) );
		$this->assertNotNull( Tests::get( $old2 ) );
		$this->assertNotNull( Tests::get( $kept ) );
		$this->assertNotNull( Tests::get( $recent ) );
		$this->assertNotNull( Tests::get( $open ) );
	}

	public function test_list_is_newest_first_and_paged() {
		for ( $i = 1; $i <= 21; $i++ ) {
			$this->make( array( 'started_at' => sprintf( '2026-05-%02d 10:00:00', $i ) ) );
		}
		$page1 = Tests::list();
		$this->assertSame( 21, $page1['total'] );
		$this->assertCount( 20, $page1['rows'] );
		$this->assertSame( '2026-05-21 10:00:00', $page1['rows'][0]['started_at'] );
		$this->assertCount( 1, Tests::list( array( 'page' => 2 ) )['rows'] );
		$this->assertSame( 0, Tests::list( array( 'state' => Tests::STOPPED ) )['total'] );
	}

	public function test_every_method_is_empty_when_the_table_is_missing() {
		global $wpdb;
		$wpdb->query( 'DROP TEMPORARY TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared

		$this->assertSame( 0, $this->make() );
		$this->assertNull( Tests::get( 1 ) );
		$this->assertNull( Tests::open() );
		$this->assertNull( Tests::running() );
		$this->assertFalse( Tests::transition( 1, array( Tests::WAITING ), array( 'state' => Tests::STOPPED ) ) );
		$this->assertFalse( Tests::update( 1, array( 'last_error' => 'x' ) ) );
		$this->assertSame( array(), Tests::for_post( 7 ) );
		$this->assertNull( Tests::applied_for_post( 7 ) );
		$this->assertNull( Tests::last_title_change( 7 ) );
		$this->assertFalse( Tests::make_room() );
		$this->assertFalse( Tests::delete( 1 ) );
		$this->assertSame(
			array(
				'rows'  => array(),
				'total' => 0,
			),
			Tests::list()
		);
	}
}

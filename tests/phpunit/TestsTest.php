<?php
/**
 * The rows of the tests table (SPEC §9).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests;

use Performant\SeoTitleTesting\Core\Jobs;
use Performant\SeoTitleTesting\Jobs\DailyJob;
use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Periods;
use Performant\SeoTitleTesting\Tests;
use Performant\SeoTitleTesting\Title\Store;
use WP_UnitTestCase;

/**
 * Covers Tests.
 */
class TestsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Periods::freeze( strtotime( '2026-06-15 12:00:00 UTC' ) );
		Lifecycle::migrate(); // Not ensure(): that trusts a stored version, and a test may leave one without its table.
		$GLOBALS['wpdb']->query( 'DELETE FROM `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		Tests::forget();
	}

	public function tear_down() {
		Jobs::unschedule( DailyJob::HOOK );
		delete_option( 'perftitle_jobs' );
		delete_option( 'perftitle_lock_daily_check' );
		Periods::freeze( null );
		// A test may have dropped the table; ensure() trusts the stored version, so rebuild it.
		Lifecycle::migrate();
		parent::tear_down();
	}

	public function test_reads_are_kept_until_a_write() {
		$id = $this->make();
		$this->assertSame( array( Tests::UNCONFIRMED => 1 ), Tests::counts() );
		$this->assertSame( $id, (int) Tests::running()['id'] );
		$this->assertSame( $id, (int) Tests::open()['id'] );
		Tests::update( $id, array( 'state' => Tests::MEASURING ) );
		$this->assertSame( array( Tests::MEASURING => 1 ), Tests::counts() );
		Tests::update(
			$id,
			array(
				'state'   => Tests::STOPPED,
				'verdict' => 'unclear',
			)
		);
		$this->assertNull( Tests::running() );
		$this->assertSame( array( 'unclear' => 1 ), Tests::verdict_counts() );
		Tests::update( $id, array( 'decision' => Tests::KEPT ) );
		$this->assertNull( Tests::open() );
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
		Tests::forget();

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
		$this->assertWPError( Tests::delete( 1 ) );
		$this->assertSame(
			array(
				'rows'  => array(),
				'total' => 0,
			),
			Tests::list()
		);
	}

	private function applied( array $fields ): int {
		$id = $this->make( $fields + array( 'applied' => 1 ) );
		Store::set( 7, (string) ( $fields['test_title'] ?? 'New' ) );
		return $id;
	}

	private function entries( string $action ): int {
		$n = 0;
		foreach ( (array) get_option( 'perftitle_events', array() ) as $event ) {
			$n += ( ( $event['action'] ?? $event['data']['action'] ?? '' ) === $action ) ? 1 : 0;
		}
		return $n;
	}

	public function test_restore_finished_test_without_prior() {
		update_option( 'perftitle_events', array(), false );
		$id  = $this->applied(
			array(
				'state'          => Tests::FINISHED,
				'original_title' => 'Old Title – Site',
			)
		);
		$row = Tests::restore( $id );
		$this->assertSame( '', (string) get_post_meta( 7, Store::META_KEY, true ) );
		$this->assertSame( 0, (int) get_option( 'perftitle_applied' ) );
		$this->assertSame( Tests::RESTORED, $row['decision'] );
		$this->assertSame( 0, (int) $row['applied'] );
		$this->assertNull( $row['stop_reason'] );
		$this->assertSame( 1, $this->entries( 'restored' ) );
		$this->assertSame( 409, Tests::restore( $id )->get_error_data()['status'] );
		$this->assertSame( 'perftitle_not_applied', Tests::restore( $id )->get_error_code() );
	}

	public function test_restore_stops_a_running_test() {
		$id  = $this->applied( array( 'state' => Tests::MEASURING ) );
		$row = Tests::restore( $id );
		$this->assertSame( Tests::STOPPED, $row['state'] );
		$this->assertSame( Tests::STOP_OWNER, $row['stop_reason'] );
		$this->assertNotNull( $row['finished_at'] );
		$this->assertSame( '', (string) get_post_meta( 7, Store::META_KEY, true ) );
	}

	public function test_keep_changes_no_title_and_is_idempotent() {
		update_option( 'perftitle_events', array(), false );
		$http = 0;
		add_filter(
			'pre_http_request',
			function () use ( &$http ) {
				++$http;
				return new \WP_Error( 'x' );
			}
		);
		$id = $this->applied( array( 'state' => Tests::FINISHED ) );
		$this->assertSame( Tests::KEPT, Tests::keep( $id )['decision'] );
		$this->assertSame( Tests::KEPT, Tests::keep( $id )['decision'] );
		$this->assertSame( 1, $this->entries( 'kept' ) );
		$this->assertSame( 0, $http );
		$this->assertNotEmpty( get_post_meta( 7, Store::META_KEY, true ) );
	}

	public function test_prior_chain() {
		$one = $this->applied(
			array(
				'state'      => Tests::FINISHED,
				'test_title' => 'Title B',
				'decision'   => Tests::KEPT,
				'applied'    => 0,
			)
		);
		$two = $this->applied(
			array(
				'state'         => Tests::FINISHED,
				'test_title'    => 'Title C',
				'prior_test_id' => $one,
			)
		);
		Tests::restore( $two );
		$this->assertSame( 1, (int) Tests::get( $one )['applied'] );
		$this->assertSame( 0, (int) Tests::get( $two )['applied'] );
		$this->assertSame( 'Title B', get_post_meta( 7, Store::META_KEY, true )['title'] );

		Tests::update( $one, array( 'applied' => 0 ) );
		Tests::update(
			$two,
			array(
				'applied'  => 1,
				'decision' => '',
			)
		);
		Tests::keep( $two );
		$this->assertSame( 0, (int) Tests::get( $one )['applied'] );
		Tests::restore( $two );
		$this->assertSame( 1, (int) Tests::get( $one )['applied'] );
		$this->assertSame( 'Title B', get_post_meta( 7, Store::META_KEY, true )['title'] );
	}

	public function test_refusals() {
		$this->assertSame( 404, Tests::keep( 99 )->get_error_data()['status'] );
		$this->assertSame( 404, Tests::restore( 99 )->get_error_data()['status'] );
		$this->assertSame( 404, Tests::delete( 99 )->get_error_data()['status'] );
		$running = $this->applied( array( 'state' => Tests::MEASURING ) );
		$this->assertSame( 'perftitle_not_finished', Tests::keep( $running )->get_error_code() );
		$done = $this->applied( array( 'state' => Tests::FINISHED ) );
		Tests::restore( $done );
		$this->assertSame( 'perftitle_not_applied', Tests::keep( $done )->get_error_code() );
		$this->assertSame( 'perftitle_not_applied', Tests::restore( $this->make( array( 'state' => Tests::FINISHED ) ) )->get_error_code() );
	}

	public function test_delete_rules() {
		$kept = $this->decided( Tests::KEPT, '2026-03-20 12:00:00' );
		$this->assertSame( 'perftitle_not_restored', Tests::delete( $kept )->get_error_code() );
		$id = $this->decided( Tests::RESTORED, '2026-03-20 19:00:00' );
		Periods::freeze( strtotime( '2026-04-17 12:00:00 UTC' ) );
		$this->assertSame( 'perftitle_too_recent', Tests::delete( $id )->get_error_code() );
		Periods::freeze( strtotime( '2026-04-18 12:00:00 UTC' ) );
		$this->assertSame(
			array(
				'deleted' => true,
				'id'      => $id,
			),
			Tests::delete( $id )
		);
		$this->assertNull( Tests::get( $id ) );
	}

	public function test_deleted_post_halts_a_running_check_and_leaves_the_meta() {
		DailyJob::register();
		$post = self::factory()->post->create();
		Store::set( $post, 'New' );
		$run = $this->make(
			array(
				'post_id' => $post,
				'state'   => Tests::MEASURING,
				'applied' => 1,
			)
		);
		$this->assertTrue( DailyJob::start() );
		Jobs::schedule_daily( DailyJob::HOOK );
		$meta = get_post_meta( $post, Store::META_KEY, true );

		// The post still exists, so the only thing that can change is the plugin's own halt.
		Tests::on_deleted_post( $post );

		$this->assertSame( Tests::STOPPED, Tests::get( $run )['state'] );
		$this->assertFalse( Jobs::busy( DailyJob::JOB ) );
		$this->assertFalse( wp_next_scheduled( DailyJob::HOOK ) );
		$this->assertSame( $meta, get_post_meta( $post, Store::META_KEY, true ) );
	}

	public function test_deleted_post_stops_and_clears() {
		update_option( 'perftitle_events', array(), false );
		$post = self::factory()->post->create();
		$run  = $this->make(
			array(
				'post_id' => $post,
				'state'   => Tests::MEASURING,
				'applied' => 1,
			)
		);
		Store::set( $post, 'New' );
		wp_delete_post( $post, true );
		$row = Tests::get( $run );
		$this->assertSame( Tests::STOPPED, $row['state'] );
		$this->assertSame( Tests::STOP_PAGE_GONE, $row['stop_reason'] );
		$this->assertSame( Tests::RESTORED, $row['decision'] );
		$this->assertSame( 0, (int) $row['applied'] );
		$this->assertSame( 1, $this->entries( 'stopped' ) );
		$this->assertNull( Tests::open() );
		$this->assertSame( 0, (int) get_option( 'perftitle_applied' ) );

		$post2 = self::factory()->post->create();
		$kept  = $this->make(
			array(
				'post_id'  => $post2,
				'state'    => Tests::FINISHED,
				'decision' => Tests::KEPT,
				'applied'  => 1,
			)
		);
		wp_delete_post( $post2, true );
		$row = Tests::get( $kept );
		$this->assertSame( Tests::FINISHED, $row['state'] );
		$this->assertSame( Tests::RESTORED, $row['decision'] );
		$this->assertSame( 0, (int) $row['applied'] );
	}

	public function test_lookups_keep_a_term_and_a_post_with_the_same_id_apart() {
		$post  = $this->make( array( 'post_id' => 7 ) );
		$term  = $this->make(
			array(
				'post_id'     => 7,
				'object_type' => 'term',
				'applied'     => 1,
			)
		);
		$term2 = $this->make(
			array(
				'post_id'     => 7,
				'object_type' => 'term',
				'applied'     => 1,
			)
		);
		$this->assertSame( array( $post ), array_map( 'intval', array_column( Tests::for_post( 7 ), 'id' ) ) );
		$this->assertSame( array( $term, $term2 ), array_map( 'intval', array_column( Tests::for_object( 'term', 7 ), 'id' ) ) );
		$this->assertSame( $term2, (int) Tests::applied_for_object( 'term', 7 )['id'] );
		$this->assertNull( Tests::applied_for_post( 7 ) );
	}

	public function test_delete_term_stops_its_test_and_leaves_a_post_with_the_same_id() {
		update_option( 'perftitle_events', array(), false );
		$term_id = self::factory()->term->create( array( 'taxonomy' => 'category' ) );
		$run     = $this->make(
			array(
				'post_id'     => $term_id,
				'object_type' => 'term',
				'state'       => Tests::WAITING,
				'applied'     => 1,
			)
		);
		$post    = $this->make(
			array(
				'post_id' => $term_id,
				'state'   => Tests::MEASURING,
				'applied' => 1,
			)
		);
		Store::set_term( $term_id, 'New' );
		$this->assertSame( 1, (int) get_option( 'perftitle_applied' ) );
		wp_delete_term( $term_id, 'category' );
		$row = Tests::get( $run );
		$this->assertSame( Tests::STOPPED, $row['state'] );
		$this->assertSame( Tests::STOP_PAGE_GONE, $row['stop_reason'] );
		$this->assertSame( 0, (int) $row['applied'] );
		$this->assertSame( Tests::RESTORED, $row['decision'] );
		$this->assertSame( '', get_term_meta( $term_id, Store::META_KEY, true ) );
		$this->assertSame( 0, (int) get_option( 'perftitle_applied' ) );
		$this->assertSame( 1, $this->entries( 'stopped' ) );
		$this->assertSame( Tests::MEASURING, Tests::get( $post )['state'] );
	}

	public function test_keep_and_restore_of_a_term_row() {
		update_option( 'perftitle_events', array(), false );
		$term_id = self::factory()->term->create( array( 'taxonomy' => 'category' ) );
		Store::set_term( $term_id, 'New' );
		$id = $this->make(
			array(
				'post_id'     => $term_id,
				'object_type' => 'term',
				'state'       => Tests::FINISHED,
				'applied'     => 1,
			)
		);
		Tests::keep( $id );
		$kept = array_filter(
			(array) get_option( 'perftitle_events', array() ),
			static fn( $e ) => 'kept' === ( $e['action'] ?? $e['data']['action'] ?? '' )
		);
		$this->assertCount( 1, $kept );
		$this->assertSame( 'term', array_values( $kept )[0]['object_type'] ?? array_values( $kept )[0]['data']['object_type'] ?? '' );
		Tests::restore( $id );
		$this->assertSame( '', get_term_meta( $term_id, Store::META_KEY, true ) );

		$prior = $this->make(
			array(
				'post_id'     => $term_id,
				'object_type' => 'term',
				'state'       => Tests::FINISHED,
				'decision'    => Tests::KEPT,
				'test_title'  => 'Earlier',
			)
		);
		$next  = $this->make(
			array(
				'post_id'       => $term_id,
				'object_type'   => 'term',
				'state'         => Tests::FINISHED,
				'applied'       => 1,
				'prior_test_id' => $prior,
			)
		);
		Tests::restore( $next );
		$meta = get_term_meta( $term_id, Store::META_KEY, true );
		$this->assertSame( 'Earlier', $meta['title'] );
	}

	public function test_a_kept_title_and_a_kept_description_are_restored_independently() {
		$post = self::factory()->post->create();
		$base = array(
			'post_id'    => $post,
			'state'      => Tests::FINISHED,
			'decision'   => Tests::KEPT,
			'applied'    => 1,
			'test_title' => 'T1',
		);
		$t1   = Tests::create( $base + array( 'kind' => 'title' ) );
		$desc = array(
			'kind'       => 'description',
			'test_title' => 'D1',
		);
		$d1   = Tests::create( $desc + $base );
		$this->assertSame( $t1, (int) Tests::applied_for_object( 'post', $post )['id'] );
		$this->assertSame( $d1, (int) Tests::applied_for_object( 'post', $post, 'description' )['id'] );
		Store::set( $post, 'T1' );
		Store::set_description( $post, 'D1' );
		$next = array(
			'kind'          => 'description',
			'test_title'    => 'D2',
			'decision'      => '',
			'prior_test_id' => $d1,
		);
		$d2   = Tests::create( $next + $base );
		Tests::update( $d1, array( 'applied' => 0 ) );
		Store::set_description( $post, 'D2' );
		Tests::restore( $d2 );
		$this->assertSame( 'D1', get_post_meta( $post, Store::DESCRIPTION_KEY, true )['description'] );
		$this->assertSame( 'T1', get_post_meta( $post, Store::META_KEY, true )['title'] );
		Tests::restore( $d1 );
		$this->assertSame( '', (string) get_post_meta( $post, Store::DESCRIPTION_KEY, true ) );
		$this->assertSame( 'T1', get_post_meta( $post, Store::META_KEY, true )['title'] );
	}
}

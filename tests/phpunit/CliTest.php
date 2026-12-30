<?php
/**
 * The wp performant-title commands' work (SPEC F8).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests;

use Performant\SeoTitleTesting\Cli;
use Performant\SeoTitleTesting\Core\Jobs;
use Performant\SeoTitleTesting\Jobs\DailyJob;
use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Tests;
use Performant\SeoTitleTesting\Title\Store;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers Cli's do_* methods.
 */
class CliTest extends WP_UnitTestCase {

	/**
	 * The title the page shows.
	 *
	 * @var string
	 */
	private $page_title = 'New';

	/**
	 * Whether the page read times out.
	 *
	 * @var bool
	 */
	private $timeout = false;

	public function set_up() {
		parent::set_up();
		Lifecycle::migrate(); // Not ensure(): that trusts a stored version, and a test may leave one without its table.
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB
		delete_option( 'perftitle_jobs' );
		delete_option( 'perftitle_lock_daily_check' );
		DailyJob::register();
		$this->page_title = 'New';
		$this->timeout    = false;
		add_filter( 'pre_http_request', array( $this, 'fake_http' ), 10, 3 );
	}

	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'fake_http' ), 10 );
		Jobs::unschedule( DailyJob::HOOK );
		delete_option( 'perftitle_jobs' );
		delete_option( 'perftitle_lock_daily_check' );
		parent::tear_down();
	}

	public function fake_http( $pre, $args, $url ) {
		unset( $pre, $args, $url );
		if ( $this->timeout ) {
			return new WP_Error( 'http_request_failed', 'cURL error 28: timed out' );
		}
		return array(
			'headers'  => array(),
			'body'     => '<html><head><title>' . $this->page_title . '</title></head></html>',
			'response' => array(
				'code'    => 200,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * A test on a new post, its title applied.
	 *
	 * @param string $state   State.
	 * @param int    $applied Whether it applies its title.
	 * @return array{0: int, 1: int} Test id and post id.
	 */
	private function make( string $state = Tests::UNCONFIRMED, int $applied = 1 ): array {
		$post = self::factory()->post->create( array( 'post_title' => 'Old' ) );
		if ( $applied ) {
			Store::set( $post, 'New' );
		}
		$id = Tests::create(
			array(
				'post_id'        => $post,
				'url'            => get_permalink( $post ),
				'original_title' => 'Old',
				'test_title'     => 'New',
				'state'          => $state,
				'applied'        => $applied,
				'length_days'    => 14,
				'baseline_start' => '2026-05-01',
				'baseline_end'   => '2026-05-14',
			)
		);
		return array( $id, $post );
	}

	public function test_list_filters_and_keeps_the_ten_columns() {
		list( $a ) = $this->make( Tests::FINISHED, 0 );
		$this->make( Tests::MEASURING );
		$result = ( new Cli() )->do_list(
			array(
				'state'  => 'finished',
				'format' => 'csv',
			)
		);
		$this->assertSame( 0, $result['code'] );
		$this->assertCount( 1, $result['items'] );
		$this->assertSame( array( 'id', 'kind', 'url', 'state', 'stop_reason', 'verdict', 'decision', 'applied', 'test_title', 'started_at' ), array_keys( $result['items'][0] ) );
		$this->assertSame( $a, (int) $result['items'][0]['id'] );
	}

	public function test_list_with_no_rows_says_so_and_bad_state_is_2() {
		$cli = new Cli();
		$this->assertSame( array( 'No tests.' ), $cli->do_list( array() )['lines'] );
		$this->assertSame( 2, $cli->do_list( array( 'state' => 'bogus' ) )['code'] );
		$this->assertSame( 2, $cli->do_list( array( 'format' => 'xml' ) )['code'] );
	}

	public function test_show() {
		list( $id ) = $this->make();
		$cli        = new Cli();
		$this->assertSame( 2, $cli->do_show( array( '99999' ), array() )['code'] );
		$this->assertSame( 2, $cli->do_show( array( 'abc' ), array() )['code'] );
		$result = $cli->do_show( array( (string) $id ), array() );
		$this->assertSame( 0, $result['code'] );
		$this->assertSame( array_keys( Tests::get( $id ) ), array_column( $result['items'], 'Field' ) );
		$json = $cli->do_show( array( (string) $id ), array( 'format' => 'json' ) );
		$this->assertSame( $id, (int) json_decode( $json['lines'][0], true )['id'] );
	}

	public function test_check_without_a_test() {
		$result = ( new Cli() )->do_check();
		$this->assertSame( 0, $result['code'] );
		$this->assertSame( array( 'No test is running.' ), $result['lines'] );
	}

	public function test_check_unconfirmed_becomes_waiting() {
		list( $id ) = $this->make();
		$result     = ( new Cli() )->do_check();
		$this->assertSame( 0, $result['code'] );
		$this->assertSame( "Test #$id: Waiting for Google to re-read the page", $result['lines'][0] );
	}

	public function test_check_title_lost_is_1() {
		list( $id )       = $this->make( Tests::MEASURING );
		$this->page_title = 'Other';
		$result           = ( new Cli() )->do_check();
		$this->assertSame( 1, $result['code'] );
		$row = Tests::get( $id );
		$this->assertSame( Tests::STOPPED, $row['state'] );
		$this->assertSame( Tests::STOP_TITLE_LOST, $row['stop_reason'] );
	}

	public function test_check_timeout_is_1() {
		list( $id )    = $this->make();
		$this->timeout = true;
		$result        = ( new Cli() )->do_check();
		$this->assertSame( 1, $result['code'] );
		$this->assertSame( 1, (int) Tests::get( $id )['fail_count'] );
	}

	public function test_check_with_the_lock_held() {
		$this->make();
		$this->assertTrue( DailyJob::start() );
		$result = ( new Cli() )->do_check();
		$this->assertSame( 1, $result['code'] );
		$this->assertSame( array( 'A check is already running.' ), $result['lines'] );
	}

	public function test_restore_declined_changes_nothing() {
		list( $id, $post ) = $this->make( Tests::FINISHED );
		$result            = ( new Cli() )->do_restore( array( (string) $id ), array(), '__return_false' );
		$this->assertSame( 0, $result['code'] );
		$this->assertSame( 1, (int) Tests::get( $id )['applied'] );
		$this->assertNotEmpty( get_post_meta( $post, Store::META_KEY, true ) );
	}

	public function test_restore_with_yes() {
		list( $id, $post ) = $this->make( Tests::FINISHED );
		$result            = ( new Cli() )->do_restore( array( (string) $id ), array( 'yes' => true ), '__return_false' );
		$this->assertSame( 0, $result['code'] );
		$this->assertSame( Tests::RESTORED, Tests::get( $id )['decision'] );
		$this->assertEmpty( get_post_meta( $post, Store::META_KEY, true ) );
	}

	public function test_restore_not_applied_and_unknown() {
		list( $id ) = $this->make( Tests::FINISHED, 0 );
		$cli        = new Cli();
		$result     = $cli->do_restore( array( (string) $id ), array( 'yes' => true ), '__return_true' );
		$this->assertSame( 1, $result['code'] );
		$this->assertSame( 'This test no longer applies its title.', $result['lines'][0] );
		$this->assertSame( 2, $cli->do_restore( array( '99999' ), array( 'yes' => true ), '__return_true' )['code'] );
	}

	public function test_cleanup_on_a_single_site_is_2() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Single site only.' );
		}
		$result = ( new Cli() )->do_cleanup( array( 'network' => true ) );
		$this->assertSame( 2, $result['code'] );
		$this->assertSame( array( 'This site is not part of a network.' ), $result['lines'] );
	}

	public function test_cleanup_on_a_network_without_the_flag_is_2() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$result = ( new Cli() )->do_cleanup( array() );
		$this->assertSame( 2, $result['code'] );
		$this->assertSame( array( 'Use --network: cleanup runs on every site of the network.' ), $result['lines'] );
	}

	public function test_list_and_show_print_kind() {
		list( $id ) = $this->make( Tests::FINISHED, 0 );
		$cli        = new Cli();
		$result     = $cli->do_list( array( 'format' => 'csv' ) );
		$this->assertSame( 0, $result['code'] );
		$this->assertSame( array( 'id', 'kind', 'url', 'state', 'stop_reason', 'verdict', 'decision', 'applied', 'test_title', 'started_at' ), array_keys( $result['items'][0] ) );
		$this->assertSame( 'title', $result['items'][0]['kind'] );
		$show = $cli->do_show( array( (string) $id ), array() );
		$this->assertSame( 0, $show['code'] );
		$this->assertContains( 'kind', array_column( $show['items'], 'Field' ) );
	}
}

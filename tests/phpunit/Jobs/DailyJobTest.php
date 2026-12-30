<?php
/**
 * The daily check, steps 1 and 2 (SPEC F4).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Jobs;

use Performant\SeoTitleTesting\Core\Events;
use Performant\SeoTitleTesting\Core\Jobs;
use Performant\SeoTitleTesting\Jobs\DailyJob;
use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Tests;
use Performant\SeoTitleTesting\Title\Store;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers Jobs\DailyJob on the WP-Cron path.
 */
class DailyJobTest extends WP_UnitTestCase {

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

	/**
	 * Called while the page read is answered.
	 *
	 * @var callable|null
	 */
	private $during_read = null;

	/**
	 * Hosts requested.
	 *
	 * @var string[]
	 */
	private $hosts = array();

	/**
	 * Every address requested, cron included.
	 *
	 * @var string[]
	 */
	private $urls = array();

	/**
	 * Extra markup for the page head.
	 *
	 * @var string
	 */
	private $page_head = '';

	public function set_up() {
		parent::set_up();
		Lifecycle::migrate(); // Not ensure(): that trusts a stored version, and a test may leave one without its table.
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB
		delete_option( 'perftitle_jobs' );
		delete_option( 'perftitle_lock_daily_check' );
		delete_option( 'perftitle_events' );
		DailyJob::register();
		$this->page_title  = 'New';
		$this->page_head   = '';
		$this->timeout     = false;
		$this->during_read = null;
		$this->hosts       = array();
		$this->urls        = array();
		add_filter( 'pre_http_request', array( $this, 'fake_http' ), 10, 3 );
	}

	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'fake_http' ), 10 );
		Jobs::unschedule( DailyJob::HOOK );
		wp_clear_scheduled_hook( Jobs::STEP_HOOK, array( DailyJob::JOB ) );
		delete_option( 'perftitle_jobs' );
		delete_option( 'perftitle_lock_daily_check' );
		parent::tear_down();
	}

	public function fake_http( $pre, $args, $url ) {
		unset( $pre, $args );
		$this->hosts[] = (string) wp_parse_url( $url, PHP_URL_HOST );
		$this->urls[]  = $url;
		if ( str_contains( $url, 'wp-cron.php' ) ) {
			return new WP_Error( 'no', 'no cron spawn' );
		}
		if ( $this->during_read ) {
			( $this->during_read )();
		}
		if ( $this->timeout ) {
			return new WP_Error( 'http_request_failed', 'cURL error 28: timed out' );
		}
		return array(
			'headers'  => array(),
			'body'     => '<html><head><title>' . $this->page_title . '</title>' . $this->page_head . '</head></html>',
			'response' => array(
				'code'    => 200,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * A running test on a new post, its title applied.
	 *
	 * @param string $state State.
	 * @return array{0: int, 1: int} Test id and post id.
	 */
	private function make( string $state = Tests::UNCONFIRMED ): array {
		$post = self::factory()->post->create( array( 'post_title' => 'Old' ) );
		Store::set( $post, 'New' );
		$id = Tests::create(
			array(
				'post_id'        => $post,
				'url'            => get_permalink( $post ),
				'original_title' => 'Old',
				'test_title'     => 'New',
				'state'          => $state,
				'applied'        => 1,
				'length_days'    => 14,
				'baseline_start' => '2026-05-01',
				'baseline_end'   => '2026-05-14',
			)
		);
		Store::log( $id, $post, 'applied', 'Old', 'New' );
		return array( $id, $post );
	}

	/**
	 * Start a check and run its steps one after the other.
	 */
	private function run_check(): void {
		$this->assertTrue( DailyJob::start() );
		for ( $i = 0; $i < 4; $i++ ) {
			Jobs::run_step( DailyJob::JOB );
		}
	}

	/**
	 * Requests made to the site's pages (wp-cron.php excluded): a stop by the page check must not fetch the page.
	 *
	 * @return string[]
	 */
	private function page_requests(): array {
		return array_values( array_filter( $this->urls, fn( $url ) => ! str_contains( $url, 'wp-cron.php' ) ) );
	}

	private function log_actions( int $id ): array {
		$out = array();
		foreach ( array_reverse( Events::list( 'title_change', 1, 100 ) ) as $event ) {
			if ( (int) ( $event['data']['test_id'] ?? 0 ) === $id ) {
				$out[] = $event['data']['action'];
			}
		}
		return $out;
	}

	public function test_unconfirmed_becomes_waiting() {
		list( $id ) = $this->make();
		$this->run_check();
		$row = Tests::get( $id );
		$this->assertSame( Tests::WAITING, $row['state'] );
		$this->assertNotEmpty( $row['seen_at'] );
		$this->assertNull( $row['found_title'] );
		$this->assertSame( 0, (int) $row['fail_count'] );
		$this->assertNotEmpty( $row['last_checked'] );
	}

	public function test_measuring_with_another_title_stops() {
		list( $id, $post ) = $this->make( Tests::MEASURING );
		Jobs::schedule_daily( DailyJob::HOOK );
		$this->page_title = 'Something else';
		$this->run_check();
		$row = Tests::get( $id );
		$this->assertSame( Tests::STOPPED, $row['state'] );
		$this->assertSame( Tests::STOP_TITLE_LOST, $row['stop_reason'] );
		$this->assertSame( 'Something else', $row['found_title'] );
		$this->assertSame( 'New', get_post_meta( $post, Store::META_KEY, true )['title'] );
		$this->assertSame( array( 'applied', 'stopped' ), $this->log_actions( $id ) );
		$this->assertFalse( wp_next_scheduled( DailyJob::HOOK ) );
		$this->assertNotContains( 'www.googleapis.com', $this->hosts );
	}

	public function test_unconfirmed_with_another_title_stays() {
		$this->page_title = 'Other';
		list( $id )       = $this->make();
		$this->run_check();
		$row = Tests::get( $id );
		$this->assertSame( Tests::UNCONFIRMED, $row['state'] );
		$this->assertSame( 'Other', $row['found_title'] );
	}

	public function test_trashed_post_is_page_gone_without_a_read() {
		list( $id, $post ) = $this->make( Tests::WAITING );
		$permalink         = get_permalink( $post );
		wp_trash_post( $post );
		$this->hosts = array();
		$this->urls  = array();
		$this->run_check();
		$row = Tests::get( $id );
		$this->assertSame( Tests::STOP_PAGE_GONE, $row['stop_reason'] );
		$this->assertSame( array( 'applied', 'stopped' ), $this->log_actions( $id ) );
		$this->assertNotContains( $permalink, $this->urls, 'The page must not be fetched.' );
		$this->assertSame( array(), $this->page_requests() );
		$this->assertNotContains( 'www.googleapis.com', $this->hosts );
	}

	public function test_changed_slug_is_url_changed() {
		$this->set_permalink_structure( '/%postname%/' );
		list( $id, $post ) = $this->make( Tests::WAITING );
		$old_permalink     = get_permalink( $post );
		wp_update_post(
			array(
				'ID'        => $post,
				'post_name' => 'a-new-slug',
			)
		);
		$this->urls = array();
		$this->run_check();
		$this->assertSame( Tests::STOP_URL_CHANGED, Tests::get( $id )['stop_reason'] );
		$this->assertNotContains( $old_permalink, $this->urls, 'The page must not be fetched.' );
		$this->assertSame( array(), $this->page_requests() );
	}

	public function test_timeout_counts_then_recovers() {
		$this->timeout = true;
		list( $id )    = $this->make( Tests::UNCONFIRMED );
		$this->run_check();
		$row = Tests::get( $id );
		$this->assertSame( Tests::UNCONFIRMED, $row['state'] );
		$this->assertSame( 1, (int) $row['fail_count'] );
		$this->assertStringContainsString( 'timed out', $row['last_error'] );
		$this->assertNotEmpty( $row['last_checked'] );

		$this->timeout = false;
		$this->run_check();
		$row = Tests::get( $id );
		$this->assertSame( 0, (int) $row['fail_count'] );
		$this->assertNull( $row['last_error'] );
	}

	public function test_restore_during_the_read_wins() {
		list( $id ) = $this->make( Tests::WAITING );
		Tests::update( $id, array( 'fail_count' => 2 ) );
		$before            = Tests::get( $id )['last_checked'];
		$this->page_title  = 'Other';
		$this->during_read = function () use ( $id ) {
			$this->during_read = null;
			Tests::restore( $id );
		};
		$this->run_check();
		$row = Tests::get( $id );
		$this->assertSame( Tests::STOPPED, $row['state'] );
		$this->assertSame( Tests::STOP_OWNER, $row['stop_reason'] );
		$this->assertSame( Tests::RESTORED, $row['decision'] );
		$this->assertSame( $before, $row['last_checked'] );
		$this->assertSame( 2, (int) $row['fail_count'] );
		$this->assertSame( array( 'applied', 'restored' ), $this->log_actions( $id ) );
	}

	public function test_schedule_lifecycle() {
		list( $id, $post ) = $this->make( Tests::WAITING );
		Jobs::schedule_daily( DailyJob::HOOK );
		Tests::restore( $id );
		$this->assertFalse( wp_next_scheduled( DailyJob::HOOK ) );

		list( , $post ) = $this->make( Tests::WAITING );
		Jobs::schedule_daily( DailyJob::HOOK );
		wp_delete_post( $post, true );
		$this->assertFalse( wp_next_scheduled( DailyJob::HOOK ) );

		$this->make( Tests::WAITING );
		Jobs::schedule_daily( DailyJob::HOOK );
		Lifecycle::deactivate();
		$this->assertFalse( wp_next_scheduled( DailyJob::HOOK ) );
	}

	public function test_scheduled_without_a_test_unschedules() {
		Jobs::schedule_daily( DailyJob::HOOK );
		DailyJob::scheduled();
		$this->assertFalse( wp_next_scheduled( DailyJob::HOOK ) );
		$this->assertFalse( Jobs::busy( DailyJob::JOB ) );
	}

	public function test_second_start_is_busy_and_none_is_refused() {
		$none = DailyJob::start();
		$this->assertSame( 'perftitle_no_test', $none->get_error_code() );
		$this->make();
		$this->assertTrue( DailyJob::start() );
		$this->assertSame( 'perftitle_busy', DailyJob::start()->get_error_code() );
	}

	public function test_cancel_keeps_state_and_sets_last_checked_only() {
		list( $id ) = $this->make( Tests::WAITING );
		Tests::update(
			$id,
			array(
				'fail_count' => 1,
				'last_error' => 'x',
			)
		);
		$this->assertTrue( DailyJob::start() );
		$this->assertTrue( DailyJob::cancel() );
		Jobs::run_step( DailyJob::JOB );
		$row = Tests::get( $id );
		$this->assertSame( Tests::WAITING, $row['state'] );
		$this->assertSame( 1, (int) $row['fail_count'] );
		$this->assertSame( 'x', $row['last_error'] );
		$this->assertNotEmpty( $row['last_checked'] );
		$this->assertFalse( DailyJob::cancel() );
	}

	/**
	 * A running test on a new category.
	 *
	 * @return array{0: int, 1: \WP_Term} Test id and term.
	 */
	private function make_term(): array {
		$this->set_permalink_structure( '/%postname%/' );
		create_initial_taxonomies(); // The permalink change drops the taxonomies' permastructs.
		flush_rewrite_rules();
		$term_id = self::factory()->term->create(
			array(
				'taxonomy' => 'category',
				'name'     => 'Shoes',
			)
		);
		$term    = get_term( $term_id, 'category' );
		Store::set_term( $term->term_id, 'New' );
		$id = Tests::create(
			array(
				'object_type'    => 'term',
				'post_id'        => $term->term_id,
				'url'            => get_term_link( $term ),
				'original_title' => 'Old',
				'test_title'     => 'New',
				'state'          => Tests::UNCONFIRMED,
				'applied'        => 1,
				'length_days'    => 14,
				'baseline_start' => '2026-05-01',
				'baseline_end'   => '2026-05-14',
			)
		);
		return array( $id, $term );
	}

	public function test_a_term_row_moves_to_waiting_when_the_archive_shows_the_title() {
		list( $id, $term ) = $this->make_term();
		$this->run_check();
		$this->assertSame( Tests::WAITING, Tests::get( $id )['state'] );
		$this->assertContains( get_term_link( $term ), $this->urls );
	}

	public function test_a_deleted_term_stops_the_test() {
		list( $id, $term ) = $this->make_term();
		remove_action( 'delete_term', array( Tests::class, 'on_delete_term' ) );
		wp_delete_term( $term->term_id, 'category' );
		$this->run_check();
		$row = Tests::get( $id );
		$this->assertSame( Tests::STOPPED, $row['state'] );
		$this->assertSame( Tests::STOP_PAGE_GONE, $row['stop_reason'] );
	}

	public function test_a_changed_slug_stops_the_test() {
		list( $id, $term ) = $this->make_term();
		wp_update_term( $term->term_id, 'category', array( 'slug' => 'boots' ) );
		$this->run_check();
		$row = Tests::get( $id );
		$this->assertSame( Tests::STOPPED, $row['state'] );
		$this->assertSame( Tests::STOP_URL_CHANGED, $row['stop_reason'] );
	}

	/**
	 * A running description test on a new post.
	 *
	 * @param string $state State.
	 * @return array{0: int, 1: int} Test id and post id.
	 */
	private function make_description( string $state ): array {
		$post = self::factory()->post->create( array( 'post_title' => 'Old' ) );
		$id   = Tests::create(
			array(
				'post_id'        => $post,
				'kind'           => 'description',
				'url'            => get_permalink( $post ),
				'original_title' => 'Old text',
				'test_title'     => 'New text',
				'state'          => $state,
				'applied'        => 1,
				'length_days'    => 14,
				'baseline_start' => '2026-05-01',
				'baseline_end'   => '2026-05-14',
			)
		);
		return array( $id, $post );
	}

	public function test_a_description_row_moves_to_waiting_when_the_page_shows_the_text() {
		list( $id )      = $this->make_description( Tests::UNCONFIRMED );
		$this->page_head = '<meta name="description" content="New text">';
		$this->run_check();
		$this->assertSame( Tests::WAITING, Tests::get( $id )['state'] );
	}

	public function test_a_description_row_stays_unconfirmed_without_a_description_tag() {
		list( $id ) = $this->make_description( Tests::UNCONFIRMED );
		$this->run_check();
		$row = Tests::get( $id );
		$this->assertSame( Tests::UNCONFIRMED, $row['state'] );
		$this->assertSame( '', (string) $row['found_title'] );
	}

	public function test_a_waiting_description_row_stops_when_the_tag_is_gone() {
		list( $id ) = $this->make_description( Tests::WAITING );
		$this->run_check();
		$row = Tests::get( $id );
		$this->assertSame( Tests::STOPPED, $row['state'] );
		$this->assertSame( Tests::STOP_TITLE_LOST, $row['stop_reason'] );
	}
}

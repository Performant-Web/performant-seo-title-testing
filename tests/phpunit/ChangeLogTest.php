<?php
/**
 * The Log tab: newest first, 50 a page, empty state, deleted posts (SPEC §8 F7, §12 F7).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests;

use Performant\SeoTitleTesting\Admin\Labels;
use Performant\SeoTitleTesting\Admin\Screen;
use Performant\SeoTitleTesting\Core\Events;
use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Tests as TestsClass;
use Performant\SeoTitleTesting\Title\Store;
use WP_UnitTestCase;

/**
 * Covers ChangeLog, through the Log tab.
 */
class ChangeLogTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Lifecycle::migrate(); // Not ensure(): that trusts a stored version, and a test may leave one without its table.
		delete_option( 'perftitle_events' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_GET = array( 'tab' => 'log' );
	}

	public function tear_down() {
		$_GET = array();
		parent::tear_down();
	}

	private function render(): string {
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	public function test_empty_state() {
		$this->assertStringContainsString( 'No title has been changed yet.', $this->render() );
	}

	public function test_log_is_the_current_tab() {
		$html = $this->render();

		$this->assertMatchesRegularExpression( '/nav-tab-active" aria-current="page">Log</', $html );
	}

	public function test_lists_newest_first_with_both_titles() {
		$post = self::factory()->post->create( array( 'post_title' => 'Headline here' ) );
		Store::log( 7, $post, 'applied', 'Old one', 'New one' );
		Store::log( 7, $post, 'stopped', 'New one', 'New one', TestsClass::STOP_TITLE_LOST );
		Store::log( 7, $post, 'restored', 'New one', 'Old one' );

		$html = $this->render();

		// The three rows share one second, so their order comes from Events::list() returning the
		// stored order reversed, which #47's Decisions define as newest first.
		$restored = strpos( $html, 'Restored' );
		$stopped  = strpos( $html, 'The page stopped showing the test title on' );
		$applied  = strpos( $html, 'Applied' );
		$this->assertNotFalse( $restored );
		$this->assertLessThan( $stopped, $restored );
		$this->assertLessThan( $applied, $stopped );
		$this->assertStringContainsString( 'Old one', $html );
		$this->assertStringContainsString( 'New one', $html );
		$this->assertStringContainsString( 'Headline here', $html );
	}

	public function test_deleted_post_shows_its_id_and_dash() {
		Store::log( 7, 987654, 'stopped', 'Gone title', '', TestsClass::STOP_PAGE_GONE );

		$html = $this->render();

		$this->assertStringContainsString( 'Deleted post #987654', $html );
		$this->assertStringContainsString( '—', $html );
	}

	public function test_term_entry_shows_the_archive_label() {
		$post  = self::factory()->post->create( array( 'post_title' => 'Headline here' ) );
		$shoes = self::factory()->category->create( array( 'name' => 'Shoes' ) );
		Store::log( 7, $post, 'applied', 'Old one', 'New one' );
		Store::log( 8, $shoes, 'applied', 'Shoes - Site', 'Shoes for Every Day', '', 'term' );
		Store::log( 9, 987654, 'stopped', 'Gone', '', TestsClass::STOP_PAGE_GONE, 'term' );

		$html = $this->render();

		$this->assertStringContainsString( '>Shoes (Category archive)<', $html );
		$this->assertStringContainsString( 'Deleted archive #987654', $html );
		$this->assertStringContainsString( '>Headline here<', $html );
		$this->assertStringNotContainsString( 'Deleted post', $html );
	}

	public function test_log_page_with_mixed_entries_looks_each_object_up_once() {
		for ( $i = 0; $i < 25; $i++ ) {
			Store::log( $i, self::factory()->post->create(), 'applied', 'B', 'A' );
			Store::log( 100 + $i, self::factory()->category->create(), 'applied', 'B', 'A', '', 'term' );
		}
		wp_cache_flush();
		$table = new \Performant\SeoTitleTesting\ChangeLog();

		global $wpdb;
		$before = $wpdb->num_queries;
		$table->prepare_items();
		ob_start();
		$table->display();
		ob_get_clean();
		$queries = $wpdb->num_queries - $before;

		// One per distinct test, post and term on the page (50 tests, 25 posts, 25 terms), plus a few for options and meta.
		$this->assertLessThanOrEqual( 110, $queries );
	}

	public function test_keeps_1000_and_pages_of_50() {
		for ( $i = 1; $i <= 1001; $i++ ) {
			Events::record(
				'title_change',
				array(
					'test_id' => 1,
					'post_id' => 1,
					'action'  => 'applied',
					'before'  => 'B' . $i,
					'after'   => 'A' . $i,
					'reason'  => '',
				)
			);
		}
		$this->assertSame( 1000, Events::count( 'title_change' ) );

		$_GET['paged'] = 1;
		$first         = $this->render();
		$this->assertSame( 50, substr_count( $first, 'data-colname="When"' ) );
		$this->assertStringContainsString( '>A1001<', $first );
		$this->assertStringNotContainsString( '>A1<', $first );

		$_GET['paged'] = 21;
		$this->assertSame( 0, substr_count( $this->render(), 'data-colname="When"' ) );
	}

	public function test_title_lost_date_is_the_pacific_day() {
		update_option( 'date_format', 'Y-m-d' );

		// 03:00 UTC on 10 May is 20:00 on 9 May in Pacific time, so the stop line must name 9 May.
		$line = Labels::stop_reason( TestsClass::STOP_TITLE_LOST, '2026-05-10 03:00:00' );

		$this->assertSame( 'Stopped: The page stopped showing the test title on 2026-05-09', $line );
	}

	public function test_no_user_is_shown() {
		self::factory()->user->create(
			array(
				'role'       => 'administrator',
				'user_login' => 'secretlogin',
				'user_email' => 'secretlogin@example.org',
			)
		);
		Store::log( 7, 1, 'kept', 'T', 'T' );

		// The foot's diagnostics hold numbers of their own, so look at the table only.
		$html = explode( 'data-perftitle-foot', $this->render() )[0];

		$this->assertStringNotContainsString( 'secretlogin', $html );
		// No user column: check the class and the header, not the user's ID, which is an
		// auto-increment number that can equal a digit the page holds anyway.
		$this->assertStringNotContainsString( 'column-user', $html );
		$this->assertStringNotContainsString( 'data-colname="User"', $html );
		$this->assertStringNotContainsString( '>User<', $html );
	}

	public function test_description_entries_name_the_kind() {
		$post = self::factory()->post->create( array( 'post_title' => 'Headline here' ) );
		Store::log( 8, $post, 'applied', 'Old text', 'New text', '', 'post', 'description' );
		Store::log( 8, $post, 'restored', 'New text', 'Old text', '', 'post', 'description' );
		Store::log( 9, $post, 'applied', 'Old one', 'New one' );

		$html = $this->render();

		$this->assertStringContainsString( '>Description applied<', $html );
		$this->assertStringContainsString( '>Description removed<', $html );
		$this->assertStringContainsString( '>Applied<', $html );
		$this->assertStringNotContainsString( '>Restored<', $html );
	}
}

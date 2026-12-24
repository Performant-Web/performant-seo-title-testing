<?php
/**
 * The Log tab: newest first, 50 a page, empty state, deleted posts (SPEC §8 F7, §12 F7).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests;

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
		Lifecycle::ensure();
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

	public function test_no_user_is_shown() {
		$user = self::factory()->user->create(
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
		// Not the user's ID: it is an auto-increment number that, depending on how many users earlier
		// runs created, equals a digit the page holds anyway ("#7", "24" in a date), so it flaked.
		$this->assertStringNotContainsString( 'user-' . $user, $html );
		$this->assertStringNotContainsString( 'user_id', $html );
	}
}

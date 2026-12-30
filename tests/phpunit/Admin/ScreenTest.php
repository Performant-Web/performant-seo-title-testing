<?php
/**
 * The Tests screen (SPEC §8 F8).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Admin;

use Performant\SeoTitleTesting\Admin\Screen;
use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Tests;
use WP_UnitTestCase;

/**
 * Covers Admin\Screen, Admin\TestsTable and Admin\Panel.
 */
class ScreenTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Lifecycle::migrate(); // Not ensure(): that trusts a stored version, and a test may leave one without its table.
		$GLOBALS['wpdb']->query( 'DELETE FROM `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		update_option( 'perftitle_google_key', 'k' );
		update_option( 'perftitle_google_property', 'p' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_GET = array();
	}

	public function tear_down() {
		$_GET = array();
		wp_dequeue_script( 'perftitle-screen' );
		parent::tear_down();
	}

	private function make( array $fields = array() ): int {
		return Tests::create(
			$fields + array(
				'post_id'        => 0,
				'url'            => 'https://example.org/a/',
				'original_title' => 'Old',
				'test_title'     => 'New',
				'length_days'    => 14,
				'state'          => 'finished',
				'started_at'     => '2026-05-01 10:00:00',
			)
		);
	}

	private function render(): string {
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	private function rows( string $html ): int {
		return (int) preg_match_all( '/data-colname="Page"/', $html );
	}

	public function test_subscriber_has_no_access() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$GLOBALS['pagenow']     = 'tools.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['plugin_page'] = Screen::SLUG; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		Screen::menu();
		$this->assertFalse( user_can_access_admin_page() );
		$this->assertFalse( has_action( get_plugin_page_hookname( Screen::SLUG, 'tools.php' ) ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Screen::menu();
		$this->assertTrue( (bool) has_action( get_plugin_page_hookname( Screen::SLUG, 'tools.php' ) ) );
	}

	public function test_empty_state_with_14() {
		$html = $this->render();
		$this->assertStringContainsString( 'No tests yet. A test changes one page', $html );
		$this->assertStringContainsString( '<span data-perftitle-days>14</span> days of Search Console numbers with the <span data-perftitle-days>14</span> days before.', $html );
		$this->assertStringContainsString( 'perftitle-form', $html );
	}

	public function test_pages_and_filter() {
		for ( $i = 1; $i <= 25; $i++ ) {
			$this->make(
				array(
					'test_title' => "T$i",
					'started_at' => sprintf( '2026-05-%02d 10:00:00', $i ),
					'state'      => 0 === $i % 5 ? 'stopped' : 'finished',
				)
			);
		}
		$page1 = $this->render();
		$this->assertSame( 20, $this->rows( $page1 ) );
		$this->assertLessThan( strpos( $page1, '>T24<' ), strpos( $page1, '>T25<' ) );
		$_GET['paged'] = 2;
		$page2         = $this->render();
		$this->assertSame( 5, $this->rows( $page2 ) );
		$this->assertStringContainsString( '>T1<', $page2 );
		$_GET = array( 'state' => 'stopped' );
		$this->assertSame( 5, $this->rows( $this->render() ) );
	}

	public function test_on_the_page_now_column() {
		$first = $this->make(
			array(
				'test_title' => 'Kept',
				'decision'   => 'kept',
				'applied'    => 0,
			)
		);
		$this->assertGreaterThan( 0, $first );
		$second = $this->make(
			array(
				'test_title'    => 'Later',
				'prior_test_id' => $first,
				'applied'       => 1,
				'started_at'    => '2026-05-02 10:00:00',
			)
		);
		$this->make(
			array(
				'test_title' => 'Gone',
				'decision'   => 'restored',
				'applied'    => 0,
				'started_at' => '2026-04-01 10:00:00',
			)
		);
		$html = $this->render();
		$this->assertStringContainsString( 'data-colname="On the page now">Replaced by test #' . $second, $html );
		$this->assertStringContainsString( 'data-colname="On the page now">Original title', $html );
		$this->assertMatchesRegularExpression( '/data-colname="On the page now">Test title/', $html );
	}

	/**
	 * Release read (#105): WordPress's phone layout keeps the primary column and the ones before it in view, and draws
	 * a label over every other visible cell; the first column must be the primary one or "Page" covers the headline.
	 */
	public function test_first_column_is_the_primary_column() {
		$this->make( array() );
		$this->assertMatchesRegularExpression( '/<t[dh] class=[\'"][^\'"]*column-page[^\'"]*column-primary/', $this->render() );
	}

	public function test_term_row_shows_the_archive_label() {
		$shoes = self::factory()->category->create( array( 'name' => 'Shoes' ) );
		$this->make(
			array(
				'post_id'     => $shoes,
				'object_type' => 'term',
				'url'         => 'https://example.org/category/shoes/',
			)
		);
		$this->assertStringContainsString( '>Shoes (Category archive)</a>', $this->render() );
	}

	public function test_verdict_column_shows_the_label() {
		$this->make( array( 'verdict' => 'higher' ) );
		$this->make( array( 'url' => 'https://example.org/b/' ) );
		$html = $this->render();
		$this->assertStringContainsString( 'data-colname="Verdict">Higher click-through rate with the test title', $html );
		$this->assertStringContainsString( 'data-colname="Verdict">—', $html );
	}

	public function test_query_budget_with_25_rows() {
		for ( $i = 1; $i <= 25; $i++ ) {
			$this->make(
				array(
					'post_id'    => self::factory()->post->create(),
					'started_at' => sprintf( '2026-05-%02d 10:00:00', $i ),
				)
			);
		}
		$log = array();
		add_filter(
			'query',
			function ( $sql ) use ( &$log ) {
				$log[] = $sql;
				return $sql;
			}
		);
		$this->render(); // The header, the list and the foot's diagnostics share one read of each count.
		$ours = array_filter( $log, fn( $sql ) => str_contains( $sql, 'perftitle_tests' ) );
		$this->assertLessThanOrEqual( 8, count( $ours ), implode( "\n", $ours ) );
	}

	public function test_not_connected_replaces_start() {
		$this->assertStringContainsString( 'data-perftitle-start hidden', $this->render() );
		delete_option( 'perftitle_google_key' );
		$html = $this->render();
		$this->assertStringContainsString( 'Connect Search Console first', $html );
		$this->assertStringNotContainsString( 'data-perftitle-start hidden', $html );
	}

	public function test_find_pages_block_only_when_connected() {
		$this->assertStringContainsString( 'data-perftitle-find-button', $this->render() );
		delete_option( 'perftitle_google_key' );
		$this->assertStringNotContainsString( 'data-perftitle-find', $this->render() );
	}

	public function test_scripts_only_on_our_screen() {
		Screen::menu();
		Screen::enqueue( 'index.php' );
		$this->assertFalse( wp_script_is( 'perftitle-screen', 'enqueued' ) );
		Screen::enqueue( get_plugin_page_hookname( Screen::SLUG, 'tools.php' ) );
		$this->assertTrue( wp_script_is( 'perftitle-screen', 'enqueued' ) );
	}

	public function test_panel_buttons() {
		$id = $this->make(
			array(
				'test_title' => 'Kept title',
				'decision'   => 'kept',
				'applied'    => 1,
			)
		);

		$_GET = array( 'test' => $id );

		$html = $this->render();
		$this->assertStringContainsString( 'Stop applying this title', $html );
		$this->assertStringContainsString( 'data-perftitle-copy="Kept title"', $html );
		$this->assertStringNotContainsString( 'data-perftitle-action="keep"', $html );
	}

	public function test_status_header_appears_once_above_the_tabs() {
		$id = $this->make( array( 'state' => 'waiting' ) );
		foreach ( array( array(), array( 'tab' => 'google' ), array( 'test' => (string) $id ) ) as $get ) {
			$_GET = $get;
			$html = $this->render();
			$this->assertSame( 1, substr_count( $html, 'data-perftitle-status=' ) );
			$this->assertLessThan( strpos( $html, 'nav-tab-wrapper' ), strpos( $html, 'data-perftitle-status=' ) );
		}
	}

	public function test_empty_state_text_appears_once() {
		$GLOBALS['wpdb']->query( 'DELETE FROM `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		$html = $this->render();
		$this->assertSame( 1, substr_count( $html, 'No tests yet.' ) );
		$this->assertStringContainsString( 'data-perftitle-days', $html );
	}

	public function test_foot_on_every_tab() {
		$id = $this->make();
		foreach ( array( array(), array( 'tab' => 'google' ), array( 'tab' => 'log' ), array( 'test' => $id ) ) as $get ) {
			$_GET = $get;
			$html = $this->render();
			$this->assertStringContainsString( 'Keep data when the plugin is deleted', $html );
			$this->assertStringContainsString( 'each page goes back to the title your SEO plugin or WordPress gives it', $html );
			$this->assertSame( 1, substr_count( $html, 'data-perftitle-foot>' ) );
			$this->assertTrue( (bool) preg_match( '#<textarea id="perftitle-diagnostics"[^>]*>(.*?)</textarea>#s', $html, $m ) );
			$this->assertSame( esc_textarea( \Performant\SeoTitleTesting\Status::diagnostics_text() ), $m[1] );
		}
	}

	public function test_keep_box_follows_the_option() {
		$this->assertDoesNotMatchRegularExpression( '/data-perftitle-keep\s+checked/', $this->render() );
		update_option( 'perftitle_keep_data', '1', false );
		$this->assertMatchesRegularExpression( '/data-perftitle-keep\s+checked/', $this->render() );
	}

	/**
	 * With three failures the header and the open test's panel both offer Check now. screen.js binds each button to the
	 * checking span and the cancel button in its own parent, and to the notice as that parent's next sibling; pin that.
	 */
	public function test_failing_test_has_one_check_set_per_block() {
		$id   = $this->make(
			array(
				'state'      => 'waiting',
				'fail_count' => 3,
				'last_error' => '500',
			)
		);
		$_GET = array( 'test' => $id );
		$html = $this->render();
		$this->assertStringContainsString( 'The daily check has failed 3 times: 500', $html );

		$dom = new \DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8" ?><div>' . $html . '</div>' );
		libxml_clear_errors();
		$xpath   = new \DOMXPath( $dom );
		$buttons = $xpath->query( '//*[@data-perftitle-check]' );
		$this->assertSame( 2, $buttons->length );
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM's own property names are camelCase.
		foreach ( $buttons as $button ) {
			$block = $button->parentNode;
			$this->assertSame( 1, $xpath->query( './/*[@data-perftitle-checking]', $block )->length );
			$this->assertSame( 1, $xpath->query( './/*[@data-perftitle-cancel]', $block )->length );
			$next = $block->nextSibling;
			while ( $next && XML_ELEMENT_NODE !== $next->nodeType ) {
				$next = $next->nextSibling;
			}
			$this->assertInstanceOf( \DOMElement::class, $next );
			$this->assertTrue( $next->hasAttribute( 'data-perftitle-notice' ) );
		}
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	}

	public function test_email_box_on_the_list_off_by_default() {
		delete_option( 'perftitle_email_finished' );
		update_option( 'admin_email', 'owner@example.org' );
		$empty = $this->render();
		$this->assertMatchesRegularExpression( '/<input type="checkbox" data-perftitle-email\s*>/', $empty );
		$this->assertStringContainsString( 'Email me when a test finishes', $empty );
		$this->assertStringContainsString( 'Sent to owner@example.org when a result is ready: the verdict and a link, nothing else.', $empty );
		$this->assertLessThan( strpos( $empty, 'data-perftitle-email' ), strpos( $empty, 'id="perftitle-form"' ) );

		update_option( 'perftitle_email_finished', '1' );
		$this->make();
		$rows = $this->render();
		$this->assertSame( 1, $this->rows( $rows ) );
		$this->assertMatchesRegularExpression( '/data-perftitle-email\s+checked=\'checked\'/', $rows );
		$this->assertLessThan( strpos( $rows, 'data-colname="Page"' ), strpos( $rows, 'data-perftitle-email' ) );
	}

	public function test_email_box_escapes_or_explains_the_address() {
		add_filter( 'pre_option_admin_email', fn() => 'a&b<i>@example.org' );
		$this->assertStringContainsString( 'Sent to a&amp;b&lt;i&gt;@example.org when', $this->render() );
		remove_all_filters( 'pre_option_admin_email' );
		add_filter( 'pre_option_admin_email', '__return_empty_string' );
		$html = $this->render();
		remove_all_filters( 'pre_option_admin_email' );
		$this->assertStringContainsString( 'Your site has no administrator email address, so no email can be sent.', $html );
		$this->assertStringContainsString( 'data-perftitle-email', $html );
	}

	public function test_email_box_not_on_a_panel() {
		$_GET['test'] = $this->make();
		$html         = $this->render();
		$this->assertStringNotContainsString( 'data-perftitle-email', $html );
		$this->assertStringNotContainsString( 'Email me when a test finishes', $html );
	}
}

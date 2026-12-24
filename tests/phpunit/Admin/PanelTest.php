<?php
/**
 * The test panel (SPEC §8 F4, F5).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Admin;

use Performant\SeoTitleTesting\Admin\Panel;
use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Periods;
use Performant\SeoTitleTesting\Tests;
use Performant\SeoTitleTesting\Verdict;
use WP_UnitTestCase;

/**
 * Covers Admin\Panel and views/result.php.
 */
class PanelTest extends WP_UnitTestCase {

	private const NUMBERS = array(
		'page_base_clicks' => 100,
		'page_base_impr'   => 2500,
		'page_test_clicks' => 150,
		'page_test_impr'   => 2500,
		'rest_base_clicks' => 1000,
		'rest_base_impr'   => 50000,
		'rest_test_clicks' => 1000,
		'rest_test_impr'   => 50000,
		'page_base_pos'    => 5.0,
		'page_test_pos'    => 5.2,
	);

	public function set_up() {
		parent::set_up();
		Lifecycle::ensure();
		$GLOBALS['wpdb']->query( 'DELETE FROM `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		update_option( 'date_format', 'Y-m-d' );
		Periods::freeze( strtotime( '2026-03-05 20:00:00 UTC' ) );
	}

	public function tear_down() {
		Periods::freeze( null );
		parent::tear_down();
	}

	private function panel( array $fields ): string {
		$id = Tests::create(
			$fields + array(
				'post_id'        => 0,
				'url'            => 'https://example.org/a/',
				'original_title' => 'Old title',
				'test_title'     => 'New title',
				'length_days'    => 14,
				'state'          => 'waiting',
				'started_at'     => '2026-03-01 10:00:00',
				'baseline_start' => '2026-02-01',
				'baseline_end'   => '2026-02-14',
			)
		);
		ob_start();
		Panel::render( (array) Tests::get( $id ) );
		return (string) ob_get_clean();
	}

	public function test_waiting_counts_days_and_links() {
		$html = $this->panel(
			array(
				'seen_at'      => '2026-03-02 18:00:00',
				'inspect_link' => 'https://search.google.com/x',
			)
		);
		$this->assertStringContainsString( '(3 days)', $html );
		$this->assertStringContainsString( 'href="https://search.google.com/x"', $html );
		$this->assertStringContainsString( 'Check now', $html );
		$none = $this->panel( array( 'seen_at' => '2026-03-02 18:00:00' ) );
		$this->assertStringNotContainsString( 'Open in Search Console', $none );
		$this->assertStringContainsString( 'inspect the page&#039;s address', $none );
	}

	public function test_measuring_shows_the_crawl_day() {
		$html = $this->panel(
			array(
				'state'      => 'measuring',
				'crawl_at'   => '2026-03-05 06:30:00',
				'test_start' => '2026-03-06',
				'test_end'   => '2026-03-19',
			)
		);
		$this->assertStringContainsString( 'Google re-read the page on 2026-03-04.', $html );
		$this->assertStringContainsString( 'Measuring 2026-03-06 to 2026-03-19', $html );
		$this->assertStringContainsString( 'Check now', $html );
	}

	public function test_buttons_by_state() {
		$this->assertStringContainsString( 'Check title', $this->panel( array( 'state' => 'unconfirmed' ) ) );
		$this->assertStringNotContainsString( 'Check', $this->panel( array( 'state' => 'stopped' ) ) );
		$this->assertStringNotContainsString( 'Check now', $this->panel( array( 'state' => 'finished' ) ) );
	}

	public function test_failed_check_shows_why() {
		$html = $this->panel(
			array(
				'last_error' => 'Quota',
				'fail_count' => 1,
			)
		);
		$this->assertStringContainsString( 'The last check failed: Quota', $html );
	}

	private function finished( string $verdict, array $numbers = self::NUMBERS ): string {
		$result = Verdict::compute( $numbers );
		$this->assertSame( $verdict, $result['verdict'] );
		return $this->panel(
			array(
				'state'      => 'finished',
				'test_start' => '2026-03-06',
				'test_end'   => '2026-03-19',
			) + $numbers + $result
		);
	}

	public function test_result_in_order_with_limits() {
		$html  = $this->finished( 'higher' );
		$parts = array(
			'Higher click-through rate with the test title',
			'points higher than the rest of the site',
			'4.0%',
			'6.0%',
			'Left out: 19 days (2026-02-15 to 2026-03-05)',
			'Old title',
			Verdict::limits(),
		);
		$last  = -1;
		foreach ( $parts as $part ) {
			$at = strpos( $html, esc_html( $part ) );
			$this->assertNotFalse( $at, $part );
			$this->assertGreaterThan( $last, $at, $part );
			$last = $at;
		}
		$this->assertDoesNotMatchRegularExpression( '/\b(winner|winning|significant|proven|proves|guarantee\w*)\b/i', wp_strip_all_tags( $html ) );
	}

	public function test_position_moved_shows_no_difference() {
		$html = $this->finished( 'position-moved', array_merge( self::NUMBERS, array( 'page_test_pos' => 7.0 ) ) );
		$this->assertStringContainsString( esc_html( Verdict::limits() ), $html );
		$html = str_replace( esc_html( Verdict::limits() ), '', $html );
		$this->assertStringNotContainsString( 'points', $html );
		$this->assertStringNotContainsString( 'range', $html );
	}
}

<?php
/**
 * The criteria of SPEC F5, to the digit.
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests;

use Performant\SeoTitleTesting\Verdict;
use WP_UnitTestCase;

/**
 * Covers Verdict.
 */
class VerdictTest extends WP_UnitTestCase {

	private function numbers( array $over = array() ): array {
		return array_merge(
			array(
				'page_base_clicks' => 80,
				'page_base_impr'   => 2000,
				'page_test_clicks' => 120,
				'page_test_impr'   => 2000,
				'rest_base_clicks' => 1000,
				'rest_base_impr'   => 50000,
				'rest_test_clicks' => 1050,
				'rest_test_impr'   => 50000,
				'page_base_pos'    => 5.20,
				'page_test_pos'    => 5.40,
			),
			$over
		);
	}

	private function moved( float $a, float $b ): array {
		return array(
			'page_base_pos' => $a,
			'page_test_pos' => $b,
		);
	}

	private function run_row( array $over = array() ): array {
		$n = $this->numbers( $over );
		return array_merge( $n, Verdict::compute( $n ) );
	}

	public function test_higher() {
		$row = $this->run_row();
		$this->assertSame( 'higher', $row['verdict'] );
		$this->assertSame( 0.0190, $row['diff'] );
		$this->assertSame( "1.9 points higher than the rest of the site's change (range 0.5 to 3.3).", Verdict::text( $row ) );
	}

	public function test_unclear_with_90_clicks() {
		$row = $this->run_row( array( 'page_test_clicks' => 90 ) );
		$this->assertSame( 'unclear', $row['verdict'] );
		$this->assertSame( 'The range runs from −0.9 to 1.7 points, so it includes no change at all.', Verdict::text( $row ) );
	}

	public function test_lower() {
		$row = $this->run_row(
			array(
				'page_base_clicks' => 120,
				'page_test_clicks' => 80,
			)
		);
		$this->assertSame( 'lower', $row['verdict'] );
		$this->assertSame( -0.0210, $row['diff'] );
		$this->assertSame( "2.1 points lower than the rest of the site's change (range −3.5 to −0.7).", Verdict::text( $row ) );
	}

	public function test_rest_change_cancels_the_page_change() {
		$row = $this->run_row( array( 'rest_test_clicks' => 2000 ) );
		$this->assertSame( 0.0, $row['diff'] );
		$this->assertSame( 'unclear', $row['verdict'] );
	}

	public function test_too_little_has_no_numbers() {
		$row = $this->run_row( array( 'page_base_clicks' => 9 ) );
		$this->assertSame( 'too-little', $row['verdict'] );
		$this->assertNull( $row['diff'] );
		$this->assertNull( $row['diff_low'] );
		$this->assertNull( $row['diff_high'] );
	}

	public function test_no_data() {
		$row = $this->run_row( array( 'page_test_impr' => 0 ) );
		$this->assertSame( 'no-data', $row['verdict'] );
		$this->assertNull( $row['diff'] );
	}

	public function test_no_data_text_names_the_period() {
		$row = $this->run_row(
			array(
				'page_base_impr' => 0,
				'url'            => 'https://example.org/a/',
				'baseline_start' => '2026-02-16',
				'baseline_end'   => '2026-03-01',
				'test_start'     => '2026-03-03',
				'test_end'       => '2026-03-16',
			)
		);
		$this->assertStringContainsString( 'the 14 days before the test (', Verdict::text( $row ) );
		$row['page_base_impr'] = 2000;
		$row['page_test_impr'] = 0;
		$this->assertStringContainsString( 'the test period (', Verdict::text( $row ) );
	}

	public function test_too_little_in_the_rest_shows_the_rest_numbers() {
		$row = $this->run_row(
			array(
				'rest_base_clicks' => 2000,
				'rest_base_impr'   => 2005,
			)
		);
		$this->assertSame( 'too-little', $row['verdict'] );
		$this->assertStringContainsString( '2,000 clicks from 2,005 impressions before and 1,050 from 50,000 after', Verdict::text( $row ) );
	}

	public function test_zero_rest_impressions_does_not_divide_by_zero() {
		$row = $this->run_row(
			array(
				'rest_base_clicks' => 0,
				'rest_base_impr'   => 0,
			)
		);
		$this->assertSame( 'too-little', $row['verdict'] );
	}

	public function test_position_moved() {
		$this->assertSame( 'position-moved', $this->run_row( $this->moved( 6.20, 4.10 ) )['verdict'] );
		$this->assertSame( 'position-moved', $this->run_row( $this->moved( 3.10, 4.10 ) )['verdict'] );
		$this->assertSame( 'higher', $this->run_row( $this->moved( 5.20, 6.19 ) )['verdict'] );
	}

	public function test_position_moved_text() {
		$row = $this->run_row( $this->moved( 6.20, 4.10 ) );
		$this->assertSame( 'Average position went from 6.2 to 4.1. Click-through rate depends on position far more than on the title.', Verdict::text( $row ) );
	}

	public function test_tolerance_filter() {
		$filter  = static fn() => 3.0;
		add_filter( 'perftitle_position_tolerance', $filter );
		$verdict = $this->run_row( $this->moved( 6.20, 4.10 ) )['verdict'];
		remove_filter( 'perftitle_position_tolerance', $filter );
		$this->assertSame( 'higher', $verdict );
	}

	public function test_points_never_prints_a_negative_zero() {
		$this->assertSame( '0.0', Verdict::points( -0.0004 ) );
		$this->assertSame( '−0.1', Verdict::points( -0.0005 ) );
		$text = Verdict::text(
			array(
				'verdict'   => 'unclear',
				'diff_low'  => -0.0004,
				'diff_high' => 0.0150,
			)
		);
		$this->assertSame( 'The range runs from 0.0 to 1.5 points, so it includes no change at all.', $text );
	}

	public function test_labels() {
		$this->assertSame( 'No clear difference', Verdict::label( 'unclear' ) );
		$this->assertSame( 'Too little data to say', Verdict::label( 'too-little' ) );
	}

	public function test_limits_for_a_description_test_adds_the_spec_sentence() {
		$title = Verdict::limits();
		$this->assertSame( $title, Verdict::limits( 'title' ) );
		$this->assertStringEndsWith( 'Search Console does not report which title was shown.', $title );
		$this->assertSame( $title . ' Google often shows text of its own choosing instead of the meta description, so this change may not have been shown to searchers at all.', Verdict::limits( 'description' ) );
	}
}

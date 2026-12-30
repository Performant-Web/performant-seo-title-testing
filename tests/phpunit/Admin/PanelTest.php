<?php
/**
 * The test panel (SPEC §8 F4, F5).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Admin;

use Performant\SeoTitleTesting\Admin\Labels;
use Performant\SeoTitleTesting\Admin\Panel;
use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Periods;
use Performant\SeoTitleTesting\Tests;
use Performant\SeoTitleTesting\Tests\StringsTest;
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
		Lifecycle::migrate(); // Not ensure(): that trusts a stored version, and a test may leave one without its table.
		$GLOBALS['wpdb']->query( 'DELETE FROM `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		update_option( 'date_format', 'Y-m-d' );
		Periods::freeze( strtotime( '2026-03-05 20:00:00 UTC' ) );
	}

	public function tear_down() {
		Periods::freeze( null );
		parent::tear_down();
	}

	private function panel( array $fields ): string {
		return $this->render( $this->row( $fields ) );
	}

	/**
	 * Stores a test with these fields over the defaults and returns its row.
	 *
	 * @param array<string,mixed> $fields The fields that differ from the defaults.
	 * @return array<string,mixed>
	 */
	private function row( array $fields ): array {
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
		return (array) Tests::get( $id );
	}

	/**
	 * Renders the panel for a row.
	 *
	 * @param array<string,mixed> $row The row.
	 */
	private function render( array $row ): string {
		ob_start();
		Panel::render( $row );
		return (string) ob_get_clean();
	}

	public function test_posts_page_headline_is_labelled() {
		$fields = array(
			'post_type'  => 'page',
			'post_title' => 'Blog',
		);
		$blog   = self::factory()->post->create( $fields );
		$other  = self::factory()->post->create( $fields );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_for_posts', $blog );
		$row = $this->row( array( 'post_id' => $blog ) );
		$this->assertSame( 'Blog (posts page)', Labels::headline( $row ) );
		$this->assertStringContainsString( 'Blog (posts page)', $this->render( $row ) );
		$this->assertSame( 'Blog', Labels::headline( $this->row( array( 'post_id' => $other ) ) ) );
	}

	public function test_term_headline_is_the_archive_label() {
		$shoes = self::factory()->category->create( array( 'name' => 'Shoes' ) );
		$red   = self::factory()->tag->create( array( 'name' => 'Red' ) );
		$term  = array( 'object_type' => 'term' );
		$this->assertSame( 'Shoes (Category archive)', Labels::headline( $this->row( $term + array( 'post_id' => $shoes ) ) ) );
		$this->assertSame( 'Red (Tag archive)', Labels::headline( $this->row( $term + array( 'post_id' => $red ) ) ) );
		$gone = $this->row(
			array(
				'post_id'     => 987654,
				'object_type' => 'term',
				'url'         => 'https://example.org/category/gone/',
			)
		);
		$this->assertSame( 'https://example.org/category/gone/', Labels::headline( $gone ) );
	}

	public function test_term_kept_note_links_to_the_term_edit_screen() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$shoes = self::factory()->category->create( array( 'name' => 'Shoes' ) );
		$html  = $this->panel(
			array(
				'post_id'     => $shoes,
				'object_type' => 'term',
				'state'       => 'finished',
				'decision'    => 'kept',
				'applied'     => 1,
			)
		);
		$this->assertStringContainsString( 'Shoes (Category archive)', $html );
		$this->assertStringContainsString( 'href="' . esc_url( (string) get_edit_term_link( $shoes, 'category' ) ) . '">Edit the page', $html );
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
		return $this->finished_panel( $numbers );
	}

	/**
	 * The panel of a finished test with these numbers, without checking which verdict they give.
	 *
	 * @param array<string,int|float> $numbers The numbers.
	 */
	private function finished_panel( array $numbers ): string {
		return $this->panel(
			array(
				'state'      => 'finished',
				'test_start' => '2026-03-06',
				'test_end'   => '2026-03-19',
			) + $numbers + Verdict::compute( $numbers )
		);
	}

	/**
	 * One set of numbers for each verdict of F5 (the six of Verdict::label()).
	 *
	 * @return array<string,array{0:string,1:array<string,int|float>}>
	 */
	public function verdict_numbers(): array {
		return array(
			'higher'         => array( 'higher', self::NUMBERS ),
			'lower'          => array( 'lower', array_merge( self::NUMBERS, array( 'page_test_clicks' => 50 ) ) ),
			'unclear'        => array( 'unclear', array_merge( self::NUMBERS, array( 'page_test_clicks' => 105 ) ) ),
			'position-moved' => array( 'position-moved', array_merge( self::NUMBERS, array( 'page_test_pos' => 7.0 ) ) ),
			'too-little'     => array( 'too-little', array_merge( self::NUMBERS, array( 'page_test_clicks' => 5 ) ) ),
			'no-data'        => array( 'no-data', array_merge( self::NUMBERS, array( 'page_base_impr' => 0 ) ) ),
		);
	}

	/**
	 * Every verdict's panel has the limits paragraph and no forbidden word (SPEC §6.1).
	 *
	 * @dataProvider verdict_numbers
	 *
	 * @param string                  $verdict The verdict the numbers give.
	 * @param array<string,int|float> $numbers The numbers.
	 */
	public function test_every_verdict_panel_has_limits_and_no_forbidden_word( string $verdict, array $numbers ) {
		$html = $this->finished( $verdict, $numbers );
		$this->assertStringContainsString( esc_html( Verdict::limits() ), $html );
		$this->assertDoesNotMatchRegularExpression( StringsTest::WORDS, wp_strip_all_tags( $html ) );
	}

	public function test_higher_sentence_matches_spec_example() {
		// SPEC F5 worked example: d is 0.0190, range 0.5 to 3.3 points.
		$html = $this->finished(
			'higher',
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
			)
		);
		$this->assertStringContainsString( esc_html( "1.9 points higher than the rest of the site's change (range 0.5 to 3.3)." ), $html );
	}

	public function test_one_panel_within_query_budget() {
		// A prior test makes the panel read our table (the restore button's title, Panel::title_after_restore).
		$prior = $this->row( array() );
		$row   = $this->row(
			array(
				'state'         => 'finished',
				'test_start'    => '2026-03-06',
				'test_end'      => '2026-03-19',
				'applied'       => 1,
				'prior_test_id' => (int) $prior['id'],
			) + self::NUMBERS + Verdict::compute( self::NUMBERS )
		);
		// Counted through the query filter: it needs no global query log, so nothing is left on for later tests.
		$log   = array();
		$count = function ( $sql ) use ( &$log ) {
			$log[] = $sql;
			return $sql;
		};
		add_filter( 'query', $count );
		$this->render( $row );
		remove_filter( 'query', $count );

		$ours = array_values(
			array_filter(
				$log,
				static function ( $sql ) {
					return false !== strpos( (string) $sql, Lifecycle::table() ) || false !== strpos( (string) $sql, 'perftitle_' );
				}
			)
		);
		$sqls = implode(
			' | ',
			array_map(
				static function ( $sql ) {
					return substr( (string) $sql, 0, 160 );
				},
				$ours
			)
		);
		// SPEC §10 ceiling of 8 queries of ours, applied to one panel (the 500-test screen is ScreenBudgetTest).
		$this->assertLessThanOrEqual( 8, count( $ours ), 'Queries of ours in one panel: ' . $sqls );
		$this->assertGreaterThan( 0, count( $ours ), 'No statement matched our table; the count would pass for the wrong reason. Statements: ' . implode( ' | ', $log ) );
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

	public function test_daily_numbers_button_is_for_a_finished_test_only() {
		update_option( 'perftitle_google_key', 'k' );
		update_option( 'perftitle_google_property', 'p' );
		$text = 'Connect Search Console to see the daily numbers. The stored result is unchanged.';
		$html = $this->panel( array( 'state' => 'finished' ) );
		$this->assertStringContainsString( 'data-perftitle-chart-button', $html );
		$this->assertStringContainsString( 'Show daily numbers', $html );
		$this->assertStringNotContainsString( $text, $html );
		delete_option( 'perftitle_google_property' );
		$html = $this->panel( array( 'state' => 'finished' ) );
		$this->assertStringNotContainsString( 'data-perftitle-chart-button', $html );
		$this->assertStringContainsString( $text, $html );
		update_option( 'perftitle_google_property', 'p' );
		foreach ( array( 'measuring', 'unconfirmed', 'stopped' ) as $state ) {
			$html = $this->panel( array( 'state' => $state ) );
			$this->assertStringNotContainsString( 'data-perftitle-chart', $html, $state );
			$this->assertStringNotContainsString( $text, $html, $state );
		}
	}

	public function test_finished_description_panel_has_the_description_sentence() {
		$html = $this->panel(
			array(
				'kind'       => 'description',
				'state'      => 'finished',
				'test_start' => '2026-03-06',
				'test_end'   => '2026-03-19',
			) + self::NUMBERS + Verdict::compute( self::NUMBERS )
		);
		$this->assertStringContainsString( esc_html( Verdict::limits( 'description' ) ), $html );
		$this->assertStringContainsString( 'Original description', $html );
		$this->assertDoesNotMatchRegularExpression( StringsTest::WORDS, wp_strip_all_tags( $html ) );
		$title = $this->finished_panel( self::NUMBERS );
		$this->assertStringNotContainsString( 'meta description', $title );
		$this->assertStringContainsString( 'Original title', $title );
	}

	public function test_unconfirmed_description_reads_description_not_showing_yet() {
		$html = $this->panel(
			array(
				'kind'  => 'description',
				'state' => 'unconfirmed',
			)
		);
		$this->assertStringContainsString( 'Description not showing yet', $html );
		$this->assertStringNotContainsString( 'Title not showing yet', $html );
		$this->assertStringContainsString( 'Title not showing yet', $this->panel( array( 'state' => 'unconfirmed' ) ) );
	}

	public function test_kept_description_shows_copy_and_the_description_note() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$post = self::factory()->post->create();
		$kept = array(
			'post_id'  => $post,
			'state'    => 'finished',
			'decision' => 'kept',
			'applied'  => 1,
		);
		$html = $this->panel(
			$kept + array(
				'kind'       => 'description',
				'test_title' => 'New text',
			)
		);
		$this->assertStringContainsString( 'data-perftitle-copy="New text"', $html );
		$this->assertStringContainsString( 'This description is shown while the plugin is active. To make it permanent, copy it into your SEO plugin&#039;s meta description field for this page, then press Stop applying this description.', $html );
		$this->assertStringContainsString( '>Stop applying this description<', $html );
		$title = $this->panel( $kept );
		$this->assertStringContainsString( 'This title is shown while the plugin is active.', $title );
		$this->assertStringContainsString( '>Stop applying this title<', $title );
	}
}

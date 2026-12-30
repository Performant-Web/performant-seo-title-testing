<?php
/**
 * Uninstall on a site and across a network, honouring "Keep data" (SPEC §9, §14; Must never 5, 8).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests;

use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Tests;
use WP_UnitTestCase;

/**
 * Covers uninstall.php and Lifecycle::uninstall() / uninstall_site().
 */
class UninstallTest extends WP_UnitTestCase {

	private const ALWAYS_GONE = array( 'perftitle_google_key', 'perftitle_google_property', 'perftitle_state', 'perftitle_keep_data' );
	private const KEPT        = array( 'perftitle_applied', 'perftitle_db_version', 'perftitle_events' );

	/**
	 * Seed everything the plugin stores on the current site, as the components do.
	 *
	 * @param bool $keep Whether "Keep data" is ticked.
	 * @return int[] The two posts carrying an applied title (a term carries one too).
	 */
	private function seed( bool $keep ): array {
		global $wpdb;
		$this->assertTrue( Lifecycle::migrate() ); // Not ensure(): see the other tests' set_up.
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Lifecycle::table(),
			array(
				'post_id'        => 1,
				'url'            => 'https://example.org/a/',
				'original_title' => 'Old',
				'test_title'     => 'New',
				'length_days'    => 28,
				'state'          => 'measuring',
				'started_at'     => '2026-12-01 00:00:00',
				'baseline_start' => '2026-11-01',
				'baseline_end'   => '2026-11-28',
			)
		);
		$posts = self::factory()->post->create_many( 2 );
		foreach ( $posts as $post_id ) {
			add_post_meta( $post_id, '_perftitle_title', array( 'title' => 'New' ) );
			add_post_meta( $post_id, '_perftitle_description', array( 'description' => 'New text' ) );
			add_post_meta( $post_id, '_other_plugin', 'theirs' );
		}
		$term = self::factory()->term->create();
		add_term_meta( $term, '_perftitle_title', array( 'title' => 'New' ) );
		add_term_meta( $term, '_other_plugin', 'theirs' );
		update_option( 'perftitle_applied', 5 );
		update_option( 'perftitle_events', array( array( 'kind' => 'started' ) ), false );
		update_option( 'perftitle_google_key', '{"private_key":"secret"}', false );
		update_option( 'perftitle_google_property', 'sc-domain:example.org', false );
		update_option( 'perftitle_state', '{}', false );
		update_option( 'perftitle_later_issue', 'x', false );
		set_transient( 'perftitle_google_token', 'token', 3600 );
		set_transient( 'perftitle_other', 'x', 3600 );
		if ( $keep ) {
			update_option( 'perftitle_keep_data', 1, false );
		}
		wp_schedule_event( time() + 60, 'daily', 'perftitle_daily_check' );
		return $posts;
	}

	/**
	 * Include uninstall.php as WordPress does.
	 */
	private function run_uninstall(): void {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'performant-seo-title-testing/performant-seo-title-testing.php' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own name.
		}
		include dirname( __DIR__, 2 ) . '/uninstall.php';
	}

	/**
	 * Every row that is not ours: options (but WordPress's cron list, which held our event) and post meta.
	 *
	 * @return array<string, mixed>
	 */
	private function others(): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		return array(
			'options'  => $wpdb->get_results( "SELECT * FROM {$wpdb->options} WHERE option_name NOT LIKE '%perftitle%' AND option_name <> 'cron' ORDER BY option_id", ARRAY_A ),
			'postmeta' => $wpdb->get_results( "SELECT * FROM {$wpdb->postmeta} WHERE meta_key NOT IN ( '_perftitle_title', '_perftitle_description' ) ORDER BY meta_id", ARRAY_A ),
			'termmeta' => $wpdb->get_results( "SELECT * FROM {$wpdb->termmeta} WHERE meta_key <> '_perftitle_title' ORDER BY meta_id", ARRAY_A ),
		);
		// phpcs:enable
	}

	/**
	 * Names of this site's options and transients that contain `perftitle`.
	 *
	 * @return string[]
	 */
	private function our_options(): array {
		global $wpdb;
		return $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '%perftitle%' ORDER BY option_name" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * How many `_perftitle_title` and `_perftitle_description` rows this site has, post meta and term meta together.
	 */
	private function meta_rows(): int {
		global $wpdb;
		$posts = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key IN ( '_perftitle_title', '_perftitle_description' )" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $posts + (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->termmeta} WHERE meta_key = '_perftitle_title'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Rows in this site's table, or -1 when it is gone.
	 */
	private function table_rows(): int {
		global $wpdb;
		Tests::forget(); // Uninstall ran in a request of its own in real life.
		return Lifecycle::table_exists() ? (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . Lifecycle::table() . '`' ) : -1; // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Assert this site was cleaned by its own setting.
	 *
	 * @param bool $keep Whether "Keep data" was ticked.
	 */
	private function assert_cleaned( bool $keep ): void {
		wp_cache_flush();
		$this->assertFalse( wp_next_scheduled( 'perftitle_daily_check' ) );
		if ( $keep ) {
			$this->assertSame( 1, $this->table_rows() );
			$this->assertSame( 5, $this->meta_rows() );
			$this->assertSame( self::KEPT, $this->our_options() );
			return;
		}
		$this->assertSame( -1, $this->table_rows() );
		$this->assertSame( 0, $this->meta_rows() );
		$this->assertSame( array(), $this->our_options() );
	}

	public function test_keep_data_off_removes_everything_and_the_leftover_scan_is_empty() {
		$this->seed( false );
		$this->run_uninstall();
		$this->assert_cleaned( false );

		ob_start();
		include dirname( __DIR__ ) . '/e2e/fixtures/leftovers.php';
		$this->assertSame( '[]', ob_get_clean() );
	}

	/**
	 * Action Scheduler has no call to delete a group, and QUALITY §3.1 scans its groups for our prefix: the
	 * `perftitle` row we made goes, whatever "Keep data" says, and another plugin's group stays.
	 */
	public function test_our_action_scheduler_group_goes_and_another_one_stays() {
		global $wpdb;
		$groups = $wpdb->prefix . 'actionscheduler_groups';
		$wpdb->query( "CREATE TEMPORARY TABLE `{$groups}` ( group_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, slug VARCHAR(255) NOT NULL, PRIMARY KEY (group_id) )" ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "INSERT INTO `{$groups}` (slug) VALUES ('perftitle'), ('woocommerce')" ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		foreach ( array( false, true ) as $keep ) {
			$this->seed( $keep );
			$this->run_uninstall();
			$this->assertSame( array( 'woocommerce' ), $wpdb->get_col( "SELECT slug FROM `{$groups}`" ), 'keep ' . (int) $keep ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "INSERT INTO `{$groups}` (slug) VALUES ('perftitle')" ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$wpdb->query( "DROP TEMPORARY TABLE `{$groups}`" ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public function test_keep_data_on_keeps_the_table_meta_and_three_options_but_never_the_key() {
		$this->seed( true );
		$this->run_uninstall();
		$this->assert_cleaned( true );
		foreach ( self::ALWAYS_GONE as $option ) {
			$this->assertFalse( get_option( $option ), $option );
		}
		$this->assertFalse( get_transient( 'perftitle_google_token' ) );
		$this->assertSame( '5', (string) get_option( 'perftitle_applied' ) );
	}

	public function test_other_options_and_post_meta_are_byte_identical() {
		foreach ( array( false, true ) as $keep ) {
			$this->seed( $keep );
			$before = $this->others();
			$this->run_uninstall();
			$this->assertSame( $before, $this->others() );
		}
	}

	public function test_a_network_cleans_each_site_by_its_own_setting() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only (the multisite run of bin/check).' );
		}
		$sites = array( get_current_blog_id(), self::factory()->blog->create(), self::factory()->blog->create() );
		foreach ( $sites as $i => $site ) {
			switch_to_blog( $site );
			$this->seed( 1 === $i );
			restore_current_blog();
		}
		update_site_option( 'perftitle_deactivated_at', '2026-12-01 00:00:00' );

		$this->run_uninstall();

		foreach ( $sites as $i => $site ) {
			switch_to_blog( $site );
			$this->assert_cleaned( 1 === $i );
			restore_current_blog();
		}
		$this->assertFalse( get_site_option( 'perftitle_deactivated_at' ) );
	}

	public function test_a_cleaned_network_is_not_walked_and_the_mark_is_deleted() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only (the multisite run of bin/check).' );
		}
		$site = self::factory()->blog->create();
		switch_to_blog( $site );
		$this->seed( false );
		$before = $this->our_options();
		restore_current_blog();
		update_site_option( 'perftitle_cleaned', 1 );

		$this->run_uninstall();

		switch_to_blog( $site );
		wp_cache_flush();
		$this->assertSame( $before, $this->our_options() );
		$this->assertSame( 1, $this->table_rows() );
		$this->assertSame( 5, $this->meta_rows() );
		restore_current_blog();
		$this->assertFalse( get_site_option( 'perftitle_cleaned' ) );
	}
}

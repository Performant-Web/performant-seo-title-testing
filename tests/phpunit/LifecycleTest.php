<?php
/**
 * The table per site, its version and its failure state (SPEC §9, §14).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests;

use Performant\SeoTitleTesting\Core\Events;
use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Tests;
use Performant\SeoTitleTesting\Title\Store;
use WP_UnitTestCase;

/**
 * Covers Lifecycle.
 */
class LifecycleTest extends WP_UnitTestCase {

	/**
	 * Drop the table and the options, as before activation. Temporary tables are dropped with DROP TEMPORARY.
	 */
	private function reset_site(): void {
		global $wpdb;
		$wpdb->query( 'DROP TEMPORARY TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		Tests::forget();
		delete_option( Lifecycle::VERSION_OPTION );
		delete_option( Lifecycle::STATE_OPTION );
	}

	public function set_up() {
		parent::set_up();
		$this->reset_site();
	}

	public function test_activation_creates_the_table_indexes_and_version() {
		global $wpdb;
		Lifecycle::activate( false );

		$columns = $wpdb->get_col( 'SHOW COLUMNS FROM `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		$this->assertCount( 39, $columns );
		$this->assertContains( 'fail_count', $columns );

		$indexes = array_unique( $wpdb->get_col( 'SHOW INDEX FROM `' . Lifecycle::table() . '`', 2 ) ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		sort( $indexes );
		$this->assertSame( array( 'PRIMARY', 'applied', 'decision', 'post_id', 'started_at', 'state' ), $indexes );

		$this->assertSame( '1', (string) get_option( Lifecycle::VERSION_OPTION ) );
		$sql      = $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Lifecycle::VERSION_OPTION );
		$autoload = $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		$this->assertContains( $autoload, array( 'yes', 'on', 'auto', 'auto-on' ) );
	}

	public function test_migrate_again_changes_nothing() {
		Lifecycle::activate( false );
		$this->assertTrue( Lifecycle::migrate() );
		$this->assertTrue( Lifecycle::ensure() );
		$this->assertSame( '1', (string) get_option( Lifecycle::VERSION_OPTION ) );
	}

	public function test_a_failed_create_stores_table_error_and_a_later_success_clears_it() {
		$breaker = static function ( $query ) {
			return 1 === preg_match( '/^\s*CREATE\s+(TEMPORARY\s+)?TABLE/i', $query ) ? 'CREATE TABLE broken (' : $query;
		};
		add_filter( 'query', $breaker, 99 );
		$this->assertFalse( Lifecycle::ensure() );
		remove_filter( 'query', $breaker, 99 );

		$state = json_decode( (string) get_option( Lifecycle::STATE_OPTION ), true );
		$this->assertNotEmpty( $state['table_error']['message'] );
		$this->assertNotEmpty( $state['table_error']['time'] );

		$this->assertTrue( Lifecycle::ensure() );
		$state = json_decode( (string) get_option( Lifecycle::STATE_OPTION ), true );
		$this->assertArrayNotHasKey( 'table_error', $state );
	}

	public function test_network_activation_creates_no_table() {
		Lifecycle::activate( true );
		$this->assertFalse( Lifecycle::table_exists() );
		$this->assertTrue( Lifecycle::ensure() );
		$this->assertTrue( Lifecycle::table_exists() );
	}

	public function test_ensure_migrates_when_the_stored_version_is_behind() {
		Lifecycle::activate( false );
		update_option( Lifecycle::VERSION_OPTION, 0 );

		$this->assertTrue( Lifecycle::ensure() );
		$this->assertSame( (string) Lifecycle::DB_VERSION, (string) get_option( Lifecycle::VERSION_OPTION ) );
	}

	public function test_a_new_site_gets_its_table_and_loses_it_when_deleted() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$site_id = wp_insert_site(
			array(
				'domain' => 'lifecycle.example.org',
				'path'   => '/',
			)
		);
		$this->assertIsInt( $site_id );
		switch_to_blog( $site_id );
		$this->assertTrue( Lifecycle::table_exists() );
		restore_current_blog();

		wp_delete_site( $site_id );
		switch_to_blog( $site_id );
		$this->assertFalse( Lifecycle::table_exists() );
		restore_current_blog();
	}

	public function test_activation_stops_a_running_test_as_deactivated_and_leaves_the_meta() {
		Lifecycle::activate( false );
		$post = self::factory()->post->create();
		Store::set( $post, 'New' );
		$id = Tests::create(
			array(
				'post_id'        => $post,
				'url'            => 'https://example.org/a/',
				'original_title' => 'Old',
				'test_title'     => 'New',
				'length_days'    => 14,
				'state'          => Tests::MEASURING,
				'baseline_start' => '2026-05-01',
				'baseline_end'   => '2026-05-14',
			)
		);
		delete_option( 'perftitle_events' );

		Lifecycle::activate( false );

		$row = Tests::get( $id );
		$this->assertSame( 'stopped', $row['state'] );
		$this->assertSame( 'deactivated', $row['stop_reason'] );
		$this->assertNotEmpty( $row['finished_at'] );
		$this->assertSame( 'New', get_post_meta( $post, '_perftitle_title', true )['title'] );
		$this->assertSame( 1, Events::count( 'title_change' ) );
		$this->assertSame( 'stopped', Events::last( 1 )[0]['data']['action'] );
	}

	public function test_activation_recounts_the_applied_titles() {
		$one = self::factory()->post->create();
		$two = self::factory()->post->create();
		add_post_meta(
			$one,
			'_perftitle_title',
			array(
				'post_id' => $one,
				'title'   => 'A',
			)
		);
		add_post_meta(
			$two,
			'_perftitle_title',
			array(
				'post_id' => $two,
				'title'   => 'B',
			)
		);
		update_option( 'perftitle_applied', 0, true );

		Lifecycle::activate( false );

		$this->assertSame( 2, (int) get_option( 'perftitle_applied' ) );
	}
}

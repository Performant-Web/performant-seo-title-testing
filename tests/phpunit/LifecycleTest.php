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
		$this->assertCount( 41, $columns );
		$this->assertContains( 'object_type', $columns );
		$this->assertContains( 'kind', $columns );
		$this->assertContains( 'fail_count', $columns );

		$indexes = array_unique( $wpdb->get_col( 'SHOW INDEX FROM `' . Lifecycle::table() . '`', 2 ) ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		sort( $indexes );
		$this->assertSame( array( 'PRIMARY', 'applied', 'decision', 'post_id', 'started_at', 'state' ), $indexes );

		$this->assertSame( '2', (string) get_option( Lifecycle::VERSION_OPTION ) );
		$sql      = $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Lifecycle::VERSION_OPTION );
		$autoload = $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		$this->assertContains( $autoload, array( 'yes', 'on', 'auto', 'auto-on' ) );
	}

	public function test_migrate_again_changes_nothing() {
		Lifecycle::activate( false );
		$this->assertTrue( Lifecycle::migrate() );
		$this->assertTrue( Lifecycle::ensure() );
		$this->assertSame( '2', (string) get_option( Lifecycle::VERSION_OPTION ) );
	}

	/**
	 * Turn the table into the v0.2 one (no object_type, no kind) holding three rows, at version 1.
	 *
	 * @param string[] $drop The v0.3 columns to drop.
	 */
	private function make_v02_table( array $drop = array( 'object_type', 'kind' ) ): void {
		global $wpdb;
		Lifecycle::activate( false );
		foreach ( $drop as $column ) {
			$wpdb->query( 'ALTER TABLE `' . Lifecycle::table() . '` DROP COLUMN ' . $column ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		}
		foreach ( array( 1, 2, 3 ) as $post_id ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				Lifecycle::table(),
				array(
					'post_id'        => $post_id,
					'url'            => 'https://example.org/' . $post_id . '/',
					'original_title' => 'Old',
					'test_title'     => 'New',
					'length_days'    => 28,
					'state'          => 'finished',
					'started_at'     => '2026-11-01 00:00:00',
					'baseline_start' => '2026-10-01',
					'baseline_end'   => '2026-10-28',
				)
			);
		}
		update_option( Lifecycle::VERSION_OPTION, 1, true );
		Tests::forget();
	}

	/**
	 * Count the ALTER TABLE queries run while the callback runs.
	 *
	 * @param callable $run The code to watch.
	 */
	private function alters( callable $run ): int {
		$count   = 0;
		$counter = static function ( $query ) use ( &$count ) {
			$count += (int) preg_match( '/^\s*ALTER\s+TABLE/i', $query );
			return $query;
		};
		add_filter( 'query', $counter );
		$run();
		remove_filter( 'query', $counter );
		return $count;
	}

	public function test_a_v02_table_gains_object_type_and_kind_once_and_its_rows_read_post_and_title() {
		global $wpdb;
		$this->make_v02_table();

		$this->assertSame( 2, $this->alters( array( Lifecycle::class, 'migrate' ) ) );
		$types = $wpdb->get_col( 'SELECT object_type FROM `' . Lifecycle::table() . '` ORDER BY id' ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		$this->assertSame( array( 'post', 'post', 'post' ), $types );
		$kinds = $wpdb->get_col( 'SELECT kind FROM `' . Lifecycle::table() . '` ORDER BY id' ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		$this->assertSame( array( 'title', 'title', 'title' ), $kinds );
		$this->assertSame( '2', (string) get_option( Lifecycle::VERSION_OPTION ) );

		$before = $wpdb->get_results( 'SELECT * FROM `' . Lifecycle::table() . '` ORDER BY id', ARRAY_A ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		$this->assertSame( 0, $this->alters( array( Lifecycle::class, 'migrate' ) ) );
		$this->assertSame( $before, $wpdb->get_results( 'SELECT * FROM `' . Lifecycle::table() . '` ORDER BY id', ARRAY_A ) ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		$this->assertSame( '2', (string) get_option( Lifecycle::VERSION_OPTION ) );
	}

	public function test_a_table_with_object_type_at_version_one_gains_only_kind() {
		global $wpdb;
		$this->make_v02_table( array( 'kind' ) );

		$alters = array();
		$watch  = static function ( $query ) use ( &$alters ) {
			if ( preg_match( '/^\s*ALTER\s+TABLE/i', $query ) ) {
				$alters[] = $query;
			}
			return $query;
		};
		add_filter( 'query', $watch );
		Lifecycle::migrate();
		remove_filter( 'query', $watch );

		$this->assertCount( 1, $alters );
		$this->assertStringContainsString( 'ADD COLUMN kind', $alters[0] );
		$this->assertSame( array( 'title', 'title', 'title' ), $wpdb->get_col( 'SELECT kind FROM `' . Lifecycle::table() . '` ORDER BY id' ) ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		$this->assertSame( '2', (string) get_option( Lifecycle::VERSION_OPTION ) );
		$this->assertSame( 0, $this->alters( array( Lifecycle::class, 'migrate' ) ) );
	}

	public function test_a_fresh_install_has_object_type_and_step_two_adds_nothing() {
		global $wpdb;
		$this->assertSame( 0, $this->alters( array( Lifecycle::class, 'ensure' ) ) );
		$this->assertSame( '2', (string) get_option( Lifecycle::VERSION_OPTION ) );
		$this->assertSame( 'object_type', $wpdb->get_var( 'SHOW COLUMNS FROM `' . Lifecycle::table() . "` LIKE 'object_type'" ) ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		$this->assertSame( 'kind', $wpdb->get_var( 'SHOW COLUMNS FROM `' . Lifecycle::table() . "` LIKE 'kind'" ) ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
	}

	public function test_a_failed_alter_keeps_version_one_and_records_table_error() {
		$this->make_v02_table();
		$breaker = static function ( $query ) {
			return 1 === preg_match( '/^\s*ALTER\s+TABLE/i', $query ) ? 'ALTER TABLE broken (' : $query;
		};
		add_filter( 'query', $breaker, 99 );
		$this->assertFalse( Lifecycle::migrate() );
		remove_filter( 'query', $breaker, 99 );

		$this->assertSame( '1', (string) get_option( Lifecycle::VERSION_OPTION ) );
		$state = json_decode( (string) get_option( Lifecycle::STATE_OPTION ), true );
		$this->assertNotEmpty( $state['table_error']['message'] );
		$this->assertNotEmpty( $state['table_error']['time'] );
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
		$term = self::factory()->term->create();
		add_term_meta(
			$term,
			'_perftitle_title',
			array(
				'term_id' => $term,
				'title'   => 'C',
			)
		);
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

		$this->assertSame( 3, (int) get_option( 'perftitle_applied' ) );
	}
}

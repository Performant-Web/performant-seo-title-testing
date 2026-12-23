<?php
/**
 * What uninstall.php removes (SPEC §14).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests;

use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Title\Store;
use WP_UnitTestCase;

/**
 * Covers uninstall.php: everything with our prefix goes, other plugins' data stays.
 */
class UninstallTest extends WP_UnitTestCase {

	/**
	 * Run uninstall.php as WordPress does.
	 */
	private function uninstall(): void {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'performant-seo-title-testing/performant-seo-title-testing.php' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress's own constant.
		}
		require dirname( __DIR__, 2 ) . '/uninstall.php';
	}

	public function test_uninstall_removes_our_options_table_meta_and_schedules() {
		global $wpdb;
		Lifecycle::activate( false );
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, Store::META_KEY, 'A title' );
		update_option( 'perftitle_events', array( 'x' ) );
		update_option( 'perftitle_google_key', 'secret' );
		add_option( 'perftitle_lock_daily', time(), '', false );
		set_transient( 'perftitle_cache', 'x' );
		wp_schedule_event( time() + 60, 'daily', 'perftitle_daily_check' );
		wp_schedule_single_event( time() + 60, 'perftitle_job_step', array( 'recount' ) );
		update_option( 'other_plugin_option', 'keep' );
		update_post_meta( $post_id, '_other_plugin_meta', 'keep' );

		$this->uninstall();

		$left = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '%perftitle%'" ); // phpcs:ignore WordPress.DB
		$this->assertSame( array(), $left );
		$this->assertSame( '', get_post_meta( $post_id, Store::META_KEY, true ) );
		$this->assertFalse( Lifecycle::table_exists() );
		foreach ( (array) _get_cron_array() as $hooks ) {
			foreach ( array_keys( (array) $hooks ) as $hook ) {
				$this->assertStringNotContainsString( 'perftitle', (string) $hook );
			}
		}
		$this->assertSame( 'keep', get_option( 'other_plugin_option' ) );
		$this->assertSame( 'keep', get_post_meta( $post_id, '_other_plugin_meta', true ) );
	}
}

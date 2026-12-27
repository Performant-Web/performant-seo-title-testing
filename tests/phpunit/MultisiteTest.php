<?php
/**
 * Network deactivation, each site's catch-up, `cleanup --network` and the cleaned state (SPEC §14).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests;

use Performant\SeoTitleTesting\Admin\Screen;
use Performant\SeoTitleTesting\Cli;
use Performant\SeoTitleTesting\Jobs\DailyJob;
use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Tests;
use Performant\SeoTitleTesting\Title\Store;
use WP_UnitTestCase;

/**
 * Multisite only.
 */
class MultisiteTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only' );
		}
	}

	public function tear_down() {
		delete_site_option( 'perftitle_cleaned' );
		delete_site_option( 'perftitle_deactivated_at' );
		parent::tear_down();
	}

	/**
	 * Seed a measuring test on the current site.
	 *
	 * @return int The post id.
	 */
	private function seed(): int {
		Lifecycle::migrate(); // Not ensure(): that trusts a stored version, and a test may leave one without its table.
		$post = self::factory()->post->create();
		Store::set( $post, 'New' );
		Tests::create(
			array(
				'post_id'        => $post,
				'url'            => get_permalink( $post ),
				'original_title' => 'Old',
				'test_title'     => 'New',
				'state'          => Tests::MEASURING,
				'applied'        => 1,
				'length_days'    => 14,
				'baseline_start' => '2026-05-01',
				'baseline_end'   => '2026-05-14',
			)
		);
		wp_schedule_event( time() + 3600, 'daily', DailyJob::HOOK );
		return $post;
	}

	private function render(): string {
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	private function mark(): string {
		$state = json_decode( (string) get_option( 'perftitle_state', '' ), true );
		return is_array( $state ) ? (string) ( $state['caught_up_at'] ?? '' ) : '';
	}

	public function test_a_network_deactivation_is_caught_up_when_the_screen_opens() {
		$site = self::factory()->blog->create();
		switch_to_blog( $site );
		$post = $this->seed();
		restore_current_blog();

		Lifecycle::deactivate( true );
		$at = get_site_option( 'perftitle_deactivated_at' );
		$this->assertNotEmpty( $at );

		switch_to_blog( $site );
		$this->assertSame( Tests::MEASURING, Tests::running()['state'] );
		$this->render();
		$this->assertNull( Tests::running() );
		$rows = Tests::all( Tests::STOPPED );
		$this->assertSame( Tests::STOP_DEACTIVATED, $rows[0]['stop_reason'] );
		$this->assertNotEmpty( get_post_meta( $post, '_perftitle_title', true ) );
		$this->assertFalse( wp_next_scheduled( DailyJob::HOOK ) );
		$this->assertSame( $at, $this->mark() );
		$events = count( (array) get_option( 'perftitle_events', array() ) );

		$this->render();
		$this->assertCount( 1, Tests::all( Tests::STOPPED ) );
		$this->assertCount( $events, (array) get_option( 'perftitle_events', array() ) );
		restore_current_blog();
	}

	public function test_the_daily_hook_catches_a_site_up() {
		$site = self::factory()->blog->create();
		switch_to_blog( $site );
		$this->seed();
		restore_current_blog();
		Lifecycle::deactivate( true );

		switch_to_blog( $site );
		DailyJob::scheduled();
		$this->assertNull( Tests::running() );
		$this->assertNotSame( '', $this->mark() );
		restore_current_blog();
	}

	public function test_cleanup_then_the_cleaned_state() {
		$sites = array( get_current_blog_id(), self::factory()->blog->create(), self::factory()->blog->create() );
		foreach ( $sites as $i => $site ) {
			switch_to_blog( $site );
			$this->seed();
			update_option( 'perftitle_google_key', 'secret' );
			if ( 1 === $i ) {
				update_option( 'perftitle_keep_data', 1 );
			}
			restore_current_blog();
		}

		$cli = new Cli();
		$this->assertSame( 0, $cli->do_cleanup( array( 'network' => true ) )['code'] );
		$this->assertTrue( (bool) get_site_option( 'perftitle_cleaned' ) );
		foreach ( $sites as $i => $site ) {
			switch_to_blog( $site );
			wp_cache_flush();
			Tests::forget();
			$this->assertFalse( get_option( 'perftitle_google_key' ) );
			$this->assertSame( 1 === $i, Lifecycle::table_exists() );
			restore_current_blog();
		}
		$again = $cli->do_cleanup( array( 'network' => true ) );
		$this->assertSame( 0, $again['code'] );

		$this->assertFalse( Lifecycle::ensure() );
		$html = $this->render();
		$this->assertStringContainsString( 'data was removed from the network', $html );
		$this->assertStringNotContainsString( 'nav-tab', $html );

		$this->assertSame( 1, $cli->do_list( array() )['code'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		grant_super_admin( get_current_user_id() );
		$response = rest_do_request( new \WP_REST_Request( 'GET', '/performant-title/v1/status' ) );
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perftitle_cleaned', $response->get_data()['code'] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$response = rest_do_request( new \WP_REST_Request( 'GET', '/performant-title/v1/status' ) );
		$this->assertSame( 403, $response->get_status() );

		Lifecycle::activate( true );
		$this->assertFalse( get_site_option( 'perftitle_cleaned' ) );
	}
}

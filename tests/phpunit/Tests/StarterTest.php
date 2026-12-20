<?php
/**
 * F2 Start a test (SPEC §8).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Tests;

use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Periods;
use Performant\SeoTitleTesting\Tests;
use Performant\SeoTitleTesting\Tests\Starter;
use Performant\SeoTitleTesting\Title\Store;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers Tests\Starter.
 */
class StarterTest extends WP_UnitTestCase {

	/**
	 * Addresses requested, in order.
	 *
	 * @var string[]
	 */
	private $requests = array();

	/**
	 * Bodies to answer, one per request; the last repeats.
	 *
	 * @var array<int, mixed>
	 */
	private $bodies = array();

	public function set_up() {
		parent::set_up();
		Lifecycle::ensure();
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB
		update_option( 'perftitle_google_key', 'k' );
		update_option( 'perftitle_google_property', 'sc-domain:example.org' );
		Periods::freeze( strtotime( '2026-03-02 20:00:00 UTC' ) );
		$this->requests = array();
		add_filter( 'pre_http_request', array( $this, 'fake_http' ), 10, 3 );
	}

	public function tear_down() {
		Periods::freeze( null );
		remove_filter( 'pre_http_request', array( $this, 'fake_http' ), 10 );
		parent::tear_down();
	}

	public function fake_http( $pre, $args, $url ) {
		unset( $args );
		$i                = count( $this->requests );
		$this->requests[] = $url;
		$body             = $this->bodies[ min( $i, count( $this->bodies ) - 1 ) ] ?? '<title>Old Title &#8211; Site</title>';
		if ( $body instanceof WP_Error ) {
			return $body;
		}
		return array(
			'headers'  => array(),
			'body'     => $body,
			'response' => array(
				'code'    => 200,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}

	private function code( $result ): string {
		return is_wp_error( $result ) ? $result->get_error_code() : '';
	}

	public function test_preview_then_start() {
		$id           = self::factory()->post->create();
		$this->bodies = array( '<title>Old Title – Site</title>', '<title>Old Title – Site</title>', '<title>New Title</title>' );
		$preview      = Starter::preview( (string) $id );
		$this->assertSame( 'Old Title – Site', $preview['original_title'] );
		$row = Starter::start( (string) $id, 'New Title', 14 );
		$this->assertIsArray( $row );
		$this->assertSame( 'New Title', $row['test_title'] );
		$this->assertSame( 'Old Title – Site', $row['original_title'] );
		$this->assertSame( '14', (string) $row['length_days'] );
		$this->assertSame( 'waiting', $row['state'] );
		$this->assertNotEmpty( $row['seen_at'] );
		$this->assertSame( 'New Title', get_post_meta( $id, Store::META_KEY, true )['title'] );
		$this->assertSame( $id, get_post_meta( $id, Store::META_KEY, true )['post_id'] );
		$this->assertCount( 3, $this->requests );
		$this->assertSame( '2026-02-16', $row['baseline_start'] );
		$this->assertSame( '2026-03-01', $row['baseline_end'] );
	}

	public function test_bad_pages_make_no_request() {
		$draft    = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$password = self::factory()->post->create( array( 'post_password' => 'x' ) );
		$attach   = self::factory()->attachment->create();
		$posts    = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_for_posts', $posts );
		foreach ( array( (string) $draft, (string) $password, (string) $attach, (string) $posts, get_permalink( $posts ), 'https://other.example/x', '999999' ) as $page ) {
			$this->assertSame( 'perftitle_bad_page', $this->code( Starter::preview( $page ) ), $page );
			$this->assertSame( 'perftitle_bad_page', $this->code( Starter::start( $page, 'T', 14 ) ), $page );
		}
		$this->assertSame( array(), $this->requests );
		$this->assertNull( Tests::open() );
	}

	public function test_front_page_by_home_url() {
		$front = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front );
		foreach ( array( home_url(), home_url( '/' ) ) as $address ) {
			$result = Starter::preview( $address );
			$this->assertSame( trailingslashit( home_url() ), $result['url'] );
		}
	}

	public function test_not_testable() {
		$id           = self::factory()->post->create();
		$other        = self::factory()->post->create();
		$this->bodies = array( '<title>A</title><meta name="robots" content="noindex">' );
		$this->assertSame( 'This page asks search engines not to index it', Starter::preview( (string) $id )->get_error_message() );
		$this->bodies = array( '<title>A</title><link rel="canonical" href="' . get_permalink( $other ) . '">' );
		$error        = Starter::preview( (string) $id );
		$this->assertSame( 'perftitle_not_testable', $error->get_error_code() );
		$this->assertStringContainsString( get_permalink( $other ), $error->get_error_message() );
	}

	public function test_second_read_old_html_and_failure() {
		$id           = self::factory()->post->create();
		$this->bodies = array( '<title>Old</title>' );
		$row          = Starter::start( (string) $id, 'New', 14 );
		$this->assertSame( 'unconfirmed', $row['state'] );
		$this->assertSame( 'Old', $row['found_title'] );

		$this->bodies   = array( '<title>Old</title>', new WP_Error( 'http_request_failed', 'timed out' ) );
		$this->requests = array();
		Tests::update(
			(int) $row['id'],
			array(
				'decision'   => 'restored',
				'decided_at' => '2026-01-01 00:00:00',
			)
		);
		Periods::freeze( strtotime( '2026-06-02 20:00:00 UTC' ) );
		$row = Starter::start( (string) $id, 'Newer', 14 );
		$this->assertSame( 'unconfirmed', $row['state'] );
		$this->assertNotEmpty( $row['last_error'] );
		$this->assertSame( '0', (string) $row['fail_count'] );
	}

	public function test_open_test_and_not_connected() {
		$id = self::factory()->post->create();
		$this->assertIsArray( Starter::start( (string) $id, 'New', 14 ) );
		$before = get_post_meta( $id, Store::META_KEY, true );
		$this->assertSame( 'perftitle_test_open', $this->code( Starter::start( (string) $id, 'Other', 14 ) ) );
		$this->assertSame( $before, get_post_meta( $id, Store::META_KEY, true ) );
		delete_option( 'perftitle_google_key' );
		$this->assertSame( 'perftitle_not_connected', $this->code( Starter::start( (string) $id, 'Other', 14 ) ) );
	}

	public function test_too_soon() {
		$id = self::factory()->post->create();
		Tests::create(
			array(
				'post_id'    => $id,
				'decision'   => 'restored',
				'state'      => 'stopped',
				'started_at' => '2026-03-01 00:00:00',
				'decided_at' => '2026-03-20 18:00:00',
			)
		);
		Periods::freeze( strtotime( '2026-04-03 18:00:00 UTC' ) );
		$error = Starter::start( (string) $id, 'New', 14 );
		$this->assertSame( 'perftitle_too_soon', $error->get_error_code() );
		$this->assertSame( '2026-04-04', $error->get_error_data()['earliest'] );
		$this->assertSame( '2026-03-20', $error->get_error_data()['changed_on'] );
		Periods::freeze( strtotime( '2026-04-04 18:00:00 UTC' ) );
		$this->assertIsArray( Starter::start( (string) $id, 'New', 14 ) );
	}

	public function test_titles() {
		$id = self::factory()->post->create();
		$this->assertSame( 'perftitle_bad_title', $this->code( Starter::start( (string) $id, str_repeat( 'a', 256 ), 14 ) ) );
		$this->assertSame( 'perftitle_bad_title', $this->code( Starter::start( (string) $id, '   ', 14 ) ) );
		$this->assertSame( 'perftitle_same_title', $this->code( Starter::start( (string) $id, 'Old Title – Site', 14 ) ) );
		$this->assertSame( 'perftitle_bad_title', $this->code( Starter::start( (string) $id, str_repeat( 'é', 256 ), 14 ) ) );
		$row = Starter::start( (string) $id, 'Fish & <b>Chips</b>  "today"', 14 );
		$this->assertSame( 'Fish & Chips "today"', $row['test_title'] );
	}

	public function test_multibyte_255_accepted() {
		$id  = self::factory()->post->create();
		$row = Starter::start( (string) $id, str_repeat( 'é', 255 ), 14 );
		$this->assertIsArray( $row );
	}

	public function test_prior_test_handed_over() {
		$id    = self::factory()->post->create();
		$prior = Tests::create(
			array(
				'post_id'    => $id,
				'decision'   => 'kept',
				'state'      => 'finished',
				'applied'    => 1,
				'started_at' => '2025-12-01 00:00:00',
			)
		);
		$row   = Starter::start( (string) $id, 'New', 14 );
		$this->assertSame( (string) $prior, (string) $row['prior_test_id'] );
		$this->assertSame( '0', (string) Tests::get( $prior )['applied'] );
	}

	public function test_full() {
		add_filter( 'perftitle_max_tests', fn() => 1 );
		$id = self::factory()->post->create();
		Tests::create(
			array(
				'post_id'  => self::factory()->post->create(),
				'decision' => 'kept',
				'state'    => 'finished',
			)
		);
		$this->assertSame( 'perftitle_full', $this->code( Starter::start( (string) $id, 'New', 14 ) ) );
	}
}

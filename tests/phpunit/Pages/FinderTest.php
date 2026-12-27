<?php
/**
 * F10 Find pages (SPEC §8): Pages\Finder and POST /pages/find.
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Pages;

use Performant\SeoTitleTesting\Google\Client;
use Performant\SeoTitleTesting\Google\Token;
use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Pages\Finder;
use Performant\SeoTitleTesting\Periods;
use Performant\SeoTitleTesting\Tests;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers Finder::rows() and the route.
 */
class FinderTest extends WP_UnitTestCase {

	/**
	 * Requests made, as URLs.
	 *
	 * @var string[]
	 */
	private array $urls = array();

	/**
	 * Google's answer: status and body.
	 *
	 * @var array{0: int, 1: string}
	 */
	private array $google = array( 200, '{}' );

	public function set_up() {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
		Lifecycle::migrate(); // Not ensure(): that trusts a stored version, and a test may leave one without its table.
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB
		update_option( 'perftitle_google_key', 'k' );
		update_option( 'perftitle_google_property', 'sc-domain:example.org' );
		Periods::freeze( strtotime( '2026-03-02 20:00:00 UTC' ) );
		Token::cache( 'tok' );
		Tests::forget();
		$this->urls   = array();
		$this->google = array( 200, '{}' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				unset( $pre, $args );
				$this->urls[] = $url;
				return array(
					'headers'  => array(),
					'body'     => $this->google[1],
					'response' => array(
						'code'    => $this->google[0],
						'message' => '',
					),
					'cookies'  => array(),
				);
			},
			10,
			3
		);
	}

	public function tear_down() {
		Periods::freeze( null );
		Token::forget();
		delete_option( Lifecycle::STATE_OPTION );
		parent::tear_down();
	}

	/**
	 * Google-style rows for the permalinks, with falling clicks.
	 *
	 * @param string[] $urls Addresses.
	 * @return array<int, array{url: string, clicks: int, impressions: int}>
	 */
	private function rows_for( array $urls ): array {
		$rows = array();
		foreach ( $urls as $i => $url ) {
			$rows[] = array(
				'url'         => $url,
				'clicks'      => 100 - $i,
				'impressions' => 1000 - $i,
			);
		}
		return $rows;
	}

	private function post( array $args = array() ): int {
		return self::factory()->post->create( $args + array( 'post_title' => 'Page' ) );
	}

	public function test_untestable_rows_are_left_out_and_order_is_kept() {
		$a     = $this->post( array( 'post_title' => 'Alpha' ) );
		$draft = $this->post( array( 'post_status' => 'draft' ) );
		$b     = $this->post();
		$open  = $this->post();
		$c     = $this->post();
		Tests::create(
			array(
				'post_id' => $open,
				'url'     => get_permalink( $open ),
			)
		);
		Tests::forget();
		$urls  = array(
			get_permalink( $a ),
			get_permalink( $draft ),
			'https://elsewhere.example/x/',
			get_permalink( $open ),
			home_url( '/no-such-page/?utm=1' ),
			untrailingslashit( get_permalink( $a ) ),
			get_permalink( $b ),
			get_permalink( $c ),
		);
		$pages = Finder::rows( $this->rows_for( $urls ) );
		$this->assertSame( array( $a, $b, $c ), array_column( $pages, 'post_id' ) );
		$this->assertSame( 'Alpha', $pages[0]['headline'] );
		$this->assertSame( get_permalink( $a ), $pages[0]['url'] );
		$this->assertSame( array( 100, 1000 ), array( $pages[0]['clicks'], $pages[0]['impressions'] ) );
	}

	public function test_at_most_20_are_shown() {
		$urls = array();
		for ( $i = 0; $i < 30; $i++ ) {
			$urls[] = get_permalink( $this->post() );
		}
		$this->assertCount( 20, Finder::rows( $this->rows_for( $urls ) ) );
	}

	private function find(): \WP_REST_Response|\WP_Error {
		$response = rest_do_request( new WP_REST_Request( 'POST', '/performant-title/v1/pages/find' ) );
		return $response;
	}

	private function lab_rows( int $posts, int $total ): string {
		$rows = array();
		for ( $i = 0; $i < $total; $i++ ) {
			$url    = $i < $posts ? get_permalink( $this->post() ) : 'https://elsewhere.example/p' . $i . '/';
			$rows[] = array(
				'keys'        => array( $url ),
				'clicks'      => 100 - $i,
				'impressions' => 1000,
			);
		}
		return (string) wp_json_encode( array( 'rows' => $rows ) );
	}

	public function test_route_answers_pages_and_listed_with_one_google_call_and_stores_nothing() {
		$this->google = array( 200, $this->lab_rows( 30, 50 ) );
		$options      = wp_load_alloptions();
		global $wpdb;
		$meta    = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta}" ); // phpcs:ignore WordPress.DB
		$rows    = $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB
		$cron    = _get_cron_array();
		$added   = $wpdb->num_queries;
		$reply   = $this->find();
		$queries = $wpdb->num_queries - $added;
		$this->assertSame( 200, $reply->get_status() );
		$this->assertCount( 20, $reply->get_data()['pages'] );
		$this->assertSame( 50, $reply->get_data()['listed'] );
		$this->assertCount( 1, $this->urls );
		$this->assertStringStartsWith( Client::API, $this->urls[0] );
		$this->assertLessThanOrEqual( 120, $queries );
		$this->assertSame( $options, wp_load_alloptions() );
		$this->assertSame( $meta, $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta}" ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( $rows, $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::table() ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( $cron, _get_cron_array() );
	}

	public function test_no_rows_and_untestable_rows() {
		$this->google = array( 200, '{}' );
		$data         = $this->find()->get_data();
		$this->assertSame( array(), $data['pages'] );
		$this->assertSame( 0, $data['listed'] );
		$this->google = array( 200, $this->lab_rows( 0, 50 ) );
		$data         = $this->find()->get_data();
		$this->assertSame( array(), $data['pages'] );
		$this->assertSame( 50, $data['listed'] );
	}

	public function test_google_403_answers_502_and_sets_the_state() {
		$this->google = array( 403, '{"error":{"message":"no"}}' );
		$reply        = $this->find();
		$this->assertSame( 502, $reply->get_status() );
		$this->assertSame( 'perftitle_numbers_unavailable', $reply->get_data()['code'] );
		$this->assertStringStartsWith( 'Search Console numbers unavailable: ', $reply->get_data()['message'] );
		$this->assertArrayHasKey( Client::STATE_403, (array) json_decode( (string) get_option( Lifecycle::STATE_OPTION ), true ) );
	}

	public function test_google_500_answers_502_and_leaves_the_state() {
		$before       = get_option( Lifecycle::STATE_OPTION );
		$this->google = array( 500, '{}' );
		$this->assertSame( 502, $this->find()->get_status() );
		$this->assertSame( $before, get_option( Lifecycle::STATE_OPTION ) );
	}

	public function test_not_connected_answers_409_without_a_request() {
		delete_option( 'perftitle_google_property' );
		$reply = $this->find();
		$this->assertSame( 409, $reply->get_status() );
		$this->assertSame( 'perftitle_not_connected', $reply->get_data()['code'] );
		$this->assertSame( array(), $this->urls );
	}

	public function test_subscriber_and_visitor_are_refused_without_a_request() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->find()->get_status() );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->find()->get_status() );
		$this->assertSame( array(), $this->urls );
	}
}

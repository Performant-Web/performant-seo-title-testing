<?php
/**
 * The four Google routes (SPEC §9, §12 F1).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests;

use Performant\SeoTitleTesting\Google\Credentials;
use Performant\SeoTitleTesting\Google\Property;
use Performant\SeoTitleTesting\Google\Token;
use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Tests;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers the Google routes of Rest. Google is answered through pre_http_request.
 */
class RestGoogleTest extends WP_UnitTestCase {

	/**
	 * The generated private key.
	 *
	 * @var string
	 */
	private static string $private = '';

	/**
	 * URLs requested.
	 *
	 * @var string[]
	 */
	private array $urls = array();

	/**
	 * Token endpoint status.
	 *
	 * @var int
	 */
	private int $token_status = 200;

	/**
	 * What the sites call answers: status and body.
	 *
	 * @var array{0: int, 1: string}
	 */
	private array $sites = array( 200, '{"siteEntry":[]}' );

	public static function set_up_before_class() {
		parent::set_up_before_class();
		$pair = openssl_pkey_new( array( 'private_key_bits' => 2048 ) );
		openssl_pkey_export( $pair, self::$private );
	}

	public function set_up() {
		parent::set_up();
		Lifecycle::migrate(); // Not ensure(): that trusts a stored version, and a test may leave one without its table.
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB
		Property::disconnect();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->urls         = array();
		$this->token_status = 200;
		$this->sites        = array( 200, '{"siteEntry":[]}' );
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				unset( $pre, $args );
				$this->urls[] = $url;
				if ( Token::URL === $url ) {
					return $this->reply( $this->token_status, 200 === $this->token_status ? '{"access_token":"SECRET-TOKEN"}' : '{"error":"invalid_grant"}' );
				}
				return $this->reply( $this->sites[0], $this->sites[1] );
			},
			10,
			3
		);
	}

	public function tear_down() {
		remove_all_filters( 'pre_http_request' );
		Property::disconnect();
		parent::tear_down();
	}

	/**
	 * A fake response.
	 *
	 * @param int    $code HTTP status.
	 * @param string $body Body.
	 * @return array<string, mixed>
	 */
	private function reply( int $code, string $body ): array {
		return array(
			'headers'  => array(),
			'body'     => $body,
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Run a request.
	 *
	 * @param string               $method Method.
	 * @param string               $route  Route under /google.
	 * @param array<string, mixed> $params Body or query parameters.
	 * @return \WP_REST_Response
	 */
	private function call( string $method, string $route, array $params = array() ) {
		$request = new WP_REST_Request( $method, '/performant-title/v1/google/' . $route );
		$request->set_body_params( $params );
		return rest_do_request( $request );
	}

	private function key_json( array $override = array() ): string {
		return (string) wp_json_encode(
			$override + array(
				'type'         => 'service_account',
				'client_email' => 'bot@p.iam.gserviceaccount.com',
				'private_key'  => self::$private,
				'token_uri'    => Token::URL,
			)
		);
	}

	private function connect( array $sites ): void {
		$this->sites = array( 200, (string) wp_json_encode( array( 'siteEntry' => array_map( fn( $u ) => array( 'siteUrl' => $u ), $sites ) ) ) );
		$this->call( 'POST', 'key', array( 'key' => $this->key_json() ) );
	}

	public function test_a_valid_key_connects_and_the_answer_holds_no_secret() {
		$this->sites = array( 200, '{"siteEntry":[{"siteUrl":"sc-domain:' . wp_parse_url( home_url(), PHP_URL_HOST ) . '"}]}' );
		$response    = $this->call( 'POST', 'key', array( 'key' => $this->key_json() ) );
		$json        = (string) wp_json_encode( $response->get_data() );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'connected', $response->get_data()['state'] );
		$this->assertNotSame( '', get_option( 'perftitle_google_property' ) );
		$this->assertStringNotContainsString( 'private_key', $json );
		$this->assertStringNotContainsString( 'SECRET-TOKEN', $json );
		$this->assertStringNotContainsString( 'BEGIN', $json );
	}

	public function test_a_foreign_token_uri_is_refused_without_a_request() {
		$response = $this->call( 'POST', 'key', array( 'key' => $this->key_json( array( 'token_uri' => 'https://evil.test/token' ) ) ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( array(), $this->urls );
	}

	public function test_a_refused_token_stores_nothing() {
		$this->token_status = 400;
		$response           = $this->call( 'POST', 'key', array( 'key' => $this->key_json() ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perftitle_key_rejected', $response->get_data()['code'] );
		$this->assertFalse( Property::has_key() );
	}

	public function test_two_prefixes_offer_a_pick_and_only_a_matching_one_is_stored() {
		// The scheme follows the site (home_url() uses is_ssl()); a fixed http:// would never match an https site.
		$scheme = (string) wp_parse_url( home_url(), PHP_URL_SCHEME );
		update_option( 'home', $scheme . '://example.org/blog' );
		$home = $scheme . '://example.org/';
		$this->connect( array( $home, $home . 'blog/' ) );
		$this->assertSame( 'key_saved', Property::state() );
		$this->assertSame( 'pick', Property::step4()['code'] );

		$bad = $this->call( 'POST', 'property', array( 'siteUrl' => 'https://elsewhere.test/' ) );
		$this->assertSame( 400, $bad->get_status() );
		$this->assertSame( 'perftitle_bad_property', $bad->get_data()['code'] );

		$good = $this->call( 'POST', 'property', array( 'siteUrl' => $home ) );
		$this->assertSame( 200, $good->get_status() );
		$this->assertSame( $home, get_option( 'perftitle_google_property' ) );

		$this->assertSame( 409, $this->call( 'POST', 'property', array( 'siteUrl' => $home ) )->get_status() );
	}

	public function test_a_stored_key_refuses_another_before_any_request() {
		$this->connect( array( 'sc-domain:' . wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		$key        = get_option( 'perftitle_google_key' );
		$property   = get_option( 'perftitle_google_property' );
		$this->urls = array();
		$response   = $this->call( 'POST', 'key', array( 'key' => $this->key_json() ) );
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perftitle_has_key', $response->get_data()['code'] );
		$this->assertSame( $key, get_option( 'perftitle_google_key' ) );
		$this->assertSame( $property, get_option( 'perftitle_google_property' ) );
		$this->assertSame( array(), $this->urls );
	}

	public function test_api_disabled_is_stored_and_the_key_kept() {
		$this->sites = array( 403, '{"error":{"status":"PERMISSION_DENIED","details":[{"reason":"SERVICE_DISABLED"}]}}' );
		$response    = $this->call( 'POST', 'key', array( 'key' => $this->key_json() ) );
		$this->assertSame( 'api_disabled', $response->get_data()['step4']['code'] );
		$this->assertSame( 'api_disabled', Property::step4()['code'] );
		$this->assertTrue( Property::has_key() );
		$retry = $this->call( 'GET', 'properties' );
		$this->assertSame( 502, $retry->get_status() );
	}

	public function test_none_stores_the_home_and_the_email() {
		$this->connect( array( 'https://elsewhere.test/' ) );
		$this->assertSame( 'none', Property::step4()['code'] );
		$this->assertSame( 'bot@p.iam.gserviceaccount.com', Property::step4()['email'] );
		$this->assertSame( 200, $this->call( 'GET', 'properties' )->get_status() );
	}

	public function test_disconnect_stops_the_test_and_leaves_its_title() {
		$this->connect( array( 'sc-domain:' . wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		$post = self::factory()->post->create();
		update_post_meta( $post, '_perftitle_title', 'New' );
		$id = Tests::create(
			array(
				'post_id'        => $post,
				'url'            => 'https://example.org/a/',
				'original_title' => 'Old',
				'test_title'     => 'New',
				'length_days'    => 14,
				'baseline_start' => '2026-05-01',
				'baseline_end'   => '2026-05-14',
				'state'          => Tests::MEASURING,
			)
		);
		delete_option( 'perftitle_events' );
		Lifecycle::set_state( 'google_403', '2026-06-10 11:00:00' );
		Lifecycle::set_state( 'google_429', '2026-06-10 11:00:00' );

		$response = $this->call( 'DELETE', 'key' );
		$state    = (string) get_option( Lifecycle::STATE_OPTION );
		$this->assertStringNotContainsString( 'google_403', $state );
		$this->assertStringNotContainsString( 'google_429', $state );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $id, $response->get_data()['stopped'] );
		$this->assertFalse( get_option( 'perftitle_google_key' ) );
		$this->assertFalse( get_option( 'perftitle_google_property' ) );
		$this->assertFalse( get_transient( 'perftitle_google_token' ) );
		$this->assertNull( Property::step4() );
		$row = Tests::get( $id );
		$this->assertSame( Tests::STOPPED, $row['state'] );
		$this->assertSame( Tests::STOP_DISCONNECTED, $row['stop_reason'] );
		$this->assertSame( 'New', get_post_meta( $post, '_perftitle_title', true ) );
		$this->assertSame( 1, \Performant\SeoTitleTesting\Core\Events::count( 'title_change' ) );
	}

	public function test_a_key_over_16_kb_is_refused_before_any_request() {
		// A valid key of exactly 16385 bytes (one past the cap): it is not cut short by the read, so only the size check can refuse it.
		$pad = 16385 - strlen( $this->key_json( array( 'padding' => '' ) ) );
		$key = $this->key_json( array( 'padding' => str_repeat( 'a', $pad ) ) );
		$this->assertSame( 16385, strlen( $key ) );
		$response = $this->call( 'POST', 'key', array( 'key' => $key ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perftitle_bad_key', $response->get_data()['code'] );
		$this->assertStringContainsString( '16 KB', (string) wp_json_encode( $response->get_data() ) );
		$this->assertSame( array(), $this->urls );
		$this->assertFalse( Property::has_key() );
	}

	public function test_an_uploaded_key_file_connects_like_pasted_text() {
		$this->sites = array( 200, '{"siteEntry":[{"siteUrl":"sc-domain:' . wp_parse_url( home_url(), PHP_URL_HOST ) . '"}]}' );
		$path        = wp_tempnam( 'perftitle-key' );
		file_put_contents( $path, $this->key_json() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temp file in a test.
		$request = new WP_REST_Request( 'POST', '/performant-title/v1/google/key' );
		$request->set_file_params(
			array(
				'key_file' => array(
					'name'     => 'key.json',
					'type'     => 'application/json',
					'tmp_name' => $path,
					'error'    => 0,
					'size'     => filesize( $path ),
				),
			)
		);
		$response = rest_do_request( $request );
		unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Our own temp file.
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'connected', $response->get_data()['state'] );
		$this->assertSame( 'chosen', Property::step4()['code'] );
		$this->assertTrue( Property::has_key() );
		$this->assertSame( 1, count( array_filter( $this->urls, fn( $u ) => Token::URL === $u ) ) );
	}

	public function test_a_subscriber_gets_403_and_nobody_gets_401_on_every_route() {
		$routes = array(
			array( 'POST', 'key' ),
			array( 'GET', 'properties' ),
			array( 'POST', 'property' ),
			array( 'DELETE', 'key' ),
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		foreach ( $routes as $route ) {
			$this->assertSame( 403, $this->call( $route[0], $route[1], array( 'siteUrl' => 'x' ) )->get_status() );
		}
		wp_set_current_user( 0 );
		foreach ( $routes as $route ) {
			$this->assertContains( $this->call( $route[0], $route[1], array( 'siteUrl' => 'x' ) )->get_status(), array( 401, 403 ) );
		}
		$this->assertSame( array(), $this->urls );
	}
}

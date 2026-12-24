<?php
/**
 * The Search Console calls (SPEC §8 F1 step 4, F4).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Google;

use Performant\SeoTitleTesting\Google\Client;
use Performant\SeoTitleTesting\Google\Credentials;
use Performant\SeoTitleTesting\Google\Property;
use Performant\SeoTitleTesting\Google\Token;
use WP_UnitTestCase;

/**
 * Covers Client. Requests are answered by pre_http_request.
 */
class ClientTest extends WP_UnitTestCase {

	/**
	 * URLs requested.
	 *
	 * @var string[]
	 */
	private array $urls = array();

	/**
	 * Answers to the sites call, in order; the last repeats.
	 *
	 * @var array<int, array{0: int, 1: string}>
	 */
	private array $answers = array();

	public function set_up() {
		parent::set_up();
		delete_option( 'perftitle_events' );
		$pair = openssl_pkey_new( array( 'private_key_bits' => 2048 ) );
		openssl_pkey_export( $pair, $private );
		Credentials::store(
			array(
				'client_email' => 'bot@example.iam.gserviceaccount.com',
				'private_key'  => $private,
			)
		);
		Token::cache( 'tok' );
		$this->urls    = array();
		$this->answers = array();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				unset( $args );
				$this->urls[] = $url;
				if ( Token::URL === $url ) {
					return $this->reply( 200, '{"access_token":"new"}' );
				}
				$answer = count( $this->answers ) > 1 ? array_shift( $this->answers ) : $this->answers[0];
				return $pre ? $pre : $this->reply( $answer[0], $answer[1] );
			},
			10,
			3
		);
	}

	public function tear_down() {
		remove_all_filters( 'pre_http_request' );
		Token::forget();
		delete_option( Property::KEY_OPTION );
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

	public function test_sites_lists_the_urls() {
		$this->answers = array( array( 200, '{"siteEntry":[{"siteUrl":"sc-domain:a.test"},{"siteUrl":"https://b.test/"}]}' ) );
		$this->assertSame( array( 'sc-domain:a.test', 'https://b.test/' ), ( new Client() )->sites() );
		$this->assertSame( array( Client::API . '/sites' ), $this->urls );
	}

	public function test_a_401_gets_one_new_token_and_one_repeat() {
		$this->answers = array( array( 401, '{}' ), array( 200, '{"siteEntry":[]}' ) );
		$this->assertSame( array(), ( new Client() )->sites() );
		$this->assertCount( 3, $this->urls );
	}

	public function test_a_second_401_is_a_403_with_no_third_request() {
		$this->answers = array( array( 401, '{}' ) );
		$result        = ( new Client() )->sites();
		$this->assertWPError( $result );
		$this->assertSame( 'perftitle_google_unreachable', $result->get_error_code() );
		$this->assertSame( '403', $result->get_error_data()['error'] );
		$this->assertCount( 3, $this->urls, 'sites, token, sites: no more.' );
	}

	public function test_the_api_switched_off_is_told_apart() {
		$this->answers = array( array( 403, '{"error":{"status":"PERMISSION_DENIED","details":[{"reason":"SERVICE_DISABLED"}]}}' ) );
		$this->assertSame( 'perftitle_api_disabled', ( new Client() )->sites()->get_error_code() );
		$this->answers = array( array( 403, '{"error":{"errors":[{"reason":"accessNotConfigured"}]}}' ) );
		$this->assertSame( 'perftitle_api_disabled', ( new Client() )->sites()->get_error_code() );
	}

	public function test_a_server_error_is_could_not_reach_google() {
		$this->answers = array( array( 503, '' ) );
		$this->assertSame( '503', ( new Client() )->sites()->get_error_data()['error'] );
	}
}

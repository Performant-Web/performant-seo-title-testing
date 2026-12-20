<?php
/**
 * The outside-call wrapper (CORE C7): one request, no retries, one event entry per call (SPEC §8 F4).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Core;

use Performant\SeoTitleTesting\Core\Events;
use Performant\SeoTitleTesting\Core\Http;
use Performant\SeoTitleTesting\Periods;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers Http. Every request is answered by the pre_http_request filter, so no test touches the network.
 */
class HttpTest extends WP_UnitTestCase {

	private const BASE = 1782864000; // 2026-07-01 00:00:00 UTC.

	private const URL = 'https://www.googleapis.com/webmasters/v3/sites/secret-path/searchAnalytics/query?key=SECRET-KEY';

	/**
	 * Every request the filter saw, as [ url, args ].
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $seen = array();

	public function set_up() {
		parent::set_up();
		delete_option( 'perftitle_events' );
		Periods::freeze( self::BASE );
		$this->seen = array();
	}

	public function tear_down() {
		remove_all_filters( 'pre_http_request' );
		Periods::freeze( null );
		delete_option( 'perftitle_events' );
		parent::tear_down();
	}

	/**
	 * Answer every request with the given code and body, or with a WP_Error.
	 *
	 * @param int|WP_Error $answer HTTP status, or a WP_Error to return.
	 * @param string       $body   Response body.
	 */
	private function answer( $answer, string $body = '' ): void {
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( $answer, $body ) {
				$this->seen[] = array( $url, $args );
				if ( $answer instanceof WP_Error ) {
					return $answer;
				}
				return array(
					'headers'  => array(),
					'body'     => $body,
					'response' => array(
						'code'    => $answer,
						'message' => '',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			10,
			3
		);
	}

	public function test_a_json_answer_returns_status_body_and_decoded_json() {
		$this->answer( 200, '{"rows":[1]}' );

		$result = Http::request( 'GET', self::URL, array(), 'daily check' );

		$this->assertIsArray( $result );
		$this->assertSame( 200, $result['status'] );
		$this->assertSame( '{"rows":[1]}', $result['body'] );
		$this->assertSame( array( 'rows' => array( 1 ) ), $result['json'] );
	}

	public function test_a_body_that_is_not_json_gives_null_json() {
		$this->answer( 200, 'plain text' );

		$result = Http::request( 'GET', self::URL, array(), 'daily check' );

		$this->assertSame( 'plain text', $result['body'] );
		$this->assertNull( $result['json'] );
	}

	public function test_a_call_writes_one_event_with_host_status_ms_and_purpose() {
		$this->answer( 200, '{}' );

		Http::request( 'GET', self::URL, array(), 'daily check' );

		$entries = Events::list( 'http', 1, 20 );
		$this->assertCount( 1, $entries );
		$data = $entries[0]['data'];
		$this->assertSame( 'www.googleapis.com', $data['host'] );
		$this->assertSame( 200, $data['status'] );
		$this->assertIsInt( $data['ms'] );
		$this->assertSame( 'daily check', $data['purpose'] );
		$this->assertArrayNotHasKey( 'error', $data );
	}

	public function test_the_event_never_holds_the_path_query_headers_or_bodies() {
		$this->answer( 200, 'RESPONSE-BODY-TEXT' );

		Http::request(
			'POST',
			self::URL,
			array(
				'headers' => array( 'Authorization' => 'Bearer SECRET-TOKEN' ),
				'body'    => 'REQUEST-BODY-TEXT',
			),
			'search analytics'
		);

		$stored = wp_json_encode( get_option( 'perftitle_events' ) );
		$this->assertStringNotContainsString( 'secret-path', $stored );
		$this->assertStringNotContainsString( 'SECRET-KEY', $stored );
		$this->assertStringNotContainsString( 'SECRET-TOKEN', $stored );
		$this->assertStringNotContainsString( 'REQUEST-BODY-TEXT', $stored );
		$this->assertStringNotContainsString( 'RESPONSE-BODY-TEXT', $stored );
	}

	public function test_a_wp_error_answer_writes_one_event_with_status_zero_and_the_error_code() {
		$this->answer( new WP_Error( 'http_request_failed', 'cURL error 28' ) );

		$result = Http::request( 'GET', self::URL, array(), 'daily check' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$entries = Events::list( 'http', 1, 20 );
		$this->assertCount( 1, $entries );
		$this->assertSame( 0, $entries[0]['data']['status'] );
		$this->assertSame( 'http_request_failed', $entries[0]['data']['error'] );
	}

	public function test_the_request_uses_a_10_second_timeout_no_redirects_and_a_size_cap() {
		$this->answer( 200, '{}' );

		Http::request( 'GET', self::URL, array(), 'daily check' );

		$this->assertCount( 1, $this->seen );
		$args = $this->seen[0][1];
		$this->assertSame( 10, $args['timeout'] );
		$this->assertSame( 0, $args['redirection'] );
		$this->assertSame( 1048576, $args['limit_response_size'] );
		$this->assertStringStartsWith( 'PerformantSeoTitleTesting/', $args['user-agent'] );
	}

	public function test_a_500_answer_is_not_retried() {
		$this->answer( 500, '{"error":"boom"}' );

		$result = Http::request( 'GET', self::URL, array(), 'daily check' );

		$this->assertSame( 500, $result['status'] );
		$this->assertCount( 1, $this->seen, 'one call makes exactly one HTTP request' );
		$this->assertCount( 1, Events::list( 'http', 1, 20 ) );
	}
}

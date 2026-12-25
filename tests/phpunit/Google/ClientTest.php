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
use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Periods;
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

	/**
	 * The last JSON body sent to the API.
	 *
	 * @var array<string, mixed>
	 */
	private array $sent = array();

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
				$this->urls[] = $url;
				if ( is_string( $args['body'] ?? null ) ) {
					$this->sent = json_decode( $args['body'], true );
				}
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

	public function test_query_posts_to_the_property_with_type_web() {
		$this->answers = array( array( 200, '{"rows":[{"keys":["2026-02-02"],"clicks":1,"impressions":2}]}' ) );
		$rows          = ( new Client() )->query( 'sc-domain:example.com', array( 'rowLimit' => 28 ) );
		$this->assertCount( 1, $rows );
		$this->assertSame( array( Client::API . '/sites/sc-domain%3Aexample.com/searchAnalytics/query' ), $this->urls );
		$this->assertSame( 'web', $this->sent['type'] );
		$this->assertSame( 28, $this->sent['rowLimit'] );
	}

	public function test_query_401_then_200_repeats_once_and_twice_is_a_403() {
		$this->answers = array( array( 401, '{}' ), array( 200, '{}' ) );
		$this->assertSame( array(), ( new Client() )->query( 'sc-domain:a.test', array() ) );
		$this->assertCount( 3, $this->urls );

		$this->urls    = array();
		$this->answers = array( array( 401, '{}' ) );
		$result        = ( new Client() )->query( 'sc-domain:a.test', array() );
		$this->assertSame( '403', $result->get_error_data()['error'] );
		$this->assertCount( 3, $this->urls );
	}

	public function test_inspect_sends_the_spec_body_and_returns_link_and_crawl() {
		$this->answers = array( array( 200, '{"inspectionResult":{"inspectionResultLink":"https://g.test/x","indexStatusResult":{"lastCrawlTime":"2026-03-04T10:00:00.123456789Z"}}}' ) );
		$result        = ( new Client() )->inspect( 'sc-domain:a.test', 'https://a.test/p/' );
		$this->assertSame(
			array(
				'link'  => 'https://g.test/x',
				'crawl' => '2026-03-04 10:00:00',
			),
			$result
		);
		$this->assertSame( array( Client::INSPECT ), $this->urls );
		$this->assertSame(
			array(
				'inspectionUrl' => 'https://a.test/p/',
				'siteUrl'       => 'sc-domain:a.test',
				'languageCode'  => 'en-US',
			),
			$this->sent
		);
	}

	public function test_inspect_without_a_crawl_gives_null() {
		$this->answers = array( array( 200, '{"inspectionResult":{"indexStatusResult":{}}}' ) );
		$this->assertSame(
			array(
				'link'  => null,
				'crawl' => null,
			),
			( new Client() )->inspect( 's', 'u' )
		);
	}

	public function test_finality_asks_for_all_data_and_compares_the_first_incomplete_date() {
		$this->answers = array( array( 200, '{"metadata":{"first_incomplete_date":"2026-03-17"}}' ) );
		$this->assertSame( array( 'incomplete' => true ), ( new Client() )->finality( 's', '2026-03-05', '2026-03-18' ) );
		$this->assertSame( 'all', $this->sent['dataState'] );
		$this->assertArrayNotHasKey( 'dimensionFilterGroups', $this->sent );
		$this->answers = array( array( 200, '{"metadata":{"first_incomplete_date":"2026-03-19"}}' ) );
		$this->assertSame( array( 'incomplete' => false ), ( new Client() )->finality( 's', '2026-03-05', '2026-03-18' ) );
		$this->answers = array( array( 200, '{}' ) );
		$this->assertSame( array( 'incomplete' => false ), ( new Client() )->finality( 's', '2026-03-05', '2026-03-18' ) );
	}

	public function test_numbers_filter_the_page_and_round() {
		$this->answers = array( array( 200, '{"rows":[{"clicks":4.4,"impressions":99.6,"position":7.456}]}' ) );
		$result        = ( new Client() )->numbers( 's', 'https://a.test/p/', '2026-03-05', '2026-03-18', false );
		$this->assertSame( 4, $result['clicks'] );
		$this->assertSame( 100, $result['impressions'] );
		$this->assertSame( 7.46, $result['position'] );
		$this->assertArrayNotHasKey( 'dataState', $this->sent );
		$this->assertArrayNotHasKey( 'dimensions', $this->sent );
		$this->assertSame(
			array(
				'dimension'  => 'page',
				'operator'   => 'equals',
				'expression' => 'https://a.test/p/',
			),
			$this->sent['dimensionFilterGroups'][0]['filters'][0]
		);
		( new Client() )->numbers( 's', 'https://a.test/p/', '2026-03-05', '2026-03-18', true );
		$this->assertSame( 'notEquals', $this->sent['dimensionFilterGroups'][0]['filters'][0]['operator'] );
	}

	public function test_page_numbers_asks_for_final_data_only() {
		$this->answers = array( array( 200, '{}' ) );
		( new Client() )->page_numbers( 'sc-domain:a.test', 'https://a.test/p/' );
		$this->assertSame( 'final', $this->sent['dataState'] );
		$this->assertSame( 'web', $this->sent['type'] );
	}

	/**
	 * Freezes the clock at 2026-03-02 Pacific for a top_pages() test.
	 */
	private function freeze_march(): void {
		Periods::freeze( strtotime( '2026-03-02 12:00:00 UTC' ) );
	}

	public function test_top_pages_asks_for_the_page_dimension_over_28_days() {
		$this->freeze_march();
		$this->answers = array( array( 200, '{}' ) );
		( new Client() )->top_pages( 'sc-domain:a.test' );
		Periods::freeze( null );
		$this->assertSame( Client::API . '/sites/sc-domain%3Aa.test/searchAnalytics/query', $this->urls[0] );
		$this->assertSame( 'web', $this->sent['type'] );
		$this->assertSame( '2026-02-02', $this->sent['startDate'] );
		$this->assertSame( '2026-03-01', $this->sent['endDate'] );
		$this->assertSame( array( 'page' ), $this->sent['dimensions'] );
		$this->assertSame( 50, $this->sent['rowLimit'] );
		$this->assertArrayNotHasKey( 'dataState', $this->sent );
		$this->assertArrayNotHasKey( 'dimensionFilterGroups', $this->sent );
	}

	public function test_top_pages_keeps_google_order_and_rounds_the_numbers() {
		$this->answers = array(
			array(
				200,
				'{"rows":[{"keys":["https://a.test/b/"],"clicks":9,"impressions":40},{"keys":["https://a.test/"],"clicks":4.6,"impressions":11.2},{"keys":["https://a.test/c"],"clicks":1,"impressions":2}]}',
			),
		);
		$this->assertSame(
			array(
				array(
					'url'         => 'https://a.test/b/',
					'clicks'      => 9,
					'impressions' => 40,
				),
				array(
					'url'         => 'https://a.test/',
					'clicks'      => 5,
					'impressions' => 11,
				),
				array(
					'url'         => 'https://a.test/c',
					'clicks'      => 1,
					'impressions' => 2,
				),
			),
			( new Client() )->top_pages( 'sc-domain:a.test' )
		);
	}

	public function test_top_pages_skips_rows_without_an_address_and_gives_empty_for_no_rows() {
		$this->answers = array( array( 200, '{"rows":[{"keys":[5],"clicks":1},{"clicks":2}]}' ) );
		$this->assertSame( array(), ( new Client() )->top_pages( 'sc-domain:a.test' ) );
		$this->answers = array( array( 200, '{}' ) );
		$this->assertSame( array(), ( new Client() )->top_pages( 'sc-domain:a.test' ) );
	}

	public function test_top_pages_renews_a_rejected_token_once() {
		$this->answers = array( array( 401, '{}' ), array( 200, '{"rows":[]}' ) );
		$this->assertSame( array(), ( new Client() )->top_pages( 'sc-domain:a.test' ) );
		$this->assertCount( 3, $this->urls );
	}

	public function test_top_pages_403_sets_the_state_and_returns_the_error() {
		$this->answers = array( array( 403, '{}' ) );
		$result        = ( new Client() )->top_pages( 'sc-domain:a.test' );
		$this->assertWPError( $result );
		$this->assertSame( '403', $result->get_error_data()['error'] );
		$state = json_decode( (string) get_option( Lifecycle::STATE_OPTION, '' ), true );
		$this->assertArrayHasKey( Client::STATE_403, $state );
	}

	public function test_top_pages_other_errors_change_no_state() {
		$this->answers = array( array( 500, '{}' ) );
		$before        = get_option( Lifecycle::STATE_OPTION, '' );
		$result        = ( new Client() )->top_pages( 'sc-domain:a.test' );
		$this->assertWPError( $result );
		$this->assertSame( '500', $result->get_error_data()['error'] );
		$this->assertSame( $before, get_option( Lifecycle::STATE_OPTION, '' ) );
	}

	public function test_top_pages_writes_nothing_to_the_database() {
		$this->answers = array( array( 200, '{"rows":[{"keys":["https://a.test/"],"clicks":1,"impressions":2}]}' ) );
		$before        = wp_load_alloptions();
		( new Client() )->top_pages( 'sc-domain:a.test' );
		$this->assertSame( $before, wp_load_alloptions() );
	}

	public function test_numbers_with_no_rows_are_zero_and_no_position() {
		$this->answers = array( array( 200, '{}' ) );
		$this->assertSame(
			array(
				'clicks'      => 0,
				'impressions' => 0,
				'position'    => null,
			),
			( new Client() )->numbers( 's', 'u', '2026-03-05', '2026-03-18', false )
		);
	}

	public function test_each_error_has_its_code() {
		$cases = array(
			array( 400, 'perftitle_google_bad_url', true ),
			array( 400, 'perftitle_google_bad_request', false ),
			array( 401, 'perftitle_google_forbidden', false ),
			array( 403, 'perftitle_google_forbidden', true ),
			array( 429, 'perftitle_google_limit', false ),
			array( 500, 'perftitle_google_failed', true ),
			array( 418, 'perftitle_google_failed', false ),
		);
		foreach ( $cases as list( $status, $code, $inspect ) ) {
			$this->answers = array( array( $status, '{"error":{"message":"' . str_repeat( 'x', 300 ) . '"}}' ) );
			$client        = new Client();
			$result        = $inspect ? $client->inspect( 's', 'u' ) : $client->numbers( 's', 'u', 'a', 'b', false );
			$this->assertSame( $code, $result->get_error_code(), (string) $status );
			$this->assertArrayHasKey( 'status', $result->get_error_data() );
		}
		$this->answers = array( array( 400, '{"error":{"message":"' . str_repeat( 'x', 300 ) . '"}}' ) );
		$this->assertSame( 200, strlen( ( new Client() )->finality( 's', 'a', 'b' )->get_error_message() ) );
	}

	public function test_a_rejected_token_is_forbidden() {
		Token::forget();
		remove_all_filters( 'pre_http_request' );
		add_filter( 'pre_http_request', fn() => $this->reply( 400, '{"error":"invalid_grant"}' ) );
		$this->assertSame( 'perftitle_google_forbidden', ( new Client() )->inspect( 's', 'u' )->get_error_code() );
	}

	public function test_a_401_then_200_renews_once_and_a_used_retry_is_a_403() {
		$this->answers = array( array( 401, '{}' ), array( 200, '{"inspectionResult":{}}' ) );
		$client        = new Client();
		$this->assertIsArray( $client->inspect( 's', 'u' ) );
		$this->assertSame( array( Client::INSPECT, Token::URL, Client::INSPECT ), $this->urls );
		$this->assertTrue( $client->retry_used() );

		$this->urls    = array();
		$this->answers = array( array( 401, '{}' ), array( 200, '{}' ) );
		$result        = ( new Client( true ) )->inspect( 's', 'u' );
		$this->assertSame( 'perftitle_google_forbidden', $result->get_error_code() );
		$this->assertSame( array( Client::INSPECT ), $this->urls );
	}

	public function test_daily_posts_the_date_grouped_query_and_maps_the_rows() {
		$this->answers = array( array( 200, '{"rows":[{"keys":["2026-02-16"],"clicks":2.4,"impressions":30.6}]}' ) );
		$days          = ( new Client() )->daily( 's', 'https://a.test/p/', '2026-02-16', '2026-03-18', false );
		$expected      = array(
			'2026-02-16' => array(
				'clicks'      => 2,
				'impressions' => 31,
			),
		);
		$this->assertSame( $expected, $days );
		$this->assertSame( 'web', $this->sent['type'] );
		$this->assertSame( '2026-02-16', $this->sent['startDate'] );
		$this->assertSame( '2026-03-18', $this->sent['endDate'] );
		$this->assertSame( array( 'date' ), $this->sent['dimensions'] );
		$this->assertSame( 1000, $this->sent['rowLimit'] );
		$this->assertArrayNotHasKey( 'dataState', $this->sent );
		$filter = $this->sent['dimensionFilterGroups'][0]['filters'][0];
		$this->assertSame( 'equals', $filter['operator'] );
		$this->assertSame( 'https://a.test/p/', $filter['expression'] );
	}

	public function test_daily_for_the_rest_uses_not_equals_and_no_rows_is_empty() {
		$this->answers = array( array( 200, '{}' ) );
		$this->assertSame( array(), ( new Client() )->daily( 's', 'u', '2026-02-16', '2026-03-18', true ) );
		$this->assertSame( 'notEquals', $this->sent['dimensionFilterGroups'][0]['filters'][0]['operator'] );
	}

	public function test_daily_403_sets_the_state_and_a_401_renews_once() {
		$this->answers = array( array( 403, '{}' ) );
		$this->assertWPError( ( new Client() )->daily( 's', 'u', '2026-02-16', '2026-03-18', false ) );
		$this->assertStringContainsString( 'google_403', (string) get_option( Lifecycle::STATE_OPTION ) );

		$this->urls    = array();
		$this->answers = array( array( 401, '{}' ), array( 200, '{}' ) );
		$this->assertSame( array(), ( new Client() )->daily( 's', 'u', '2026-02-16', '2026-03-18', false ) );
		$this->assertSame( 1, count( array_keys( $this->urls, Token::URL, true ) ) );
		$this->assertCount( 3, $this->urls );
	}

	public function test_the_token_is_in_no_error_or_event() {
		$this->answers = array( array( 500, 'tok' ) );
		$result        = ( new Client() )->inspect( 's', 'u' );
		$this->assertStringNotContainsString( 'tok', wp_json_encode( array( $result, get_option( 'perftitle_events' ) ) ) );
	}
}

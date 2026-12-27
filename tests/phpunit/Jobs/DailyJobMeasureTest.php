<?php
/**
 * The daily check's Google steps (SPEC F4 steps 3 to 6, F5).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Jobs;

use Performant\SeoTitleTesting\Core\Jobs;
use Performant\SeoTitleTesting\Google\Client;
use Performant\SeoTitleTesting\Google\Credentials;
use Performant\SeoTitleTesting\Google\Property;
use Performant\SeoTitleTesting\Google\Token;
use Performant\SeoTitleTesting\Jobs\DailyJob;
use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Periods;
use Performant\SeoTitleTesting\Tests;
use Performant\SeoTitleTesting\Title\Store;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers Jobs\Measure through DailyJob, with the lab answering Google.
 */
class DailyJobMeasureTest extends WP_UnitTestCase {

	/**
	 * Every outside request's URL.
	 *
	 * @var string[]
	 */
	private array $urls = array();

	/**
	 * Status and body of the next inspection answers (the last repeats).
	 *
	 * @var array<int, array{0: int, 1: string}>
	 */
	private array $inspect = array();

	/**
	 * Body of the finality answer.
	 *
	 * @var string
	 */
	private string $finality = '{"rows":[]}';

	/**
	 * Status answers for the number calls (the last repeats; 200 when empty).
	 *
	 * @var int[]
	 */
	private array $number_codes = array();

	/**
	 * Called after a number call is answered.
	 *
	 * @var callable|null
	 */
	private $after_number = null;

	public function set_up() {
		parent::set_up();
		Lifecycle::migrate(); // Not ensure(): that trusts a stored version, and a test may leave one without its table.
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB
		foreach ( array( 'perftitle_jobs', 'perftitle_lock_daily_check', 'perftitle_events', Lifecycle::STATE_OPTION ) as $option ) {
			delete_option( $option );
		}
		$pair = openssl_pkey_new( array( 'private_key_bits' => 2048 ) );
		openssl_pkey_export( $pair, $private );
		Credentials::store(
			array(
				'client_email' => 'bot@example.iam.gserviceaccount.com',
				'private_key'  => $private,
			)
		);
		update_option( Property::PROPERTY_OPTION, 'sc-domain:example.com' );
		Token::cache( 'tok' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		DailyJob::register();
		Periods::freeze( strtotime( '2026-03-20 12:00:00 UTC' ) );
		$this->urls         = array();
		$this->inspect      = array( array( 200, '{}' ) );
		$this->finality     = '{"rows":[]}';
		$this->number_codes = array();
		$this->after_number = null;
		add_filter( 'pre_http_request', array( $this, 'lab' ), 10, 3 );
	}

	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'lab' ), 10 );
		Periods::freeze( null );
		Jobs::unschedule( DailyJob::HOOK );
		delete_option( 'perftitle_jobs' );
		delete_option( 'perftitle_lock_daily_check' );
		Token::forget();
		parent::tear_down();
	}

	/**
	 * The lab: the page and Google.
	 *
	 * @param mixed                $pre  Pre.
	 * @param array<string, mixed> $args Args.
	 * @param string               $url  URL.
	 * @return array<string, mixed>
	 */
	public function lab( $pre, $args, $url ) {
		unset( $pre );
		if ( str_contains( $url, 'wp-cron.php' ) ) {
			return new \WP_Error( 'no', 'no cron spawn' );
		}
		$this->urls[] = $url;
		if ( Token::URL === $url ) {
			return $this->reply( 200, '{"access_token":"new"}' );
		}
		if ( Client::INSPECT === $url ) {
			$answer = count( $this->inspect ) > 1 ? array_shift( $this->inspect ) : $this->inspect[0];
			return $this->reply( $answer[0], $answer[1] );
		}
		if ( ! str_starts_with( $url, Client::API ) ) {
			return $this->reply( 200, '<html><head><title>New</title></head></html>' );
		}
		$body = json_decode( (string) $args['body'], true );
		if ( isset( $body['dataState'] ) ) {
			return $this->reply( 200, $this->finality );
		}
		$code = count( $this->number_codes ) > 1 ? array_shift( $this->number_codes ) : ( $this->number_codes[0] ?? 200 );
		$out  = $this->reply( $code, $this->numbers( $body ) );
		if ( $this->after_number ) {
			( $this->after_number )();
		}
		return $out;
	}

	/**
	 * SPEC F5's first criterion's numbers.
	 *
	 * @param array<string, mixed> $body Request body.
	 */
	private function numbers( array $body ): string {
		$rest = 'notEquals' === $body['dimensionFilterGroups'][0]['filters'][0]['operator'];
		$base = '2026-03-01' === $body['startDate'];
		$row  = $rest
			? ( $base ? array( 1000, 50000, 5.0 ) : array( 1050, 50000, 5.0 ) )
			: ( $base ? array( 80, 2000, 5.2 ) : array( 120, 2000, 5.4 ) );
		return (string) wp_json_encode(
			array(
				'rows' => array(
					array(
						'clicks'      => $row[0],
						'impressions' => $row[1],
						'position'    => $row[2],
					),
				),
			)
		);
	}

	/**
	 * A fake response.
	 *
	 * @param int    $code Status.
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
	 * A running test whose page shows its test title.
	 *
	 * @param string               $state State.
	 * @param array<string, mixed> $more  More columns.
	 */
	private function make( string $state, array $more = array() ): int {
		$post = self::factory()->post->create( array( 'post_title' => 'Old' ) );
		Store::set( $post, 'New' );
		$id = Tests::create(
			array(
				'post_id'        => $post,
				'url'            => get_permalink( $post ),
				'original_title' => 'Old',
				'test_title'     => 'New',
				'state'          => $state,
				'applied'        => 1,
				'length_days'    => 14,
				'baseline_start' => '2026-03-01',
				'baseline_end'   => '2026-03-14',
			) + $more
		);
		Jobs::schedule_daily( DailyJob::HOOK );
		return $id;
	}

	private function measuring( array $more = array() ): int {
		return $this->make(
			Tests::MEASURING,
			$more + array(
				'seen_at'    => '2026-03-02 18:00:00',
				'crawl_at'   => '2026-03-04 10:00:00',
				'test_start' => '2026-03-05',
				'test_end'   => '2026-03-18',
			)
		);
	}

	private function run_check(): void {
		$this->assertTrue( DailyJob::start() );
		for ( $i = 0; $i < 8; $i++ ) {
			Jobs::run_step( DailyJob::JOB );
		}
	}

	private function google_calls(): int {
		return count( array_filter( $this->urls, fn( $u ) => str_contains( $u, 'googleapis.com' ) && Token::URL !== $u ) );
	}

	public function test_a_new_crawl_starts_the_test_period() {
		$id            = $this->make( Tests::WAITING, array( 'seen_at' => '2026-03-02 18:00:00' ) );
		$this->inspect = array( array( 200, '{"inspectionResult":{"inspectionResultLink":"https://g.test/x","indexStatusResult":{"lastCrawlTime":"2026-03-04T10:00:00Z"}}}' ) );
		Periods::freeze( strtotime( '2026-03-10 12:00:00 UTC' ) );
		$this->run_check();
		$row = Tests::get( $id );
		$this->assertSame( Tests::MEASURING, $row['state'] );
		$this->assertSame( '2026-03-05', $row['test_start'] );
		$this->assertSame( '2026-03-18', $row['test_end'] );
		$this->assertSame( 'https://g.test/x', $row['inspect_link'] );
	}

	public function test_an_old_or_missing_crawl_keeps_waiting_with_one_google_request() {
		foreach ( array( '{"inspectionResult":{"indexStatusResult":{"lastCrawlTime":"2026-03-01T10:00:00Z"}}}', '{}' ) as $body ) {
			$id            = $this->make( Tests::WAITING, array( 'seen_at' => '2026-03-02 18:00:00' ) );
			$this->urls    = array();
			$this->inspect = array( array( 200, $body ) );
			$this->run_check();
			$this->assertSame( Tests::WAITING, Tests::get( $id )['state'] );
			$this->assertSame( 1, $this->google_calls() );
			$this->assertNotContains( Token::URL, $this->urls );
			Tests::update( $id, array( 'state' => Tests::STOPPED ) );
		}
	}

	public function test_incomplete_data_makes_no_number_call() {
		$id             = $this->measuring();
		$this->finality = '{"rows":[],"metadata":{"first_incomplete_date":"2026-03-17"}}';
		$this->run_check();
		$this->assertSame( Tests::MEASURING, Tests::get( $id )['state'] );
		$this->assertSame( 1, $this->google_calls() );
	}

	public function test_final_data_finishes_with_the_f5_numbers() {
		$fired = 0;
		add_action(
			'perftitle_test_finished',
			function () use ( &$fired ) {
				++$fired;
			}
		);
		$id             = $this->measuring();
		$this->finality = '{"rows":[],"metadata":{"first_incomplete_date":"2026-03-19"}}';
		$this->run_check();
		$row = Tests::get( $id );
		$this->assertSame( Tests::FINISHED, $row['state'] );
		$this->assertSame( 5, $this->google_calls() );
		$this->assertSame( 'higher', $row['verdict'] );
		$this->assertEqualsWithDelta( 0.0190, (float) $row['diff'], 0.00001 );
		$this->assertSame( 80, (int) $row['page_base_clicks'] );
		$this->assertSame( 1050, (int) $row['rest_test_clicks'] );
		$this->assertNotEmpty( $row['finished_at'] );
		$this->assertFalse( wp_next_scheduled( DailyJob::HOOK ) );
		$this->assertSame( 1, $fired );
	}

	public function test_the_answer_table_counts_failures() {
		$cases = array(
			array( 400, '{}', 'Google says this address' ),
			array( 403, '{}', 'The key no longer has access' ),
			array( 429, '{}', 'limit for this property' ),
			array( 500, '{}', '500' ),
		);
		foreach ( $cases as $case ) {
			$id            = $this->make( Tests::WAITING, array( 'seen_at' => '2026-03-02 18:00:00' ) );
			$this->inspect = array( array( $case[0], $case[1] ) );
			$this->run_check();
			$row = Tests::get( $id );
			$this->assertSame( Tests::WAITING, $row['state'] );
			$this->assertSame( 1, (int) $row['fail_count'], (string) $case[0] );
			$this->assertStringContainsString( $case[2], $row['last_error'] );
			Tests::update( $id, array( 'state' => Tests::STOPPED ) );
		}
		$state = (string) get_option( Lifecycle::STATE_OPTION );
		$this->assertStringContainsString( 'google_403', $state );
		$this->assertStringContainsString( 'google_429', $state );
	}

	public function test_three_500s_count_up_and_a_quiet_run_resets() {
		$id            = $this->make( Tests::WAITING, array( 'seen_at' => '2026-03-02 18:00:00' ) );
		$this->inspect = array( array( 500, '{}' ) );
		foreach ( array( 1, 2, 3 ) as $count ) {
			$this->run_check();
			$this->assertSame( $count, (int) Tests::get( $id )['fail_count'] );
		}
		$this->inspect = array( array( 200, '{}' ) );
		$this->run_check();
		$row = Tests::get( $id );
		$this->assertSame( 0, (int) $row['fail_count'] );
		$this->assertEmpty( $row['last_error'] );
		$this->assertStringNotContainsString( 'google_403', (string) get_option( Lifecycle::STATE_OPTION ) );
	}

	public function test_a_401_then_200_is_a_good_run() {
		$id                 = $this->measuring( array( 'fail_count' => 2 ) );
		$this->number_codes = array( 401, 200 );
		Token::forget();
		$this->run_check();
		$row = Tests::get( $id );
		$this->assertSame( Tests::FINISHED, $row['state'] );
		$this->assertSame( 0, (int) $row['fail_count'] );
		$this->assertCount( 9, $this->urls, 'The page, a token, the finality call, a 401, a new token, and four more.' );
	}

	public function test_a_second_401_is_the_access_text_and_no_more_calls() {
		$id                 = $this->measuring();
		$this->number_codes = array( 401 );
		$this->run_check();
		$row = Tests::get( $id );
		$this->assertSame( Tests::MEASURING, $row['state'] );
		$this->assertSame( 'The key no longer has access to this property', $row['last_error'] );
		$this->assertSame( 1, (int) $row['fail_count'] );
		$this->assertCount( 5, $this->urls );
	}

	public function test_disconnect_after_the_numbers_stops_the_test_with_no_result() {
		$id                 = $this->measuring();
		$at                 = 0;
		$this->after_number = function () use ( &$at ) {
			$this->after_number = null;
			$at                 = count( $this->urls );
			rest_do_request( new WP_REST_Request( 'DELETE', '/performant-title/v1/google/key' ) );
		};
		$this->run_check();
		$row = Tests::get( $id );
		$this->assertSame( Tests::STOPPED, $row['state'] );
		$this->assertSame( Tests::STOP_DISCONNECTED, $row['stop_reason'] );
		$this->assertNull( $row['verdict'] );
		$this->assertNull( $row['diff'] );
		$this->assertGreaterThan( 0, $at );
		$this->assertCount( $at, $this->urls, 'No request after Disconnect.' );
	}
}

<?php
/**
 * The REST routes (SPEC §9).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests;

use Performant\SeoTitleTesting\Google\Token;
use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Periods;
use Performant\SeoTitleTesting\Tests;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers Rest.
 */
class RestTest extends WP_UnitTestCase {

	/**
	 * Hosts requested.
	 *
	 * @var string[]
	 */
	private $hosts = array();

	/**
	 * Search Analytics request bodies.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $bodies = array();

	public function set_up() {
		parent::set_up();
		Lifecycle::migrate(); // Not ensure(): that trusts a stored version, and a test may leave one without its table.
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB
		update_option( 'perftitle_google_key', 'k' );
		update_option( 'perftitle_google_property', 'p' );
		Token::cache( 'tok' );
		Periods::freeze( strtotime( '2026-03-02 20:00:00 UTC' ) );
		$this->hosts = array();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				unset( $pre, $args );
				$this->hosts[] = wp_parse_url( $url, PHP_URL_HOST );
				return array(
					'headers'  => array(),
					'body'     => '<title>Old</title>',
					'response' => array(
						'code'    => 200,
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
		parent::tear_down();
	}

	/**
	 * Statements on our table, as the `query` filter sees them. Matched by the real table name, so a renamed
	 * table makes the count zero and the caller's minimum fails instead of passing.
	 *
	 * @param string[] $log Every statement the request made.
	 */
	private function ours( array $log ): int {
		return count( array_filter( $log, fn( $sql ) => str_contains( $sql, Lifecycle::table() ) ) );
	}

	private function call( string $route, string $page, string $title = '', int $days = 14 ) {
		$request = new WP_REST_Request( 'POST', '/performant-title/v1' . $route );
		$request->set_body_params(
			array(
				'page'  => $page,
				'title' => $title,
				'days'  => $days,
			)
		);
		return rest_do_request( $request );
	}

	public function test_anonymous_and_subscriber_refused() {
		$id = self::factory()->post->create();
		foreach ( array( '/tests/preview', '/tests' ) as $route ) {
			wp_set_current_user( 0 );
			$this->assertSame( 401, $this->call( $route, (string) $id, 'N' )->get_status() );
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
			$this->assertSame( 403, $this->call( $route, (string) $id, 'N' )->get_status() );
		}
	}

	public function test_capability_filter() {
		$id = self::factory()->post->create();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, $this->call( '/tests/preview', (string) $id )->get_status() );
		add_filter( 'perftitle_capability', fn() => 'edit_posts' );
		$this->assertSame( 200, $this->call( '/tests/preview', (string) $id )->get_status() );
	}

	public function test_budgets_and_hosts() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$id = self::factory()->post->create();
		get_post( $id );
		get_post_meta( $id );
		update_option( 'perftitle_applied', 0 );
		update_option( 'perftitle_events', array(), false );
		global $wpdb;
		$before = $wpdb->num_queries;
		$this->assertSame( 200, $this->call( '/tests/preview', (string) $id )->get_status() );
		$this->assertLessThanOrEqual( 5, $wpdb->num_queries - $before );
		$log = array();
		add_filter(
			'query',
			function ( $sql ) use ( &$log ) {
				$log[] = $sql;
				return $sql;
			}
		);
		$result = $this->call( '/tests', (string) $id, 'New', 14 );
		$this->assertSame( 201, $result->get_status() );
		// SPEC §10 counts the queries of ours: those on our table. WordPress's own post, meta and option queries are not ours.
		$ours = $this->ours( $log );
		$this->assertLessThanOrEqual( 12, $ours, implode( "\n", $log ) );
		$this->assertGreaterThanOrEqual( 1, $ours, 'No statement matched the table; the count would pass for the wrong reason.' );
		// The site, and Google once for the preview's numbers (SPEC §10).
		$this->assertSame( array( wp_parse_url( home_url(), PHP_URL_HOST ), 'www.googleapis.com' ), array_values( array_unique( $this->hosts ) ) );
		$this->assertSame( 1, count( array_keys( $this->hosts, 'www.googleapis.com', true ) ) );
	}

	public function test_bad_days() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$result = $this->call( '/tests', '1', 'N', 7 );
		$this->assertSame( 400, $result->get_status() );
		$this->assertSame( 'rest_invalid_param', $result->as_error()->get_error_code() );
	}

	private function act( string $method, string $route ) {
		return rest_do_request( new WP_REST_Request( $method, '/performant-title/v1' . $route ) );
	}

	public function test_keep_restore_delete_routes() {
		$routes = array(
			array( 'POST', '/tests/1/keep' ),
			array( 'POST', '/tests/1/restore' ),
			array( 'DELETE', '/tests/1' ),
		);
		foreach ( $routes as $route ) {
			wp_set_current_user( 0 );
			$this->assertSame( 401, $this->act( ...$route )->get_status() );
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
			$this->assertSame( 403, $this->act( ...$route )->get_status() );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		foreach ( $routes as $route ) {
			$this->assertSame( 404, $this->act( ...$route )->get_status() );
		}
	}

	public function test_keep_and_restore_budget() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$post = self::factory()->post->create();
		$mk   = fn() => Tests::create(
			array(
				'post_id'        => $post,
				'url'            => 'https://example.org/a/',
				'original_title' => 'Old',
				'test_title'     => 'New',
				'length_days'    => 14,
				'state'          => Tests::FINISHED,
				'applied'        => 1,
			)
		);
		$keep = $mk();
		$rest = $mk();
		foreach ( array( "/tests/$keep/keep", "/tests/$rest/restore" ) as $route ) {
			$log   = array();
			$count = function ( $sql ) use ( &$log ) {
				$log[] = $sql;
				return $sql;
			};
			add_filter( 'query', $count );
			$this->hosts = array();
			$this->assertSame( 200, $this->act( 'POST', $route )->get_status() );
			remove_filter( 'query', $count );
			// SPEC §10 counts the queries of ours: those on our table.
			$ours = $this->ours( $log );
			$this->assertLessThanOrEqual( 8, $ours, implode( "\n", $log ) );
			$this->assertGreaterThanOrEqual( 1, $ours, 'No statement matched the table; the count would pass for the wrong reason.' );
			$this->assertSame( array(), $this->hosts );
		}
	}

	public function test_check_routes() {
		$routes = array(
			array( 'POST', '/check' ),
			array( 'POST', '/check/cancel' ),
			array( 'GET', '/status' ),
		);
		foreach ( $routes as $route ) {
			wp_set_current_user( 0 );
			$this->assertSame( 401, $this->act( ...$route )->get_status() );
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
			$this->assertSame( 403, $this->act( ...$route )->get_status() );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		delete_option( 'perftitle_jobs' );
		delete_option( 'perftitle_lock_daily_check' );

		$none = $this->act( 'POST', '/check' );
		$this->assertSame( 409, $none->get_status() );
		$this->assertSame( 'perftitle_no_test', $none->as_error()->get_error_code() );
		$this->assertSame( array( 'cancelled' => false ), $this->act( 'POST', '/check/cancel' )->get_data() );

		$post = self::factory()->post->create();
		Tests::create(
			array(
				'post_id'        => $post,
				'url'            => get_permalink( $post ),
				'original_title' => 'Old',
				'test_title'     => 'New',
				'state'          => Tests::WAITING,
				'length_days'    => 14,
				'baseline_start' => '2026-05-01',
				'baseline_end'   => '2026-05-14',
			)
		);
		$this->assertSame( 202, $this->act( 'POST', '/check' )->get_status() );
		$this->assertTrue( $this->act( 'GET', '/status' )->get_data()['check']['running'] );
		$busy = $this->act( 'POST', '/check' );
		$this->assertSame( 409, $busy->get_status() );
		$this->assertSame( 'perftitle_busy', $busy->as_error()->get_error_code() );
		$this->assertSame( array( 'cancelled' => true ), $this->act( 'POST', '/check/cancel' )->get_data() );
		$data = $this->act( 'GET', '/status' )->get_data();
		$this->assertFalse( $data['check']['running'] );
		$header = \Performant\SeoTitleTesting\Status::header();
		$this->assertSame(
			array(
				'colour' => $header['colour'],
				'text'   => $header['text'],
			),
			$data['header']
		);
		delete_option( 'perftitle_jobs' );
	}

	private function settings( $value ) {
		return $this->post_settings( array( 'keep_data' => $value ) );
	}

	private function post_settings( array $params ) {
		$request = new WP_REST_Request( 'POST', '/performant-title/v1/settings' );
		$request->set_body_params( $params );
		return rest_do_request( $request );
	}

	private function both( bool $keep, bool $email ): array {
		return array(
			'keep_data'      => $keep,
			'email_finished' => $email,
		);
	}

	private function autoload( string $option ) {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $option ) ); // phpcs:ignore WordPress.DB
	}

	public function test_settings_stores_email_finished_alone_and_returns_both() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		delete_option( 'perftitle_email_finished' );
		update_option( 'perftitle_keep_data', '1', false );
		$response = $this->post_settings( array( 'email_finished' => true ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $this->both( true, true ), $response->get_data() );
		$this->assertSame( '1', get_option( 'perftitle_email_finished' ) );
		$this->assertSame( 'off', $this->autoload( 'perftitle_email_finished' ) );
		$this->assertSame( '1', get_option( 'perftitle_keep_data' ) );
		$this->assertSame( $this->both( true, false ), $this->post_settings( array( 'email_finished' => false ) )->get_data() );
		$this->assertSame( '0', get_option( 'perftitle_email_finished' ) );
		delete_option( 'perftitle_email_finished' );
		delete_option( 'perftitle_keep_data' );
	}

	public function test_settings_stores_keep_data_alone_and_both_together() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		delete_option( 'perftitle_email_finished' );
		delete_option( 'perftitle_keep_data' );
		$this->assertSame( $this->both( true, false ), $this->settings( true )->get_data() );
		$this->assertFalse( get_option( 'perftitle_email_finished' ) );
		$both = $this->post_settings( $this->both( false, true ) );
		$this->assertSame( $this->both( false, true ), $both->get_data() );
		$this->assertSame( '0', get_option( 'perftitle_keep_data' ) );
		$this->assertSame( '1', get_option( 'perftitle_email_finished' ) );
		$this->assertSame( 'off', $this->autoload( 'perftitle_keep_data' ) );
		$this->assertSame( 'off', $this->autoload( 'perftitle_email_finished' ) );
		delete_option( 'perftitle_email_finished' );
		delete_option( 'perftitle_keep_data' );
	}

	public function test_settings_with_neither_key_is_refused() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$response = $this->post_settings( array() );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perftitle_no_setting', $response->as_error()->get_error_code() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->post_settings( array( 'email_finished' => true ) )->get_status() );
	}

	public function test_settings_stores_keep_data_without_autoload() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		delete_option( 'perftitle_keep_data' );
		$response = $this->settings( true );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $this->both( true, false ), $response->get_data() );
		$this->assertSame( '1', get_option( 'perftitle_keep_data' ) );
		global $wpdb;
		$this->assertSame( 'off', $wpdb->get_var( "SELECT autoload FROM {$wpdb->options} WHERE option_name = 'perftitle_keep_data'" ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( $this->both( false, false ), $this->settings( false )->get_data() );
		$this->assertSame( '0', get_option( 'perftitle_keep_data' ) );
	}

	public function test_settings_refuses_a_string_a_visitor_and_a_subscriber() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 400, $this->settings( 'maybe' )->get_status() );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->settings( true )->get_status() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->settings( true )->get_status() );
	}

	/**
	 * A chart request; `$this->hosts` and `$this->bodies` record what went out.
	 *
	 * @param array<string, mixed> $fields Test row fields over a finished test's.
	 * @param int|null             $id     An existing test, or null to create one.
	 * @param bool                 $login  Whether to log in as a new administrator.
	 * @return array{0: \WP_REST_Response, 1: int}
	 */
	private function chart( array $fields = array(), ?int $id = null, bool $login = true ) {
		$id = $id ?? Tests::create(
			$fields + array(
				'post_id'        => 0,
				'url'            => 'https://example.org/a/',
				'original_title' => 'Old',
				'test_title'     => 'New',
				'length_days'    => 14,
				'state'          => 'finished',
				'started_at'     => '2026-02-10 10:00:00',
				'baseline_start' => '2026-02-16',
				'baseline_end'   => '2026-02-22',
				'test_start'     => '2026-03-02',
				'test_end'       => '2026-03-18',
			)
		);
		if ( $login ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		}
		return array( rest_do_request( new WP_REST_Request( 'POST', '/performant-title/v1/tests/' . $id . '/chart' ) ), $id );
	}

	private function google_daily( int $status = 200 ): void {
		$this->bodies = array();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $status ) {
				unset( $pre );
				if ( str_contains( $url, 'searchAnalytics' ) ) {
					$this->bodies[] = json_decode( (string) $args['body'], true );
				}
				return array(
					'headers'  => array(),
					'body'     => '{"rows":[{"keys":["2026-02-16"],"clicks":2,"impressions":40}]}',
					'response' => array(
						'code'    => $status,
						'message' => '',
					),
					'cookies'  => array(),
				);
			},
			20,
			3
		);
	}

	public function test_chart_makes_two_google_calls_and_changes_nothing() {
		$this->google_daily();
		global $wpdb;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$id = Tests::create(
			array(
				'post_id'        => 0,
				'url'            => 'https://example.org/a/',
				'original_title' => 'Old',
				'test_title'     => 'New',
				'length_days'    => 14,
				'state'          => 'finished',
				'started_at'     => '2026-02-10 10:00:00',
				'baseline_start' => '2026-02-16',
				'baseline_end'   => '2026-02-22',
				'test_start'     => '2026-03-02',
				'test_end'       => '2026-03-18',
			)
		);

		$row     = Tests::get( $id );
		$options = wp_load_alloptions();
		$before  = $wpdb->num_queries;

		list( $response ) = $this->chart( array(), $id, false );
		$this->assertSame( 200, $response->get_status() );
		$this->assertLessThanOrEqual( 6, $wpdb->num_queries - $before );
		$this->assertSame( array( 'www.googleapis.com', 'www.googleapis.com' ), $this->hosts );
		$this->assertSame( array( 'date' ), $this->bodies[0]['dimensions'] );
		$this->assertSame( '2026-02-16', $this->bodies[0]['startDate'] );
		$this->assertSame( '2026-03-18', $this->bodies[1]['endDate'] );
		$this->assertSame( 'equals', $this->bodies[0]['dimensionFilterGroups'][0]['filters'][0]['operator'] );
		$this->assertSame( 'notEquals', $this->bodies[1]['dimensionFilterGroups'][0]['filters'][0]['operator'] );
		$this->assertCount( 31, $response->get_data()['days'] );
		$this->assertSame( $row, Tests::get( $id ) );
		$this->assertSame( $options, wp_load_alloptions() );
	}

	public function test_chart_refusals_send_nothing() {
		$this->google_daily();
		foreach ( array( 'measuring', 'stopped' ) as $state ) {
			list( $response ) = $this->chart( array( 'state' => $state ) );
			$this->assertSame( 409, $response->get_status() );
			$this->assertSame( 'perftitle_not_finished', $response->get_data()['code'] );
		}
		list( $response ) = $this->chart( array(), 99999 );
		$this->assertSame( 404, $response->get_status() );
		delete_option( 'perftitle_google_property' );
		list( $response ) = $this->chart();
		$this->assertSame( 'perftitle_not_connected', $response->get_data()['code'] );
		$this->assertSame( 409, $response->get_status() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$id = Tests::create(
			array(
				'post_id'        => 0,
				'url'            => 'u',
				'original_title' => 'a',
				'test_title'     => 'b',
				'length_days'    => 14,
				'state'          => 'finished',
				'started_at'     => '2026-02-10 10:00:00',
			)
		);
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'POST', '/performant-title/v1/tests/' . $id . '/chart' ) )->get_status() );
		wp_set_current_user( 0 );
		$this->assertSame( 401, rest_do_request( new WP_REST_Request( 'POST', '/performant-title/v1/tests/' . $id . '/chart' ) )->get_status() );
		$this->assertSame( array(), $this->hosts );
		$this->assertSame( array(), $this->bodies );
	}

	public function test_chart_reports_a_google_failure() {
		foreach ( array( 403, 500 ) as $code ) {
			$this->google_daily( $code );
			list( $response, $id ) = $this->chart();
			$this->assertSame( 502, $response->get_status(), (string) $code );
			$this->assertSame( 'perftitle_numbers_unavailable', $response->get_data()['code'] );
			$this->assertSame( 'finished', Tests::get( $id )['state'] );
			remove_all_filters( 'pre_http_request', 20 );
		}
	}

	private function call_kind( string $kind, string $page ) {
		$request = new WP_REST_Request( 'POST', '/performant-title/v1/tests' );
		$request->set_body_params(
			array(
				'page'  => $page,
				'title' => 'New text',
				'kind'  => $kind,
			)
		);
		return rest_do_request( $request );
	}

	public function test_a_description_test_without_an_seo_plugin_is_refused_and_writes_nothing() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$id       = self::factory()->post->create();
		$response = $this->call_kind( 'description', (string) $id );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perftitle_no_seo_plugin', $response->get_data()['code'] );
		$this->assertSame( 'Meta description tests need Yoast SEO or Rank Math', $response->get_data()['message'] );
		$this->assertNull( Tests::open() );
		$this->assertSame( '', (string) get_post_meta( $id, '_perftitle_description', true ) );
	}

	public function test_another_kind_is_refused_by_the_schema() {
		$response = $this->call_kind( 'other', (string) self::factory()->post->create() );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'rest_invalid_param', $response->get_data()['code'] );
	}

	public function test_no_kind_starts_a_title_test_and_preview_has_no_description_without_a_plugin() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$id      = self::factory()->post->create();
		$preview = $this->call( '/tests/preview', (string) $id );
		$this->assertArrayNotHasKey( 'original_description', $preview->get_data() );
		$response = $this->call( '/tests', (string) $id, 'New', 14 );
		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( 'title', $response->get_data()['kind'] );
	}

	public function test_a_subscriber_cannot_start_a_description_test() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->call_kind( 'description', '1' )->get_status() );
	}
}

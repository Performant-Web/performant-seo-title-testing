<?php
/**
 * F2 Start a test (SPEC §8).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Tests;

use Performant\SeoTitleTesting\Google\Client;
use Performant\SeoTitleTesting\Google\Token;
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
		Lifecycle::migrate(); // Not ensure(): that trusts a stored version, and a test may leave one without its table.
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB
		update_option( 'perftitle_google_key', 'k' );
		update_option( 'perftitle_google_property', 'sc-domain:example.org' );
		Periods::freeze( strtotime( '2026-03-02 20:00:00 UTC' ) );
		Token::cache( 'tok' );
		$this->google       = array( 200, '{}' );
		$this->google_calls = 0;
		$this->requests     = array();
		add_filter( 'pre_http_request', array( $this, 'fake_http' ), 10, 3 );
	}

	public function tear_down() {
		wp_clear_scheduled_hook( 'perftitle_daily_check' );
		unregister_taxonomy( 'perftitle_custom' );
		unregister_taxonomy( 'private_tax' );
		Periods::freeze( null );
		Token::forget();
		delete_option( Lifecycle::STATE_OPTION );
		remove_filter( 'pre_http_request', array( $this, 'fake_http' ), 10 );
		remove_filter( 'pre_option_rewrite_rules', array( $this, 'pre_rewrite_rules' ) );
		$this->rewrite_rules = null;
		parent::tear_down();
	}

	/**
	 * What Google answers to the query: status and body.
	 *
	 * @var array{0: int, 1: string}
	 */
	private $google = array( 200, '{}' );

	/**
	 * The last body sent to Google.
	 *
	 * @var array<string, mixed>
	 */
	private $google_body = array();

	/**
	 * Calls made to Google.
	 *
	 * @var int
	 */
	private $google_calls = 0;

	public function fake_http( $pre, $args, $url ) {
		if ( 0 === strpos( $url, Client::API ) ) {
			++$this->google_calls;
			$this->google_body = json_decode( (string) $args['body'], true );
			return array(
				'headers'  => array(),
				'body'     => $this->google[1],
				'response' => array(
					'code'    => $this->google[0],
					'message' => '',
				),
				'cookies'  => array(),
			);
		}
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
		$this->assertNotFalse( wp_next_scheduled( 'perftitle_daily_check' ) );
		$events = 0;
		foreach ( (array) _get_cron_array() as $hooks ) {
			$events += count( $hooks['perftitle_daily_check'] ?? array() );
		}
		$this->assertSame( 1, $events, 'One daily check event, not one per timestamp.' );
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
		foreach ( array( (string) $draft, (string) $password, (string) $attach, 'https://other.example/x', '999999' ) as $page ) {
			$this->assertSame( 'perftitle_bad_page', $this->code( Starter::preview( $page ) ), $page );
			$this->assertSame( 'perftitle_bad_page', $this->code( Starter::start( $page, 'T', 14 ) ), $page );
		}
		$this->assertSame( array(), $this->requests );
		$this->assertNull( Tests::open() );
	}

	private function posts_page( array $fields = array() ): int {
		$this->set_permalink_structure( '/%postname%/' );
		$defaults = array(
			'post_type'  => 'page',
			'post_title' => 'Blog',
		);
		$blog     = self::factory()->post->create( $fields + $defaults );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_for_posts', $blog );
		return $blog;
	}

	public function test_posts_page_is_accepted_and_starts() {
		$blog         = $this->posts_page();
		$this->bodies = array( '<title>Blog Old</title>', '<title>Blog Old</title>', '<title>Blog Old</title>', '<title>New Blog Title</title>' );
		foreach ( array( (string) $blog, get_permalink( $blog ) ) as $page ) {
			$this->assertIsArray( Starter::preview( $page ), $page );
		}
		$row = Starter::start( (string) $blog, 'New Blog Title', 14 );
		$this->assertIsArray( $row );
		$this->assertSame( $blog, (int) $row['post_id'] );
		$this->assertSame( 'waiting', $row['state'] );
	}

	public function test_posts_page_keeps_the_other_refusals() {
		$draft = $this->posts_page( array( 'post_status' => 'draft' ) );
		$this->assertSame( 'perftitle_bad_page', $this->code( Starter::preview( (string) $draft ) ) );
		$locked = $this->posts_page( array( 'post_password' => 'x' ) );
		$this->assertSame( 'perftitle_bad_page', $this->code( Starter::start( (string) $locked, 'T', 14 ) ) );
		$this->posts_page();
		$this->bodies = array( '<title>A</title><meta name="robots" content="noindex">' );
		$this->assertSame( 'perftitle_not_testable', $this->code( Starter::preview( (string) get_option( 'page_for_posts' ) ) ) );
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

	public function test_shop_page_refused_by_address_and_id() {
		if ( ! function_exists( 'wc_get_page_id' ) ) {
			require_once __DIR__ . '/wc-stubs.php'; // Without WooCommerce, the shop page case still runs.
		}
		$shop = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'woocommerce_shop_page_id', $shop );
		foreach ( array( (string) $shop, get_permalink( $shop ) ) as $page ) {
			$this->assertSame( 'perftitle_bad_page', $this->code( Starter::preview( $page ) ), $page );
			$this->assertSame( 'perftitle_bad_page', $this->code( Starter::start( $page, 'T', 14 ) ), $page );
		}
		$this->assertSame( array(), $this->requests );
		$this->assertNull( Tests::open() );
	}

	public function test_start_refuses_noindex_after_the_too_soon_window() {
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
		// Past the window, so too-soon cannot be the reason: the refusal must come from reading the page.
		Periods::freeze( strtotime( '2026-04-04 18:00:00 UTC' ) );
		$this->bodies = array( '<title>A</title><meta name="robots" content="noindex">' );
		$this->assertSame( 'perftitle_not_testable', $this->code( Starter::start( (string) $id, 'New', 14 ) ) );
		$this->assertNull( Tests::open() );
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

	public function test_preview_numbers_from_google() {
		$id           = self::factory()->post->create();
		$this->google = array(
			200,
			'{"rows":[{"keys":["2026-02-03"],"clicks":3,"impressions":40},{"keys":["2026-02-16"],"clicks":4,"impressions":10},{"keys":["2026-03-01"],"clicks":1,"impressions":5}]}',
		);
		$queries      = get_num_queries();
		$preview      = Starter::preview( (string) $id );
		$this->assertLessThanOrEqual( 5, get_num_queries() - $queries );
		$this->assertCount( 1, $this->requests );
		$this->assertSame( 1, $this->google_calls, 'One to Google; the token is cached.' );
		$this->assertSame( '2026-02-02', $this->google_body['startDate'] );
		$this->assertSame( '2026-03-01', $this->google_body['endDate'] );
		$this->assertSame( 'web', $this->google_body['type'] );
		$this->assertSame( 'final', $this->google_body['dataState'] );
		$filter = $this->google_body['dimensionFilterGroups'][0]['filters'][0];
		$this->assertSame( array( 'page', 'equals', get_permalink( $id ) ), array( $filter['dimension'], $filter['operator'], $filter['expression'] ) );
		$this->assertSame(
			array(
				14 => array(
					'clicks'      => 5,
					'impressions' => 15,
				),
				28 => array(
					'clicks'      => 8,
					'impressions' => 55,
				),
			),
			$preview['numbers']
		);
	}

	public function test_preview_numbers_failures_refuse_nothing() {
		$id           = self::factory()->post->create();
		$this->google = array( 500, '' );
		$preview      = Starter::preview( (string) $id );
		$this->assertSame( '500', $preview['numbers_error'] );
		$this->assertArrayNotHasKey( 'numbers', $preview );
		$this->assertArrayHasKey( 'original_title', $preview );

		$this->google = array( 429, '{}' );
		$this->assertSame( "Google's limit for this property is used up for now", Starter::preview( (string) $id )['numbers_error'] );

		$this->google = array( 403, '{}' );
		$this->assertSame( 'The key no longer has access to this property', Starter::preview( (string) $id )['numbers_error'] );
		$state = json_decode( (string) get_option( Lifecycle::STATE_OPTION ), true );
		$this->assertNotEmpty( $state['google_403'] );

		$this->google = array( 200, '{}' );
		$this->assertSame( 0, Starter::preview( (string) $id )['numbers'][14]['clicks'] );
		$state = json_decode( (string) get_option( Lifecycle::STATE_OPTION ), true );
		$this->assertArrayNotHasKey( 'google_403', $state );
	}

	public function test_preview_not_connected_makes_no_google_call() {
		$id = self::factory()->post->create();
		delete_option( 'perftitle_google_key' );
		$preview = Starter::preview( (string) $id );
		$this->assertArrayNotHasKey( 'numbers', $preview );
		$this->assertArrayNotHasKey( 'numbers_error', $preview );
		$this->assertCount( 1, $this->requests );
		$this->assertSame( 0, $this->google_calls );
	}

	/**
	 * A permalink structure and a term to test.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $name     Term name.
	 */
	private function term_archive( string $taxonomy = 'category', string $name = 'Shoes' ): \WP_Term {
		// set_permalink_structure() drops the taxonomies' permastructs, so add them back.
		$this->set_permalink_structure( '/%postname%/' );
		create_initial_taxonomies();
		foreach ( array( 'perftitle_custom', 'private_tax' ) as $custom ) {
			register_taxonomy( $custom, 'post', array( 'public' => 'private_tax' !== $custom ) );
		}
		flush_rewrite_rules();
		$id = self::factory()->term->create(
			array(
				'taxonomy' => $taxonomy,
				'name'     => $name,
				'slug'     => sanitize_title( $name ),
			)
		);
		return get_term( $id, $taxonomy );
	}

	public function test_a_term_archive_starts_for_a_category_a_tag_and_a_public_taxonomy() {
		$this->bodies = array( '<title>Old</title>', '<title>Old</title>', '<title>Shoes for Every Day</title>' );
		foreach ( array( 'category', 'post_tag', 'perftitle_custom' ) as $taxonomy ) {
			global $wpdb;
			$wpdb->query( 'DELETE FROM ' . Lifecycle::table() ); // phpcs:ignore WordPress.DB
			$this->requests = array();
			$term           = $this->term_archive( $taxonomy, 'Shoes ' . $taxonomy );
			$link           = get_term_link( $term );
			$row            = Starter::start( $link, 'Shoes for Every Day', 14 );
			$this->assertIsArray( $row, $taxonomy );
			$this->assertSame( 'term', $row['object_type'] );
			$this->assertSame( $term->term_id, (int) $row['post_id'] );
			$this->assertSame( $link, $row['url'] );
			$this->assertContains( $row['state'], array( 'unconfirmed', 'waiting' ) );
			$this->assertSame( 'Shoes for Every Day', get_term_meta( $term->term_id, Store::META_KEY, true )['title'] );
		}
	}

	public function test_addresses_that_are_not_a_post_or_term_archive_are_refused() {
		$term    = $this->term_archive();
		$private = $this->term_archive( 'private_tax', 'Hidden' );
		$user    = self::factory()->user->create( array( 'user_login' => 'writer' ) );
		self::factory()->post->create( array( 'post_author' => $user ) );
		$bad = array(
			home_url( '/2026/03/' ),
			get_author_posts_url( $user ),
			home_url( '/category/' . $term->slug . '/page/2/' ),
			home_url( '/unknown-archive/' ),
		);
		// A non-public taxonomy may have no link from WordPress; then build the address by hand.
		$private_link = get_term_link( $private );
		$bad[]        = is_string( $private_link ) ? $private_link : home_url( '/private_tax/' . $private->slug . '/' );
		$bad[]        = home_url( '/?private_tax=' . $private->slug );
		foreach ( $bad as $page ) {
			foreach ( array( Starter::preview( $page ), Starter::start( $page, 'T', 14 ) ) as $result ) {
				$this->assertSame( 'perftitle_bad_page', $this->code( $result ), $page );
				$this->assertSame( 'This address is not a published post, page or archive of this site', $result->get_error_message() );
			}
		}
		$this->assertSame( array(), $this->requests );
		$this->assertIsArray( Starter::preview( (string) self::factory()->post->create() ) );
	}

	/**
	 * Rewrite rules to use instead of the stored ones, or null for the stored ones.
	 *
	 * @var array<string, string>|null
	 */
	private $rewrite_rules = null;

	public function pre_rewrite_rules( $pre ) {
		return null === $this->rewrite_rules ? $pre : $this->rewrite_rules;
	}

	/**
	 * A rewrite rule matches the non-viewable taxonomy's address, so the viewability check in term_for() is what refuses it.
	 */
	public function test_a_matching_address_of_a_non_viewable_taxonomy_is_refused() {
		$public  = $this->term_archive( 'perftitle_custom', 'Public Shoes' );
		$private = $this->term_archive( 'private_tax', 'Hidden' );
		// WordPress clears the query var of a taxonomy that is not publicly queryable, and term_for() skips a taxonomy
		// without one before it reaches the viewability check. Put it back on the registered object, so the check is reached.
		get_taxonomy( 'private_tax' )->query_var = 'private_tax';

		$this->rewrite_rules = array(
			'private_tax/([^/]+)/?$'      => 'index.php?private_tax=$matches[1]',
			'perftitle_custom/([^/]+)/?$' => 'index.php?perftitle_custom=$matches[1]',
		);
		add_filter( 'pre_option_rewrite_rules', array( $this, 'pre_rewrite_rules' ) );
		$public_page  = home_url( '/perftitle_custom/' . $public->slug . '/' );
		$private_page = home_url( '/private_tax/' . $private->slug . '/' );
		// The control: the rule is matched, so the public taxonomy's address is accepted (and fetched).
		$this->assertIsArray( Starter::preview( $public_page ), 'the control address' );
		$this->requests = array();
		foreach ( array( Starter::preview( $private_page ), Starter::start( $private_page, 'T', 14 ) ) as $result ) {
			$this->assertSame( 'perftitle_bad_page', $this->code( $result ), $private_page );
		}
		$this->assertSame( array(), $this->requests );
	}

	public function test_preview_of_a_term_archive() {
		$term    = $this->term_archive();
		$preview = Starter::preview( get_term_link( $term ) );
		$this->assertSame( 'term', $preview['object_type'] );
		$this->assertSame( 'Shoes (Category archive)', $preview['headline'] );
		$this->assertSame( $term->term_id, $preview['post_id'] );
		$this->assertSame( 'post', Starter::preview( (string) self::factory()->post->create() )['object_type'] );
	}

	private function description_page( string $current ): int {
		$this->bodies = array_fill( 0, 4, $current ? '<title>T</title><meta name="description" content="' . $current . '">' : '<title>T</title>' );
		return self::factory()->post->create();
	}

	/**
	 * Runs apart so the constant stays defined for this test only.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_description_test_starts_and_reads_the_old_text() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- simulates the SEO plugin.
		define( 'WPSEO_VERSION', '29.1' );
		$id  = $this->description_page( 'Old text' );
		$pre = Starter::preview( (string) $id );
		$this->assertSame( 'Old text', $pre['original_description'] );
		$row = Starter::start( (string) $id, 'New text', 14, 'description' );
		$this->assertIsArray( $row );
		$this->assertSame( 'description', $row['kind'] );
		$this->assertSame( 'Old text', $row['original_title'] );
		$this->assertSame( 'New text', $row['test_title'] );
		$this->assertSame( 'New text', get_post_meta( $id, Store::DESCRIPTION_KEY, true )['description'] );
		$this->assertSame( '', (string) get_post_meta( $id, Store::META_KEY, true ) );
	}

	/**
	 * Runs apart so the constant stays defined for this test only.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_page_without_a_description_tag_starts_with_an_empty_original() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- simulates the SEO plugin.
		define( 'WPSEO_VERSION', '29.1' );
		$id  = $this->description_page( '' );
		$row = Starter::start( (string) $id, 'New text', 14, 'description' );
		$this->assertIsArray( $row );
		$this->assertSame( '', $row['original_title'] );
	}

	/**
	 * Runs apart so the constant stays defined for this test only.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_one_open_test_across_kinds_and_same_text_and_term_refusals() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- simulates the SEO plugin.
		define( 'WPSEO_VERSION', '29.1' );
		$id = $this->description_page( 'Old text' );
		$this->assertSame( 'perftitle_same_title', $this->code( Starter::start( (string) $id, 'Old text', 14, 'description' ) ) );
		$this->assertSame( 'The test description is the same as the current one', Starter::start( (string) $id, 'Old text', 14, 'description' )->get_error_message() );
		$term = self::factory()->term->create_and_get( array( 'taxonomy' => 'category' ) );
		$this->assertSame( 'perftitle_bad_page', $this->code( Starter::start( get_term_link( $term ), 'New text', 14, 'description' ) ) );
		$this->assertIsArray( Starter::start( (string) $id, 'New text', 14, 'description' ) );
		$other = self::factory()->post->create();
		$this->assertSame( 'perftitle_test_open', $this->code( Starter::start( (string) $other, 'Title', 14 ) ) );
		$this->assertSame( 'perftitle_test_open', $this->code( Starter::start( (string) $other, 'Text', 14, 'description' ) ) );
	}

	/**
	 * Runs apart so the constant stays defined for this test only.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_title_test_open_blocks_a_description_test() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- simulates the SEO plugin.
		define( 'WPSEO_VERSION', '29.1' );
		$id = $this->description_page( 'Old text' );
		$this->assertIsArray( Starter::start( (string) $id, 'New Title', 14 ) );
		$this->assertSame( 'perftitle_test_open', $this->code( Starter::start( (string) $id, 'New text', 14, 'description' ) ) );
	}
}

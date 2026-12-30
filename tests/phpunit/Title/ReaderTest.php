<?php
/**
 * The site's read of its own page (SPEC §8 F2, F4).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Title;

use Performant\SeoTitleTesting\Core\Events;
use Performant\SeoTitleTesting\Title\Reader;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers Title\Reader.
 */
class ReaderTest extends WP_UnitTestCase {

	/**
	 * The last request seen.
	 *
	 * @var array{url: string, args: array}|null
	 */
	private $request;

	public function set_up() {
		parent::set_up();
		delete_option( 'perftitle_events' );
		$this->request = null;
	}

	private function answer( $body, int $code = 200 ): void {
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $body, $code ) {
				$this->request = array(
					'url'  => $url,
					'args' => $args,
				);
				if ( $body instanceof WP_Error ) {
					return $body;
				}
				return array(
					'headers'  => array(),
					'body'     => $body,
					'response' => array(
						'code'    => $code,
						'message' => '',
					),
					'cookies'  => array(),
				);
			},
			10,
			3
		);
	}

	public function test_request_arguments_and_decoded_title() {
		$id = self::factory()->post->create();
		$this->answer( '<html><head><title>Old Title &ndash;  Site</title></head></html>' );

		$result = Reader::read( $id );

		$this->assertSame( get_permalink( $id ), $this->request['url'] );
		$this->assertSame( 0, $this->request['args']['redirection'] );
		$this->assertSame( 10, $this->request['args']['timeout'] );
		$this->assertSame( 524288, $this->request['args']['limit_response_size'] );
		$this->assertSame( 'PerformantSeoTitleTesting/' . PERFTITLE_VERSION, $this->request['args']['user-agent'] );
		$this->assertSame( array(), $this->request['args']['cookies'] );
		$this->assertSame( 200, $result['status'] );
		$this->assertSame( 'Old Title – Site', $result['title'] );
	}

	public function test_entities_are_decoded_once() {
		$id = self::factory()->post->create();
		$this->answer( '<title>Fish &amp;amp; Chips</title>' );
		$this->assertSame( 'Fish &amp; Chips', Reader::read( $id )['title'] );
	}

	public function test_only_the_first_title_is_read() {
		$id = self::factory()->post->create();
		$this->answer( '<title>First</title><svg><title>Second</title></svg>' );
		$this->assertSame( 'First', Reader::read( $id )['title'] );
	}

	public function test_noindex_from_robots_and_googlebot() {
		$id = self::factory()->post->create();
		$this->answer( '<title>T</title><meta name="robots" content="index, NOINDEX">' );
		$this->assertTrue( Reader::read( $id )['noindex'] );

		remove_all_filters( 'pre_http_request' );
		$this->answer( '<title>T</title><meta name="googlebot" content="none">' );
		$this->assertTrue( Reader::read( $id )['noindex'] );

		remove_all_filters( 'pre_http_request' );
		$this->answer( '<title>T</title><meta name="robots" content="index, follow">' );
		$this->assertFalse( Reader::read( $id )['noindex'] );
	}

	public function test_description_is_read_normalised_first_tag_wins_and_empty_without_a_tag() {
		$id = self::factory()->post->create();
		$this->answer( '<title>T</title><meta name="description" content="Old &amp; text"><meta name="description" content="Second">' );
		$this->assertSame( 'Old & text', Reader::read( $id )['description'] );
		$this->answer( '<title>T</title><meta NAME="Description" content="  Upper  case ">' );
		$this->assertSame( 'Upper case', Reader::read( $id )['description'] );
		$this->answer( '<title>T</title>' );
		$this->assertSame( '', Reader::read( $id )['description'] );
	}

	public function test_canonical_is_returned() {
		$id = self::factory()->post->create();
		$this->answer( '<title>T</title><link rel="canonical" href="https://example.com/a/">' );
		$this->assertSame( 'https://example.com/a/', Reader::read( $id )['canonical'] );
	}

	public function test_failures_give_fetch_failed_and_one_event_without_the_url() {
		$id = self::factory()->post->create();
		foreach ( array( 301, 500 ) as $code ) {
			remove_all_filters( 'pre_http_request' );
			delete_option( 'perftitle_events' );
			$this->answer( '', $code );
			$result = Reader::read( $id );
			$this->assertWPError( $result );
			$this->assertSame( 'perftitle_fetch_failed', $result->get_error_code() );
			$this->assertStringContainsString( (string) $code, $result->get_error_message() );
			$this->assertSame( 502, $result->get_error_data()['status'] );
			$this->assertSame( 'Site Health → Status → loopback requests', $result->get_error_data()['fix'] );
			$this->assertSame( 1, Events::count( 'site_read' ) );
			$this->assertStringNotContainsString( get_permalink( $id ), wp_json_encode( get_option( 'perftitle_events' ) ) );
		}

		remove_all_filters( 'pre_http_request' );
		$this->answer( new WP_Error( 'http_request_failed', 'cURL error 28' ) );
		$result = Reader::read( $id );
		$this->assertSame( 'This site could not read its own page: cURL error 28', $result->get_error_message() );
	}

	public function test_no_title_element() {
		$id = self::factory()->post->create();
		$this->answer( '<html><head></head></html>' );
		$result = Reader::read( $id );
		$this->assertSame( 'perftitle_fetch_failed', $result->get_error_code() );
		$this->assertSame( 'The page has no <title> element', $result->get_error_message() );
	}

	public function test_long_non_ascii_title_comes_back_intact() {
		$id    = self::factory()->post->create();
		$title = str_repeat( 'Ünï', 80 ) . ' 🚀 ' . str_repeat( 'é', 10 );
		$title = mb_substr( $title, 0, 255 );
		$this->answer( '<title>' . esc_html( $title ) . '</title>' );
		$this->assertSame( $title, Reader::read( $id )['title'] );
	}

	public function test_normalise_and_same() {
		$this->assertSame( 'A & B – C', Reader::normalise( "  A &amp;\t B\n&ndash;  C " ) );
		$this->assertTrue( Reader::same( 'A &amp; B', "A  &\nB" ) );
		$this->assertFalse( Reader::same( 'Title', 'title' ) );
	}

	public function test_no_permalink_gives_fetch_failed_without_a_request() {
		$id = 999999;
		$this->assertFalse( get_permalink( $id ) );
		$this->answer( '<title>T</title>' );

		$result = Reader::read( $id );

		$this->assertWPError( $result );
		$this->assertSame( 'perftitle_fetch_failed', $result->get_error_code() );
		$this->assertSame( 502, $result->get_error_data()['status'] );
		$this->assertNull( $this->request );
		$this->assertSame( 1, Events::count( 'site_read' ) );
	}

	public function test_robots_meta_in_the_body_counts_as_noindex() {
		$id = self::factory()->post->create();
		$this->answer( '<html><head><title>T</title></head><body><meta name="robots" content="noindex"></body></html>' );
		$this->assertTrue( Reader::read( $id )['noindex'] );
	}

	/**
	 * Documents a known limit, not a wanted result: WP_HTML_Tag_Processor reports an SVG title that comes
	 * before the head's title first, so the reader takes it. Changing the parse order is out of scope.
	 */
	public function test_svg_title_ahead_of_the_head_title_is_read_first() {
		$id = self::factory()->post->create();
		$this->answer( '<html><head><svg><title>Icon</title></svg><title>Real</title></head></html>' );
		$this->assertSame( 'Icon', Reader::read( $id )['title'] );
	}

	public function test_canonical_differs() {
		$this->assertFalse( Reader::canonical_differs( 'HTTPS://Example.com/a/', 'https://example.com/a' ) );
		$this->assertTrue( Reader::canonical_differs( 'https://example.com/b', 'https://example.com/a' ) );
	}

	public function test_read_url_gives_what_read_gives() {
		$id = self::factory()->post->create();
		$this->answer( '<html><head><title>Same</title><link rel="canonical" href="https://example.com/a/"></head></html>' );
		$this->assertSame( Reader::read( $id ), Reader::read_url( get_permalink( $id ) ) );
		$this->assertWPError( Reader::read_url( '' ) );
	}
}

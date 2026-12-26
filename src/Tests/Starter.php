<?php
/**
 * F2 Start a test: check a page, then start the test (SPEC §8 F2).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests;

use DateTimeZone;
use Performant\SeoTitleTesting\Core\Jobs;
use Performant\SeoTitleTesting\Google\Client;
use Performant\SeoTitleTesting\Google\Property;
use Performant\SeoTitleTesting\Jobs\DailyJob;
use Performant\SeoTitleTesting\Periods;
use Performant\SeoTitleTesting\Tests;
use Performant\SeoTitleTesting\Title\Reader;
use Performant\SeoTitleTesting\Title\Store;
use WP_Error;
use WP_Post;

/**
 * The only code that applies a title, and only inside the owner's Start (Must never 3).
 */
final class Starter {

	private const MAX_TITLE   = 255;
	private const MAX_STORED  = 1000;
	private const MAX_ERROR   = 255;
	private const BAD_PAGE    = 'This address is not a published post or page of this site';
	private const TIME_FORMAT = 'Y-m-d H:i:s';

	/**
	 * Step 1: check a page.
	 *
	 * @param string $page A post ID or an address on this site.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function preview( string $page ) {
		$post = self::resolve( $page );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$read = self::read_testable( $post );
		if ( is_wp_error( $read ) ) {
			return $read;
		}
		$url    = (string) get_permalink( $post );
		$result = array(
			'post_id'        => $post->ID,
			'url'            => $url,
			'headline'       => get_the_title( $post ),
			'original_title' => $read['title'],
		);
		return $result + self::numbers( $url );
	}

	/**
	 * Step 1.3: the page's own numbers from Google. A failure refuses nothing.
	 *
	 * @param string $url The page's permalink.
	 * @return array<string, mixed> `numbers` or `numbers_error`; empty when not connected.
	 */
	private static function numbers( string $url ): array {
		if ( ! Property::is_connected() ) {
			return array();
		}
		$numbers = ( new Client() )->page_numbers( (string) get_option( Property::PROPERTY_OPTION ), $url );
		if ( is_wp_error( $numbers ) ) {
			return array( 'numbers_error' => Client::numbers_reason( $numbers ) );
		}
		return array( 'numbers' => $numbers );
	}

	/**
	 * Step 2: start a test.
	 *
	 * @param string $page  A post ID or an address on this site.
	 * @param string $title The test title as typed.
	 * @param int    $days  14 or 28.
	 * @return array<string, mixed>|WP_Error The new row.
	 */
	public static function start( string $page, string $title, int $days ) {
		$post = self::resolve( $page );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$refusal = self::refuse_start( $post, $days );
		if ( $refusal ) {
			return $refusal;
		}
		$title = Reader::normalise( sanitize_text_field( $title ) );
		if ( '' === $title || mb_strlen( $title ) > self::MAX_TITLE ) {
			return new WP_Error( 'perftitle_bad_title', 'The test title must be 1 to 255 characters', array( 'status' => 400 ) );
		}
		$read = self::read_testable( $post );
		if ( is_wp_error( $read ) ) {
			return $read;
		}
		if ( Reader::same( $title, $read['title'] ) ) {
			return new WP_Error( 'perftitle_same_title', 'The test title is the same as the title the page has now', array( 'status' => 400 ) );
		}
		if ( ! Tests::make_room() ) {
			return new WP_Error( 'perftitle_full', 'The list of tests is full', array( 'status' => 409 ) );
		}
		$id = self::write_row( $post, $read['title'], $title, $days );
		if ( $id < 1 ) {
			return new WP_Error( 'perftitle_no_table', 'The test could not be saved', array( 'status' => 503 ) );
		}
		Store::set( $post->ID, $title );
		Store::log( $id, $post->ID, 'applied', $read['title'], $title );
		Jobs::schedule_daily( DailyJob::HOOK );
		self::second_read( $id, $post->ID, $title );
		return Tests::get( $id ) ?? array();
	}

	/**
	 * Step 1.1: the post a page string names, or the refusal. Also F10's rule for the pages it lists.
	 *
	 * @param string $page Digits (a post ID) or an address.
	 * @return WP_Post|WP_Error
	 */
	public static function resolve( string $page ) {
		$id = self::post_id_for( trim( $page ) );
		if ( $id < 1 ) {
			return self::bad_page();
		}
		$post = get_post( $id );
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return self::bad_page();
		}
		$type = get_post_type_object( $post->post_type );
		if ( ! $type || ! $type->public || 'attachment' === $post->post_type ) {
			return self::bad_page();
		}
		if ( function_exists( 'wc_get_page_id' ) && wc_get_page_id( 'shop' ) === $post->ID ) {
			return self::bad_page();
		}
		return $post;
	}

	/**
	 * The post ID a string names, 0 when none.
	 *
	 * @param string $page Digits or an address.
	 */
	private static function post_id_for( string $page ): int {
		if ( ctype_digit( $page ) ) {
			return (int) $page;
		}
		$home_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$host      = wp_parse_url( $page, PHP_URL_HOST );
		if ( ! is_string( $host ) || ! is_string( $home_host ) || strtolower( $host ) !== strtolower( $home_host ) ) {
			return 0;
		}
		$bare = untrailingslashit( (string) strtok( $page, '?#' ) );
		if ( untrailingslashit( home_url() ) === $bare ) {
			return 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		}
		$id = (int) url_to_postid( $page );
		return $id > 0 ? $id : self::posts_page_for( $page );
	}

	/**
	 * The posts page's ID when the address is its permalink: core's url_to_postid() reads that address as the posts index, not a page.
	 *
	 * @param string $page An address on this site.
	 */
	private static function posts_page_for( string $page ): int {
		$posts_page = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_for_posts' ) : 0;
		$link       = $posts_page ? get_permalink( $posts_page ) : false;
		if ( ! $link ) {
			return 0;
		}
		return untrailingslashit( (string) strtok( $page, '?#' ) ) === untrailingslashit( $link ) ? $posts_page : 0;
	}

	/**
	 * Step 1.2: read the page and refuse what can't be tested.
	 *
	 * @param WP_Post $post The post.
	 * @return array{status: int, title: string, noindex: bool, canonical: ?string}|WP_Error
	 */
	private static function read_testable( WP_Post $post ) {
		$read = Reader::read( $post->ID );
		if ( is_wp_error( $read ) ) {
			return $read;
		}
		if ( $read['noindex'] ) {
			return new WP_Error( 'perftitle_not_testable', 'This page asks search engines not to index it', array( 'status' => 400 ) );
		}
		$canonical = $read['canonical'];
		if ( null !== $canonical && Reader::canonical_differs( $canonical, (string) get_permalink( $post ) ) ) {
			return new WP_Error(
				'perftitle_not_testable',
				'This page names another address as its canonical: ' . $canonical . '. Search Console counts its clicks under that address',
				array( 'status' => 400 )
			);
		}
		return $read;
	}

	/**
	 * The refusals of Start between step 1.1 and the title: connection, open test, too soon.
	 *
	 * @param WP_Post $post The post.
	 * @param int     $days Test length.
	 */
	private static function refuse_start( WP_Post $post, int $days ): ?WP_Error {
		if ( ! Property::is_connected() ) {
			return new WP_Error( 'perftitle_not_connected', 'Connect Search Console first', array( 'status' => 409 ) );
		}
		$open = Tests::open();
		if ( $open ) {
			return new WP_Error(
				'perftitle_test_open',
				'Test #' . $open['id'] . ' is still open. Keep or restore its title first',
				array( 'status' => 409 )
			);
		}
		$last = Tests::last_title_change( $post->ID );
		if ( null === $last || ! Periods::too_soon( $last, $days ) ) {
			return null;
		}
		$changed  = Periods::day( $last );
		$earliest = Periods::earliest_start( $last, $days );
		return new WP_Error(
			'perftitle_too_soon',
			sprintf(
				"This page's title last changed on %1\$s. A new %2\$d-day test can start on %3\$s, when its baseline has one title throughout",
				self::show_date( $changed ),
				$days,
				self::show_date( $earliest )
			),
			array(
				'status'     => 409,
				'changed_on' => $changed,
				'earliest'   => $earliest,
			)
		);
	}

	/**
	 * Insert the row and hand an earlier kept title's `applied` over.
	 *
	 * @param WP_Post $post     The post.
	 * @param string  $original The title the page has now.
	 * @param string  $title    The test title.
	 * @param int     $days     Test length.
	 * @return int The new id, 0 on failure.
	 */
	private static function write_row( WP_Post $post, string $original, string $title, int $days ): int {
		$prior             = Tests::applied_for_post( $post->ID );
		list( $from, $to ) = Periods::baseline( Periods::today(), $days );
		$fields            = array(
			'post_id'        => $post->ID,
			'url'            => (string) get_permalink( $post ),
			'original_title' => mb_substr( $original, 0, self::MAX_STORED ),
			'test_title'     => $title,
			'length_days'    => $days,
			'state'          => Tests::UNCONFIRMED,
			'decision'       => '',
			'applied'        => 1,
			'started_at'     => Periods::now()->format( self::TIME_FORMAT ),
			'baseline_start' => $from,
			'baseline_end'   => $to,
		);
		if ( $prior ) {
			$fields['prior_test_id'] = (int) $prior['id'];
		}
		$id = Tests::create( $fields );
		if ( $id && $prior ) {
			Tests::update( (int) $prior['id'], array( 'applied' => 0 ) );
		}
		return $id;
	}

	/**
	 * Step 2.6: read the page again and record what it shows.
	 *
	 * @param int    $id      Test id.
	 * @param int    $post_id Post ID.
	 * @param string $title   The test title.
	 */
	private static function second_read( int $id, int $post_id, string $title ): void {
		$read = Reader::read( $post_id );
		if ( is_wp_error( $read ) ) {
			Tests::transition(
				$id,
				array( Tests::UNCONFIRMED ),
				array(
					'last_error' => mb_substr( $read->get_error_message(), 0, self::MAX_ERROR ),
					'fail_count' => 0,
				)
			);
			return;
		}
		if ( Reader::same( $title, $read['title'] ) ) {
			Tests::transition(
				$id,
				array( Tests::UNCONFIRMED ),
				array(
					'state'       => Tests::WAITING,
					'seen_at'     => Periods::now()->format( self::TIME_FORMAT ),
					'found_title' => null,
				)
			);
			return;
		}
		Tests::transition( $id, array( Tests::UNCONFIRMED ), array( 'found_title' => mb_substr( $read['title'], 0, self::MAX_STORED ) ) );
	}

	/**
	 * A Pacific day in the site's date format.
	 *
	 * @param string $day `Y-m-d`.
	 */
	private static function show_date( string $day ): string {
		return (string) wp_date( (string) get_option( 'date_format' ), (int) strtotime( $day . ' 12:00:00 UTC' ), new DateTimeZone( 'UTC' ) );
	}

	/**
	 * The refusal of step 1.1.
	 */
	private static function bad_page(): WP_Error {
		return new WP_Error( 'perftitle_bad_page', self::BAD_PAGE, array( 'status' => 400 ) );
	}
}

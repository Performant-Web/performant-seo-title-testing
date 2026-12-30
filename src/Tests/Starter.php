<?php
/**
 * F2 Start a test: check a page, then start the test (SPEC §8 F2).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests;

use DateTimeZone;
use Performant\SeoTitleTesting\Admin\Labels;
use Performant\SeoTitleTesting\Core\Jobs;
use Performant\SeoTitleTesting\Google\Client;
use Performant\SeoTitleTesting\Google\Property;
use Performant\SeoTitleTesting\Jobs\DailyJob;
use Performant\SeoTitleTesting\Periods;
use Performant\SeoTitleTesting\Tests;
use Performant\SeoTitleTesting\Title\Override;
use Performant\SeoTitleTesting\Title\Reader;
use Performant\SeoTitleTesting\Title\Store;
use WP_Error;
use WP_Post;
use WP_Term;

/**
 * The only code that applies a title, and only inside the owner's Start (Must never 3).
 */
final class Starter {

	private const MAX_TITLE   = 255;
	private const MAX_STORED  = 1000;
	private const MAX_ERROR   = 255;
	private const BAD_PAGE    = 'This address is not a published post, page or archive of this site';
	private const TIME_FORMAT = 'Y-m-d H:i:s';

	/**
	 * Step 1: check a page.
	 *
	 * @param string $page A post ID or an address on this site.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function preview( string $page ) {
		$target = self::resolve_target( $page );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		$read = self::read_testable( $target );
		if ( is_wp_error( $read ) ) {
			return $read;
		}
		$result = array(
			'post_id'        => $target['id'],
			'object_type'    => $target['object_type'],
			'url'            => $target['url'],
			'headline'       => $target['headline'],
			'original_title' => $read['title'],
		);
		if ( Override::description_supported() ) {
			$result['original_description'] = $read['description'];
		}
		return $result + self::numbers( $target['url'] );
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
	 * @param string $title The test title (or description) as typed.
	 * @param int    $days  14 or 28.
	 * @param string $kind  title or description (F13).
	 * @return array<string, mixed>|WP_Error The new row.
	 */
	public static function start( string $page, string $title, int $days, string $kind = 'title' ) {
		$is_desc = 'description' === $kind;
		$word    = $is_desc ? 'description' : 'title';
		if ( $is_desc && ! Override::description_supported() ) {
			return new WP_Error( 'perftitle_no_seo_plugin', 'Meta description tests need Yoast SEO or Rank Math', array( 'status' => 400 ) );
		}
		$target = self::resolve_target( $page );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		if ( $is_desc && 'term' === $target['object_type'] ) {
			return new WP_Error( 'perftitle_bad_page', 'This address is not a published post or page of this site', array( 'status' => 400 ) );
		}
		$refusal = self::refuse_start( $target, $days );
		if ( $refusal ) {
			return $refusal;
		}
		$title = Reader::normalise( sanitize_text_field( $title ) );
		if ( '' === $title || mb_strlen( $title ) > self::MAX_TITLE ) {
			return new WP_Error( 'perftitle_bad_title', "The test $word must be 1 to 255 characters", array( 'status' => 400 ) );
		}
		$read = self::read_testable( $target );
		if ( is_wp_error( $read ) ) {
			return $read;
		}
		$current = $is_desc ? $read['description'] : $read['title'];
		if ( Reader::same( $title, $current ) ) {
			$message = $is_desc ? 'The test description is the same as the current one' : 'The test title is the same as the title the page has now';
			return new WP_Error( 'perftitle_same_title', $message, array( 'status' => 400 ) );
		}
		if ( ! Tests::make_room() ) {
			return new WP_Error( 'perftitle_full', 'The list of tests is full', array( 'status' => 409 ) );
		}
		$id = self::write_row( $target, $current, $title, $days, $kind );
		if ( $id < 1 ) {
			return new WP_Error( 'perftitle_no_table', 'The test could not be saved', array( 'status' => 503 ) );
		}
		if ( $is_desc ) {
			Store::set_description( $target['id'], $title );
		} elseif ( 'term' === $target['object_type'] ) {
			Store::set_term( $target['id'], $title );
		} else {
			Store::set( $target['id'], $title );
		}
		Store::log( $id, $target['id'], 'applied', $current, $title, '', $target['object_type'], $kind );
		Jobs::schedule_daily( DailyJob::HOOK );
		self::second_read( $id, $target['url'], $title, $is_desc );
		return Tests::get( $id ) ?? array();
	}

	/**
	 * Step 1.1 (F12): the post or the term archive a page string names, or the refusal.
	 *
	 * @param string $page Digits (a post ID) or an address.
	 * @return array{object_type: string, id: int, url: string, headline: string}|WP_Error
	 */
	public static function resolve_target( string $page ) {
		$post = self::resolve( $page );
		if ( $post instanceof WP_Post ) {
			return array(
				'object_type' => 'post',
				'id'          => $post->ID,
				'url'         => (string) get_permalink( $post ),
				'headline'    => get_the_title( $post ),
			);
		}
		$term = ctype_digit( trim( $page ) ) ? null : self::term_for( trim( $page ) );
		$link = $term ? get_term_link( $term ) : null;
		if ( ! $term || ! is_string( $link ) ) {
			return self::bad_page();
		}
		return array(
			'object_type' => 'term',
			'id'          => $term->term_id,
			'url'         => $link,
			'headline'    => Labels::term_label( $term ),
		);
	}

	/**
	 * The term whose archive page 1 an address is, by the rewrite rules WordPress itself matches (SPEC §15.10).
	 *
	 * @param string $page An address.
	 */
	private static function term_for( string $page ): ?WP_Term {
		global $wp_rewrite;
		$home = wp_parse_url( home_url() );
		$url  = wp_parse_url( $page );
		if ( ! is_array( $home ) || ! is_array( $url ) || strtolower( (string) ( $url['host'] ?? '' ) ) !== strtolower( (string) ( $home['host'] ?? '' ) ) ) {
			return null;
		}
		$path = substr( (string) ( $url['path'] ?? '' ), strlen( (string) ( $home['path'] ?? '' ) ) );
		$path = trim( $path, '/' );
		$vars = self::match_rewrite( $path, $wp_rewrite->wp_rewrite_rules() );
		if ( '' === $path || null === $vars || (int) ( $vars['paged'] ?? 1 ) > 1 ) {
			return null;
		}
		foreach ( get_taxonomies( array(), 'objects' ) as $taxonomy ) {
			$var = $taxonomy->query_var;
			if ( ! $var || empty( $vars[ $var ] ) || ! is_string( $vars[ $var ] ) || ! is_taxonomy_viewable( $taxonomy ) ) {
				continue;
			}
			$slug = wp_basename( $vars[ $var ] ); // A nested path is reduced to its last segment, as WP_Query does.
			$term = get_term_by( 'slug', $slug, $taxonomy->name );
			return $term instanceof WP_Term ? $term : null;
		}
		return null;
	}

	/**
	 * The query variables of the first rewrite rule a path matches.
	 *
	 * @param string                      $path  Path below the home address, no slashes at the ends.
	 * @param array<string, string>|false $rules The rewrite rules.
	 * @return array<string, mixed>|null
	 */
	private static function match_rewrite( string $path, $rules ): ?array {
		$vars = array();
		foreach ( (array) $rules as $pattern => $query ) {
			if ( ! preg_match( "#^$pattern#", $path, $m ) ) {
				continue;
			}
			$query = (string) preg_replace_callback(
				'/\$matches\[(\d+)\]/',
				static fn( array $n ): string => rawurlencode( $m[ (int) $n[1] ] ?? '' ),
				(string) preg_replace( '!^.+\?!', '', (string) $query )
			);
			wp_parse_str( $query, $vars );
			return array_combine( array_map( 'strval', array_keys( $vars ) ), $vars );
		}
		return null;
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
	 * @param array{object_type: string, id: int, url: string, headline: string} $target The post or term.
	 * @return array{status: int, title: string, description: string, noindex: bool, canonical: ?string}|WP_Error
	 */
	private static function read_testable( array $target ) {
		$read = Reader::read_url( $target['url'] );
		if ( is_wp_error( $read ) ) {
			return $read;
		}
		if ( $read['noindex'] ) {
			return new WP_Error( 'perftitle_not_testable', 'This page asks search engines not to index it', array( 'status' => 400 ) );
		}
		$canonical = $read['canonical'];
		if ( null !== $canonical && Reader::canonical_differs( $canonical, $target['url'] ) ) {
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
	 * @param array{object_type: string, id: int, url: string, headline: string} $target The post or term.
	 * @param int                                                                $days   Test length.
	 */
	private static function refuse_start( array $target, int $days ): ?WP_Error {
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
		$change = Tests::last_change( $target['id'], $target['object_type'] );
		$last   = $change['time'];
		if ( null === $last || ! Periods::too_soon( $last, $days ) ) {
			return null;
		}
		$word     = $change['kind'];
		$changed  = Periods::day( $last );
		$earliest = Periods::earliest_start( $last, $days );
		return new WP_Error(
			'perftitle_too_soon',
			sprintf(
				"This page's %4\$s last changed on %1\$s. A new %2\$d-day test can start on %3\$s, when its baseline has one %4\$s throughout",
				self::show_date( $changed ),
				$days,
				self::show_date( $earliest ),
				$word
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
	 * @param array{object_type: string, id: int, url: string, headline: string} $target   The post or term.
	 * @param string                                                             $original The title the page has now.
	 * @param string                                                             $title    The test title.
	 * @param int                                                                $days     Test length.
	 * @param string                                                             $kind     title or description.
	 * @return int The new id, 0 on failure.
	 */
	private static function write_row( array $target, string $original, string $title, int $days, string $kind ): int {
		$prior             = Tests::applied_for_object( $target['object_type'], $target['id'], $kind );
		list( $from, $to ) = Periods::baseline( Periods::today(), $days );
		$fields            = array(
			'object_type'    => $target['object_type'],
			'kind'           => $kind,
			'post_id'        => $target['id'],
			'url'            => $target['url'],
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
	 * @param int    $id    Test id.
	 * @param string $url   The page's address.
	 * @param string $title The test title.
	 * @param bool   $is_desc Whether to compare the description rather than the title.
	 */
	private static function second_read( int $id, string $url, string $title, bool $is_desc ): void {
		$read = Reader::read_url( $url );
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
		$found = $is_desc ? $read['description'] : $read['title'];
		if ( Reader::same( $title, $found ) ) {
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
		Tests::transition( $id, array( Tests::UNCONFIRMED ), array( 'found_title' => mb_substr( $found, 0, self::MAX_STORED ) ) );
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

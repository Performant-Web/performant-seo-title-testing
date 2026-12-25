<?php
/**
 * The calls to Google's Search Console API (SPEC §8 F1 step 4, F4).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Google;

use Performant\SeoTitleTesting\Core\Http;
use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Periods;
use WP_Error;

/**
 * One instance is one run: a 401 is answered once with a new token and a repeat of the call; a second
 * 401 on the same instance is treated as a 403. The token never goes into an error.
 */
final class Client {

	public const API       = 'https://www.googleapis.com/webmasters/v3';
	public const INSPECT   = 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect';
	public const STATE_403 = 'google_403';

	/**
	 * Whether this run has used its one 401 retry.
	 *
	 * @var bool
	 */
	private $retried;

	/**
	 * A run spread over several requests passes `retry_used()` of the last one, so it keeps its one 401 retry.
	 *
	 * @param bool $retry_used Whether the run has already used its 401 retry.
	 */
	public function __construct( bool $retry_used = false ) {
		$this->retried = $retry_used;
	}

	/**
	 * Whether the run's one 401 retry has been used.
	 */
	public function retry_used(): bool {
		return $this->retried;
	}

	/**
	 * The properties the key can see, as Google returned them.
	 *
	 * @return string[]|WP_Error `perftitle_api_disabled`, or `perftitle_google_unreachable` with the detail in `data['error']`.
	 */
	public function sites() {
		$response = $this->get( '/sites', 'google_sites' );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$urls = array();
		foreach ( (array) ( $response['json']['siteEntry'] ?? array() ) as $entry ) {
			if ( is_array( $entry ) && is_string( $entry['siteUrl'] ?? null ) ) {
				$urls[] = $entry['siteUrl'];
			}
		}
		return $urls;
	}

	/**
	 * One Search Analytics query for a property (`type: web` is always added).
	 *
	 * @param string               $site_url The property, as Google lists it.
	 * @param array<string, mixed> $body     The request body.
	 * @return array<int, array<string, mixed>>|WP_Error The rows; the errors of `sites()`.
	 */
	public function query( string $site_url, array $body ) {
		$body['type'] = 'web';
		$response     = $this->get( '/sites/' . rawurlencode( $site_url ) . '/searchAnalytics/query', 'google_query', $body );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		Lifecycle::set_state( self::STATE_403, null );
		$rows = $response['json']['rows'] ?? array();
		return is_array( $rows ) ? array_values( array_filter( $rows, 'is_array' ) ) : array();
	}

	/**
	 * F4 step 3: one URL inspection of a page.
	 *
	 * @param string $site_url The property.
	 * @param string $url      The tested page's URL.
	 * @return array{link: string|null, crawl: string|null}|WP_Error The result link and the UTC crawl time.
	 */
	public function inspect( string $site_url, string $url ) {
		$response = $this->get(
			self::INSPECT,
			'google_inspect',
			array(
				'inspectionUrl' => $url,
				'siteUrl'       => $site_url,
				'languageCode'  => 'en-US',
			)
		);
		if ( is_wp_error( $response ) ) {
			return self::answer( $response, true );
		}
		$result = (array) ( $response['json']['inspectionResult'] ?? array() );
		$link   = $result['inspectionResultLink'] ?? null;
		$crawl  = $result['indexStatusResult']['lastCrawlTime'] ?? null;
		return array(
			'link'  => is_string( $link ) ? $link : null,
			'crawl' => is_string( $crawl ) ? Periods::parse_crawl_time( $crawl ) : null,
		);
	}

	/**
	 * F5: whether Google still calls any day of the range incomplete (`dataState: all`).
	 *
	 * @param string $site_url The property.
	 * @param string $start    First day, `Y-m-d`.
	 * @param string $end      Last day, `Y-m-d`.
	 * @return array{incomplete: bool}|WP_Error
	 */
	public function finality( string $site_url, string $start, string $end ) {
		$response = $this->get(
			'/sites/' . rawurlencode( $site_url ) . '/searchAnalytics/query',
			'google_query',
			array(
				'startDate'  => $start,
				'endDate'    => $end,
				'dimensions' => array( 'date' ),
				'dataState'  => 'all',
				'type'       => 'web',
			)
		);
		if ( is_wp_error( $response ) ) {
			return self::answer( $response, false );
		}
		// SPEC §15.3: an absent first_incomplete_date means the data is final.
		$first = $response['json']['metadata']['first_incomplete_date'] ?? null;
		return array( 'incomplete' => is_string( $first ) && $first <= $end );
	}

	/**
	 * F5: the clicks, impressions and position of one page, or of the rest of the site, over a range.
	 *
	 * @param string $site_url The property.
	 * @param string $url      The page's URL.
	 * @param string $start    First day, `Y-m-d`.
	 * @param string $end      Last day, `Y-m-d`.
	 * @param bool   $rest     True for every page except `$url`.
	 * @return array{clicks: int, impressions: int, position: float|null}|WP_Error
	 */
	public function numbers( string $site_url, string $url, string $start, string $end, bool $rest ) {
		$rows = $this->query(
			$site_url,
			array(
				'startDate'             => $start,
				'endDate'               => $end,
				'dimensionFilterGroups' => array(
					array(
						'filters' => array(
							array(
								'dimension'  => 'page',
								'operator'   => $rest ? 'notEquals' : 'equals',
								'expression' => $url,
							),
						),
					),
				),
			)
		);
		if ( is_wp_error( $rows ) ) {
			return self::answer( $rows, false );
		}
		$row = $rows[0] ?? null;
		return array(
			'clicks'      => $row ? (int) round( (float) ( $row['clicks'] ?? 0 ) ) : 0,
			'impressions' => $row ? (int) round( (float) ( $row['impressions'] ?? 0 ) ) : 0,
			'position'    => isset( $row['position'] ) ? round( (float) $row['position'], 2 ) : null,
		);
	}

	/**
	 * F11: the clicks and impressions of one page, or of the rest of the site, for each day of a range.
	 *
	 * @param string $site_url The property.
	 * @param string $url      The page's URL, exactly as `numbers()` sends it.
	 * @param string $start    First day, `Y-m-d`.
	 * @param string $end      Last day, `Y-m-d`.
	 * @param bool   $rest     True for every page except `$url`.
	 * @return array<string, array{clicks: int, impressions: int}>|WP_Error Days with rows, by date.
	 */
	public function daily( string $site_url, string $url, string $start, string $end, bool $rest ) {
		$rows = $this->query(
			$site_url,
			array(
				'startDate'             => $start,
				'endDate'               => $end,
				'dimensions'            => array( 'date' ),
				'dimensionFilterGroups' => array(
					array(
						'filters' => array(
							array(
								'dimension'  => 'page',
								'operator'   => $rest ? 'notEquals' : 'equals',
								'expression' => $url,
							),
						),
					),
				),
				// A test spans two periods of at most 28 days plus the wait for a crawl.
				'rowLimit'              => 1000,
			)
		);
		if ( is_wp_error( $rows ) ) {
			if ( '403' === ( $rows->get_error_data()['error'] ?? '' ) ) {
				Lifecycle::set_state( self::STATE_403, gmdate( 'Y-m-d H:i:s' ) );
			}
			return $rows;
		}
		$days = array();
		foreach ( $rows as $row ) {
			$day = $row['keys'][0] ?? null;
			if ( is_string( $day ) ) {
				$days[ $day ] = array(
					'clicks'      => (int) round( (float) ( $row['clicks'] ?? 0 ) ),
					'impressions' => (int) round( (float) ( $row['impressions'] ?? 0 ) ),
				);
			}
		}
		return $days;
	}

	/**
	 * F4's answer table: the error of a call as the daily check reports it.
	 *
	 * @param WP_Error $error     An error of `get()` or `query()`.
	 * @param bool     $inspected Whether the call was the URL inspection.
	 */
	private static function answer( WP_Error $error, bool $inspected ): WP_Error {
		$code = $error->get_error_code();
		if ( 'perftitle_api_disabled' === $code ) {
			return $error;
		}
		$data   = (array) $error->get_error_data();
		$detail = 'perftitle_key_rejected' === $code ? '403' : (string) ( $data['error'] ?? $code );
		$build  = static fn( string $code, string $message, int $status ) => new WP_Error( $code, $message, array( 'status' => $status ) );
		if ( '400' === $detail && $inspected ) {
			return $build( 'perftitle_google_bad_url', __( "Google says this address isn't part of the connected property", 'performant-seo-title-testing' ), 400 );
		}
		if ( '400' === $detail ) {
			return $build( 'perftitle_google_bad_request', mb_substr( (string) ( $data['message'] ?? '' ), 0, 200 ), 400 );
		}
		if ( '401' === $detail || '403' === $detail ) {
			return $build( 'perftitle_google_forbidden', __( 'The key no longer has access to this property', 'performant-seo-title-testing' ), 403 );
		}
		if ( '429' === $detail ) {
			return $build( 'perftitle_google_limit', __( "Google's limit for this property is used up for now", 'performant-seo-title-testing' ), 429 );
		}
		return $build( 'perftitle_google_failed', $detail, 502 );
	}

	/**
	 * F2 step 1.3: a page's clicks and impressions for the last 14 and 28 days (final data only).
	 *
	 * @param string $site_url The property.
	 * @param string $page_url The page's permalink.
	 * @return array{14: array{clicks: int, impressions: int}, 28: array{clicks: int, impressions: int}}|WP_Error
	 */
	public function page_numbers( string $site_url, string $page_url ) {
		list( $from28, $to ) = Periods::baseline( Periods::today(), 28 );
		list( $from14 )      = Periods::baseline( Periods::today(), 14 );
		$rows                = $this->query(
			$site_url,
			array(
				'startDate'             => $from28,
				'endDate'               => $to,
				'dimensions'            => array( 'date' ),
				'dimensionFilterGroups' => array(
					array(
						'filters' => array(
							array(
								'dimension'  => 'page',
								'operator'   => 'equals',
								'expression' => $page_url,
							),
						),
					),
				),
				'rowLimit'              => 28,
				// SPEC §8 F2 step 1.3: final data only, named here rather than left to the API's default.
				'dataState'             => 'final',
			)
		);
		if ( is_wp_error( $rows ) ) {
			if ( '403' === ( $rows->get_error_data()['error'] ?? '' ) ) {
				Lifecycle::set_state( self::STATE_403, gmdate( 'Y-m-d H:i:s' ) );
			}
			return $rows;
		}
		$sums = array(
			14 => array(
				'clicks'      => 0,
				'impressions' => 0,
			),
			28 => array(
				'clicks'      => 0,
				'impressions' => 0,
			),
		);
		foreach ( $rows as $row ) {
			$day = (string) ( $row['keys'][0] ?? '' );
			foreach ( array( 28, 14 ) as $n ) {
				if ( 28 === $n || $day >= $from14 ) {
					$sums[ $n ]['clicks']      += (int) round( (float) ( $row['clicks'] ?? 0 ) );
					$sums[ $n ]['impressions'] += (int) round( (float) ( $row['impressions'] ?? 0 ) );
				}
			}
		}
		return $sums;
	}

	/**
	 * SPEC §8 F10: the pages of the property with the most clicks in the 28 days ending yesterday.
	 *
	 * Nothing is stored; the rows are in Google's order and their addresses are as Google gives them.
	 *
	 * @param string $site_url The property.
	 * @return array<int, array{url: string, clicks: int, impressions: int}>|WP_Error
	 */
	public function top_pages( string $site_url ) {
		list( $from, $to ) = Periods::baseline( Periods::today(), 28 );
		$rows              = $this->query(
			$site_url,
			array(
				'startDate'  => $from,
				'endDate'    => $to,
				'dimensions' => array( 'page' ),
				'rowLimit'   => 50,
			)
		);
		if ( is_wp_error( $rows ) ) {
			if ( '403' === ( $rows->get_error_data()['error'] ?? '' ) ) {
				Lifecycle::set_state( self::STATE_403, gmdate( 'Y-m-d H:i:s' ) );
			}
			return $rows;
		}
		$pages = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row['keys'] ?? null ) || ! is_string( $row['keys'][0] ?? null ) ) {
				continue;
			}
			$pages[] = array(
				'url'         => $row['keys'][0],
				'clicks'      => (int) round( (float) ( $row['clicks'] ?? 0 ) ),
				'impressions' => (int) round( (float) ( $row['impressions'] ?? 0 ) ),
			);
		}
		return $pages;
	}

	/**
	 * The reason the numbers are missing, for the form.
	 *
	 * @param WP_Error $error An error of `page_numbers()`.
	 */
	public static function numbers_reason( WP_Error $error ): string {
		$data   = (array) $error->get_error_data();
		$detail = (string) ( $data['error'] ?? $error->get_error_code() );
		if ( '403' === $detail && 'perftitle_google_unreachable' === $error->get_error_code() ) {
			return 'The key no longer has access to this property';
		}
		if ( '429' === $detail ) {
			return "Google's limit for this property is used up for now";
		}
		if ( '400' === $detail && ! empty( $data['message'] ) ) {
			return mb_substr( (string) $data['message'], 0, 200 );
		}
		return 'perftitle_api_disabled' === $error->get_error_code() ? $error->get_error_message() : $detail;
	}

	/**
	 * One authorised call, with the run's one 401 retry.
	 *
	 * @param string                    $path    Path under the API.
	 * @param string                    $purpose Label for the event log.
	 * @param array<string, mixed>|null $body    JSON body; the call is a POST when given.
	 * @return array{status: int, body: string, json: array<mixed>|null}|WP_Error
	 */
	private function get( string $path, string $purpose, ?array $body = null ) {
		$token = Token::get();
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$response = $this->send( $path, $token, $purpose, $body );
		if ( ! is_wp_error( $response ) && 401 === $response['status'] && ! $this->retried ) {
			$this->retried = true;
			Token::forget();
			$token = Token::get();
			if ( is_wp_error( $token ) ) {
				return $token;
			}
			$response = $this->send( $path, $token, $purpose, $body );
		}
		if ( is_wp_error( $response ) ) {
			return self::unreachable( (string) $response->get_error_code() );
		}

		$status = 401 === $response['status'] ? 403 : $response['status'];
		if ( 403 === $status && self::api_disabled( $response['json'] ) ) {
			return new WP_Error( 'perftitle_api_disabled', __( 'The Search Console API is not switched on in your Google project', 'performant-seo-title-testing' ) );
		}
		if ( 200 !== $status ) {
			return self::unreachable( (string) $status, (string) ( $response['json']['error']['message'] ?? '' ) );
		}
		return $response;
	}

	/**
	 * Make the request.
	 *
	 * @param string                    $path    Path under the API.
	 * @param string                    $token   Access token.
	 * @param string                    $purpose Label for the event log.
	 * @param array<string, mixed>|null $body    JSON body; a POST when given.
	 * @return array{status: int, body: string, json: array<mixed>|null}|WP_Error
	 */
	private function send( string $path, string $token, string $purpose, ?array $body = null ) {
		$args = array( 'headers' => array( 'Authorization' => 'Bearer ' . $token ) );
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = (string) wp_json_encode( $body );
		}
		$url = str_starts_with( $path, 'https://' ) ? $path : self::API . $path;
		return Http::request( null === $body ? 'GET' : 'POST', $url, $args, $purpose );
	}

	/**
	 * Whether a 403 body says the API is switched off in the owner's project.
	 *
	 * @param array<mixed>|null $json Decoded body.
	 */
	private static function api_disabled( ?array $json ): bool {
		$error = $json['error'] ?? null;
		if ( ! is_array( $error ) ) {
			return false;
		}
		if ( 'PERMISSION_DENIED' === ( $error['status'] ?? null ) ) {
			foreach ( (array) ( $error['details'] ?? array() ) as $detail ) {
				if ( is_array( $detail ) && 'SERVICE_DISABLED' === ( $detail['reason'] ?? null ) ) {
					return true;
				}
			}
		}
		foreach ( (array) ( $error['errors'] ?? array() ) as $item ) {
			if ( is_array( $item ) && 'accessNotConfigured' === ( $item['reason'] ?? null ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The "could not reach Google" error.
	 *
	 * @param string $detail  Error code or HTTP status.
	 * @param string $message Google's own error text, when it gave one.
	 */
	private static function unreachable( string $detail, string $message = '' ): WP_Error {
		return new WP_Error(
			'perftitle_google_unreachable',
			/* translators: %s: an error code or an HTTP status. */
			sprintf( __( 'Could not reach Google: %s', 'performant-seo-title-testing' ), $detail ),
			array(
				'status'  => 502,
				'error'   => $detail,
				'message' => $message,
			)
		);
	}
}

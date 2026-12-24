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
	public const STATE_403 = 'google_403';

	/**
	 * Whether this run has used its one 401 retry.
	 *
	 * @var bool
	 */
	private $retried = false;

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
		return Http::request( null === $body ? 'GET' : 'POST', self::API . $path, $args, $purpose );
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

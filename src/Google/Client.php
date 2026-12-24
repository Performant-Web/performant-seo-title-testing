<?php
/**
 * The calls to Google's Search Console API (SPEC §8 F1 step 4, F4).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Google;

use Performant\SeoTitleTesting\Core\Http;
use WP_Error;

/**
 * One instance is one run: a 401 is answered once with a new token and a repeat of the call; a second
 * 401 on the same instance is treated as a 403. The token never goes into an error.
 */
final class Client {

	public const API = 'https://www.googleapis.com/webmasters/v3';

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
	 * One authorised GET, with the run's one 401 retry.
	 *
	 * @param string $path    Path under the API.
	 * @param string $purpose Label for the event log.
	 * @return array{status: int, body: string, json: array<mixed>|null}|WP_Error
	 */
	private function get( string $path, string $purpose ) {
		$token = Token::get();
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$response = $this->send( $path, $token, $purpose );
		if ( ! is_wp_error( $response ) && 401 === $response['status'] && ! $this->retried ) {
			$this->retried = true;
			Token::forget();
			$token = Token::get();
			if ( is_wp_error( $token ) ) {
				return $token;
			}
			$response = $this->send( $path, $token, $purpose );
		}
		if ( is_wp_error( $response ) ) {
			return self::unreachable( (string) $response->get_error_code() );
		}

		$status = 401 === $response['status'] ? 403 : $response['status'];
		if ( 403 === $status && self::api_disabled( $response['json'] ) ) {
			return new WP_Error( 'perftitle_api_disabled', __( 'The Search Console API is not switched on in your Google project', 'performant-seo-title-testing' ) );
		}
		if ( 200 !== $status ) {
			return self::unreachable( (string) $status );
		}
		return $response;
	}

	/**
	 * Make the request.
	 *
	 * @param string $path    Path under the API.
	 * @param string $token   Access token.
	 * @param string $purpose Label for the event log.
	 * @return array{status: int, body: string, json: array<mixed>|null}|WP_Error
	 */
	private function send( string $path, string $token, string $purpose ) {
		return Http::request( 'GET', self::API . $path, array( 'headers' => array( 'Authorization' => 'Bearer ' . $token ) ), $purpose );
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
	 * @param string $detail Error code or HTTP status.
	 */
	private static function unreachable( string $detail ): WP_Error {
		return new WP_Error(
			'perftitle_google_unreachable',
			/* translators: %s: an error code or an HTTP status. */
			sprintf( __( 'Could not reach Google: %s', 'performant-seo-title-testing' ), $detail ),
			array(
				'status' => 502,
				'error'  => $detail,
			)
		);
	}
}

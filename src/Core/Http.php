<?php
/**
 * The one way the plugin calls outside services (CORE C7): timeouts, a size cap, no retries, one event entry per call.
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Core;

use WP_Error;

/**
 * Callers that need a retry (SPEC §8 F4: one retry after a 401) make it themselves, so every call here
 * is exactly one HTTP request. The event entry holds the host, never the path, query, headers or bodies,
 * so a key in a URL or a token in a header can never reach the log (Must never 8).
 */
final class Http {

	private const TIMEOUT_SECONDS = 10;
	private const SIZE_CAP_BYTES  = 1048576;

	/**
	 * Make one outside request and record it in the event log.
	 *
	 * @param string               $method  HTTP method, e.g. `GET`.
	 * @param string               $url     Absolute URL. Only its host is ever recorded.
	 * @param array<string, mixed> $args    Extra `wp_remote_request()` arguments, such as headers or body.
	 * @param string               $purpose Short label for the log, e.g. `daily check`.
	 * @return array{status: int, body: string, json: array<mixed>|null}|WP_Error
	 */
	public static function request( string $method, string $url, array $args, string $purpose ) {
		$started  = hrtime( true );
		$args     = array_merge( self::defaults(), $args, array( 'method' => strtoupper( $method ) ) );
		$response = wp_safe_remote_request( $url, $args );
		$ms       = (int) round( ( hrtime( true ) - $started ) / 1000000 );
		$host     = (string) wp_parse_url( $url, PHP_URL_HOST );

		if ( is_wp_error( $response ) ) {
			self::record( $host, 0, $ms, $purpose, (string) $response->get_error_code() );
			return $response;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = (string) wp_remote_retrieve_body( $response );
		self::record( $host, $status, $ms, $purpose, null );

		return array(
			'status' => $status,
			'body'   => $body,
			'json'   => self::decode( $body ),
		);
	}

	/**
	 * The timeout, redirect and size limits every call gets. Retries are never set here.
	 *
	 * @return array<string, int|string>
	 */
	private static function defaults(): array {
		return array(
			'timeout'             => self::TIMEOUT_SECONDS,
			'redirection'         => 0,
			'limit_response_size' => self::SIZE_CAP_BYTES,
			'user-agent'          => 'PerformantSeoTitleTesting/' . PERFTITLE_VERSION,
		);
	}

	/**
	 * Write the one event entry for this call.
	 *
	 * @param string      $host    Host name only.
	 * @param int         $status  HTTP status, 0 when the request failed.
	 * @param int         $ms      Milliseconds taken.
	 * @param string      $purpose Caller's label.
	 * @param string|null $error   WP_Error code, when the request failed.
	 */
	private static function record( string $host, int $status, int $ms, string $purpose, ?string $error ): void {
		$data = array(
			'host'    => $host,
			'status'  => $status,
			'ms'      => $ms,
			'purpose' => $purpose,
		);
		if ( null !== $error ) {
			$data['error'] = $error;
		}

		Events::record( 'http', $data );
	}

	/**
	 * The body as an array when it is JSON, otherwise null.
	 *
	 * @param string $body Response body.
	 * @return array<mixed>|null
	 */
	private static function decode( string $body ): ?array {
		$decoded = json_decode( $body, true );
		return is_array( $decoded ) ? $decoded : null;
	}
}

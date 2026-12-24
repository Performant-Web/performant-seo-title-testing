<?php
/**
 * The Google access token: a JWT built and signed in PHP, exchanged once, cached (SPEC §8 F1 steps 2-3, §9).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Google;

use Performant\SeoTitleTesting\Core\Http;
use Performant\SeoTitleTesting\Periods;
use WP_Error;

/**
 * No Google library. The only host contacted is the constant URL, whatever the key file said.
 * Neither the key, the JWT nor the token goes into an error, an event or a log.
 */
final class Token {

	public const URL   = 'https://oauth2.googleapis.com/token';
	public const SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';

	private const TRANSIENT = 'perftitle_google_token';

	/**
	 * The cached token, or a new one.
	 *
	 * @param bool $renew Ignore the cache.
	 * @return string|WP_Error
	 */
	public static function get( bool $renew = false ) {
		if ( ! $renew ) {
			$cached = get_transient( self::TRANSIENT );
			if ( is_string( $cached ) && '' !== $cached ) {
				return $cached;
			}
		}

		$token = self::request(
			array(
				'client_email' => Credentials::email(),
				'private_key'  => Credentials::private_key(),
			)
		);
		if ( ! is_wp_error( $token ) ) {
			self::cache( $token );
		}
		return $token;
	}

	/**
	 * Keep a token for 55 minutes.
	 *
	 * @param string $token Access token.
	 */
	public static function cache( string $token ): void {
		set_transient( self::TRANSIENT, $token, 55 * MINUTE_IN_SECONDS );
	}

	/**
	 * Drop the cached token.
	 */
	public static function forget(): void {
		delete_transient( self::TRANSIENT );
	}

	/**
	 * Sign a JWT for the key and exchange it for an access token. Nothing is cached here.
	 *
	 * @param array<string, mixed> $key `client_email` and `private_key`.
	 * @return string|WP_Error
	 */
	public static function request( array $key ) {
		$jwt = self::jwt( (string) ( $key['client_email'] ?? '' ), (string) ( $key['private_key'] ?? '' ) );
		if ( is_wp_error( $jwt ) ) {
			return $jwt;
		}

		$response = Http::request(
			'POST',
			self::URL,
			array(
				'body' => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $jwt,
				),
			),
			'google_token'
		);

		if ( is_wp_error( $response ) ) {
			return self::unreachable( (string) $response->get_error_code() );
		}
		if ( in_array( $response['status'], array( 400, 401 ), true ) ) {
			return new WP_Error(
				'perftitle_key_rejected',
				__( 'Google rejected this key (it may have been deleted or disabled)', 'performant-seo-title-testing' )
			);
		}

		$token = $response['json']['access_token'] ?? null;
		if ( 200 !== $response['status'] || ! is_string( $token ) || '' === $token ) {
			return self::unreachable( (string) $response['status'] );
		}
		return $token;
	}

	/**
	 * The signed JWT.
	 *
	 * @param string $email       Service account address.
	 * @param string $private_key PEM private key.
	 * @return string|WP_Error
	 */
	private static function jwt( string $email, string $private_key ) {
		$issued = Periods::now()->getTimestamp();
		$header = array(
			'alg' => 'RS256',
			'typ' => 'JWT',
		);
		$claims = array(
			'iss'   => $email,
			'scope' => self::SCOPE,
			'aud'   => self::URL,
			'iat'   => $issued,
			'exp'   => $issued + HOUR_IN_SECONDS,
		);

		$payload = self::encode( (string) wp_json_encode( $header ) ) . '.' . self::encode( (string) wp_json_encode( $claims ) );

		// openssl_sign() warns on a key it cannot read, so check the key first.
		if ( ! Credentials::openssl_available() || false === openssl_pkey_get_private( $private_key ) ) {
			return self::rejected();
		}
		$signature = '';
		if ( ! openssl_sign( $payload, $signature, $private_key, OPENSSL_ALGO_SHA256 ) ) {
			return self::rejected();
		}
		return $payload . '.' . self::encode( $signature );
	}

	/**
	 * The "Google rejected this key" error. The same text whatever the reason.
	 */
	private static function rejected(): WP_Error {
		return new WP_Error(
			'perftitle_key_rejected',
			__( 'Google rejected this key (it may have been deleted or disabled)', 'performant-seo-title-testing' )
		);
	}

	/**
	 * Base64url without padding.
	 *
	 * @param string $data Raw bytes.
	 */
	private static function encode( string $data ): string {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- JWT encoding, not obfuscation.
	}

	/**
	 * The "could not reach Google" error.
	 *
	 * @param string $detail Error code or HTTP status.
	 */
	private static function unreachable( string $detail ): WP_Error {
		/* translators: %s: an error code or an HTTP status. */
		return new WP_Error( 'perftitle_google_unreachable', sprintf( __( 'Could not reach Google: %s', 'performant-seo-title-testing' ), $detail ) );
	}
}

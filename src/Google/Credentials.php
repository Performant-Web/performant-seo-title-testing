<?php
/**
 * The service-account key: check it, store it, never show it (SPEC §8 F1 step 1, §9, §13).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Google;

use WP_Error;

/**
 * The key is a secret: stored with autoload off, write-only, and only `Token` reads the private key.
 * Only `client_email` and `private_key` are kept; every other field of the file is dropped.
 */
final class Credentials {

	private const MAX_BYTES = 16384;

	/**
	 * Check a key file's text.
	 *
	 * @param string $json The uploaded file's contents.
	 * @return array{client_email: string, private_key: string}|WP_Error The fields we keep, or a 400 `perftitle_bad_key`.
	 */
	public static function validate( string $json ) {
		if ( strlen( $json ) > self::MAX_BYTES ) {
			return self::bad( __( 'The key file is larger than 16 KB', 'performant-seo-title-testing' ) );
		}

		$key = json_decode( $json, true );
		if ( ! is_array( $key ) ) {
			return self::bad( __( 'This is not a JSON key file', 'performant-seo-title-testing' ) );
		}
		if ( 'service_account' !== ( $key['type'] ?? null ) ) {
			return self::bad( __( 'This is not a service-account key', 'performant-seo-title-testing' ) );
		}
		if ( ! self::filled( $key, 'client_email' ) || ! self::filled( $key, 'private_key' ) ) {
			return self::bad( __( 'The key file has no client_email or private_key', 'performant-seo-title-testing' ) );
		}
		if ( Token::URL !== ( $key['token_uri'] ?? null ) ) {
			return self::bad( __( "The key's token_uri is not Google's token address", 'performant-seo-title-testing' ) );
		}

		return array(
			'client_email' => $key['client_email'],
			'private_key'  => $key['private_key'],
		);
	}

	/**
	 * Keep a validated key, autoload off.
	 *
	 * @param array<string, mixed> $key A result of validate().
	 */
	public static function store( array $key ): void {
		$value = (string) wp_json_encode(
			array(
				'client_email' => (string) ( $key['client_email'] ?? '' ),
				'private_key'  => (string) ( $key['private_key'] ?? '' ),
			)
		);
		delete_option( Property::KEY_OPTION );
		add_option( Property::KEY_OPTION, $value, '', false );
	}

	/**
	 * The service account's address, safe to show.
	 */
	public static function email(): string {
		return self::stored()['client_email'];
	}

	/**
	 * The private key. Only `Token` calls this; nothing prints it.
	 */
	public static function private_key(): string {
		return self::stored()['private_key'];
	}

	/**
	 * Forget the key.
	 */
	public static function delete(): void {
		delete_option( Property::KEY_OPTION );
	}

	/**
	 * Whether PHP can sign the token request. Filter `perftitle_openssl_available` lets a test or a host say no.
	 */
	public static function openssl_available(): bool {
		return (bool) apply_filters( 'perftitle_openssl_available', function_exists( 'openssl_sign' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	}

	/**
	 * The stored fields, empty strings when nothing is stored.
	 *
	 * @return array{client_email: string, private_key: string}
	 */
	private static function stored(): array {
		$data = json_decode( (string) get_option( Property::KEY_OPTION, '' ), true );
		$data = is_array( $data ) ? $data : array();
		return array(
			'client_email' => is_string( $data['client_email'] ?? null ) ? $data['client_email'] : '',
			'private_key'  => is_string( $data['private_key'] ?? null ) ? $data['private_key'] : '',
		);
	}

	/**
	 * Whether a field is a non-empty string.
	 *
	 * @param array<mixed> $key   Decoded key file.
	 * @param string       $field Field name.
	 */
	private static function filled( array $key, string $field ): bool {
		return is_string( $key[ $field ] ?? null ) && '' !== $key[ $field ];
	}

	/**
	 * The refusal, with its reason.
	 *
	 * @param string $message Reason shown to the owner.
	 */
	private static function bad( string $message ): WP_Error {
		return new WP_Error( 'perftitle_bad_key', $message, array( 'status' => 400 ) );
	}
}

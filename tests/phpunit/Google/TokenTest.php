<?php
/**
 * The JWT and the cached access token (SPEC §8 F1 steps 2-3, §12).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Google;

use Performant\SeoTitleTesting\Google\Credentials;
use Performant\SeoTitleTesting\Google\Property;
use Performant\SeoTitleTesting\Google\Token;
use Performant\SeoTitleTesting\Periods;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers Token. Requests are answered by pre_http_request; nothing touches the network.
 */
class TokenTest extends WP_UnitTestCase {

	private const BASE = 1782864000;

	/**
	 * The generated key pair.
	 *
	 * @var string
	 */
	private static string $private = '';

	/**
	 * Its public half.
	 *
	 * @var string
	 */
	private static string $public = '';

	/**
	 * Requests seen as [ url, args ].
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $seen = array();

	/**
	 * What the fake Google answers with.
	 *
	 * @var array<string, mixed>|WP_Error
	 */
	private $answer;

	public static function set_up_before_class() {
		parent::set_up_before_class();
		$pair = openssl_pkey_new( array( 'private_key_bits' => 2048 ) );
		openssl_pkey_export( $pair, self::$private );
		self::$public = (string) openssl_pkey_get_details( $pair )['key'];
	}

	public function set_up() {
		parent::set_up();
		delete_option( 'perftitle_events' );
		Token::forget();
		Periods::freeze( self::BASE );
		$this->seen   = array();
		$this->answer = $this->issued();
		Credentials::store(
			array(
				'client_email' => 'bot@example.iam.gserviceaccount.com',
				'private_key'  => self::$private,
			)
		);
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->seen[] = array( $url, $args );
				return $this->answer;
			},
			10,
			3
		);
	}

	public function tear_down() {
		remove_all_filters( 'pre_http_request' );
		Periods::freeze( null );
		Token::forget();
		delete_option( Property::KEY_OPTION );
		parent::tear_down();
	}

	/**
	 * A fake response.
	 *
	 * @param int    $code HTTP status.
	 * @param string $body Body.
	 * @return array<string, mixed>
	 */
	private function response( int $code, string $body ): array {
		return array(
			'headers'  => array(),
			'body'     => $body,
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Google issues a token.
	 *
	 * @return array<string, mixed>
	 */
	private function issued(): array {
		return $this->response( 200, '{"access_token":"lab-token","expires_in":3599}' );
	}

	/**
	 * Decode one JWT part.
	 *
	 * @param string $part Base64url text.
	 * @return array<string, mixed>
	 */
	private function decode( string $part ): array {
		return (array) json_decode( (string) base64_decode( strtr( $part, '-_', '+/' ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
	}

	public function test_the_jwt_has_the_header_and_claims_and_verifies(): void {
		$this->assertSame( 'lab-token', Token::get() );

		$this->assertCount( 1, $this->seen );
		$assertion = $this->seen[0][1]['body']['assertion'];
		$this->assertSame( 'urn:ietf:params:oauth:grant-type:jwt-bearer', $this->seen[0][1]['body']['grant_type'] );
		list( $header, $claims, $signature ) = explode( '.', $assertion );

		$this->assertSame(
			array(
				'alg' => 'RS256',
				'typ' => 'JWT',
			),
			$this->decode( $header )
		);
		$this->assertSame(
			array(
				'iss'   => 'bot@example.iam.gserviceaccount.com',
				'scope' => Token::SCOPE,
				'aud'   => Token::URL,
				'iat'   => self::BASE,
				'exp'   => self::BASE + 3600,
			),
			$this->decode( $claims )
		);
		$raw = (string) base64_decode( strtr( $signature, '-_', '+/' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$this->assertSame( 1, openssl_verify( "$header.$claims", $raw, self::$public, OPENSSL_ALGO_SHA256 ) );
	}

	public function test_signatures_of_the_same_claims_are_equal(): void {
		Token::get();
		Token::get( true );

		$this->assertSame( $this->seen[0][1]['body']['assertion'], $this->seen[1][1]['body']['assertion'] );
	}

	public function test_the_request_goes_only_to_googles_constant_address(): void {
		Token::get();

		$this->assertSame( 'https://oauth2.googleapis.com/token', $this->seen[0][0] );
	}

	public function test_a_token_is_cached_for_55_minutes(): void {
		Token::get();
		Token::get();
		$this->assertCount( 1, $this->seen );

		// The transient's own expiry is real time, so move it as the clock would.
		update_option( '_transient_timeout_perftitle_google_token', time() - 5 );
		Token::get();
		$this->assertCount( 2, $this->seen );
	}

	public function test_the_cache_lasts_55_minutes(): void {
		Token::get();
		$expires = (int) get_option( '_transient_timeout_perftitle_google_token' );
		$this->assertEqualsWithDelta( time() + 55 * MINUTE_IN_SECONDS, $expires, 5 );
	}

	public function test_a_rejected_key_is_reported_and_not_cached(): void {
		$this->answer = $this->response( 400, '{"error":"invalid_grant"}' );

		$result = Token::get();

		$this->assertWPError( $result );
		$this->assertSame( 'perftitle_key_rejected', $result->get_error_code() );
		$this->assertSame( 'Google rejected this key (it may have been deleted or disabled)', $result->get_error_message() );
		$this->assertFalse( get_transient( 'perftitle_google_token' ) );
		$this->assertSecretsAbsent( $result );
	}

	public function test_a_timeout_is_unreachable_and_not_cached(): void {
		$this->answer = new WP_Error( 'http_request_failed', 'timed out' );

		$result = Token::get();

		$this->assertWPError( $result );
		$this->assertSame( 'perftitle_google_unreachable', $result->get_error_code() );
		$this->assertSame( 'Could not reach Google: http_request_failed', $result->get_error_message() );
		$this->assertFalse( get_transient( 'perftitle_google_token' ) );
		$this->assertSecretsAbsent( $result );
	}

	public function test_a_server_error_is_unreachable(): void {
		$this->answer = $this->response( 503, 'down' );

		$result = Token::get();

		$this->assertSame( 'perftitle_google_unreachable', $result->get_error_code() );
		$this->assertSame( 'Could not reach Google: 503', $result->get_error_message() );
	}

	public function test_no_key_stored_is_refused_without_a_request_or_warning(): void {
		Credentials::delete();

		$result = Token::get();

		$this->assertWPError( $result );
		$this->assertSame( 'perftitle_key_rejected', $result->get_error_code() );
		$this->assertCount( 0, $this->seen );
	}

	public function test_a_malformed_pem_is_refused_without_a_request_or_warning(): void {
		Credentials::store(
			array(
				'client_email' => 'bot@example.iam.gserviceaccount.com',
				'private_key'  => "-----BEGIN PRIVATE KEY-----\nnot-a-key\n-----END PRIVATE KEY-----\n",
			)
		);

		$result = Token::get();

		$this->assertWPError( $result );
		$this->assertSame( 'perftitle_key_rejected', $result->get_error_code() );
		$this->assertCount( 0, $this->seen );
	}

	public function test_events_never_hold_the_key_the_jwt_or_the_token(): void {
		Token::get();

		$this->assertSecretsAbsent( null );
	}

	/**
	 * Nothing secret in the event log or the error.
	 *
	 * @param WP_Error|null $error A returned error.
	 */
	private function assertSecretsAbsent( ?WP_Error $error ): void {
		$haystack = serialize( get_option( 'perftitle_events' ) ) . ( $error ? serialize( $error ) : '' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
		$jwt      = $this->seen[0][1]['body']['assertion'];
		$this->assertStringNotContainsString( 'PRIVATE KEY', $haystack );
		$this->assertStringNotContainsString( $jwt, $haystack );
		$this->assertStringNotContainsString( 'lab-token', $haystack );
	}
}

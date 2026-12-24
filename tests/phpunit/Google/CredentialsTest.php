<?php
/**
 * The service-account key check and store (SPEC §8 F1 step 1, §13).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Google;

use Performant\SeoTitleTesting\Google\Credentials;
use Performant\SeoTitleTesting\Google\Property;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers Credentials.
 */
class CredentialsTest extends WP_UnitTestCase {

	/**
	 * Requests seen.
	 *
	 * @var int
	 */
	private int $requests = 0;

	public function set_up() {
		parent::set_up();
		delete_option( Property::KEY_OPTION );
		$this->requests = 0;
		add_filter(
			'pre_http_request',
			function () {
				++$this->requests;
				return new WP_Error( 'blocked', 'blocked' );
			}
		);
	}

	public function tear_down() {
		remove_all_filters( 'pre_http_request' );
		parent::tear_down();
	}

	/**
	 * A valid key file, with overrides.
	 *
	 * @param array<string, mixed> $over Fields to replace.
	 */
	private function file( array $over = array() ): string {
		return (string) wp_json_encode(
			array_merge(
				array(
					'type'           => 'service_account',
					'client_email'   => 'bot@example.iam.gserviceaccount.com',
					'private_key'    => 'PRIVATE-KEY-TEXT',
					'private_key_id' => 'abc',
					'token_uri'      => 'https://oauth2.googleapis.com/token',
				),
				$over
			)
		);
	}

	/**
	 * Each refusal.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function refusals(): array {
		$self = new self();
		return array(
			'too big'       => array( str_repeat( 'a', 16385 ), 'The key file is larger than 16 KB' ),
			'not json'      => array( 'nope', 'This is not a JSON key file' ),
			'wrong type'    => array( $self->file( array( 'type' => 'authorized_user' ) ), 'This is not a service-account key' ),
			'no email'      => array( $self->file( array( 'client_email' => null ) ), 'The key file has no client_email or private_key' ),
			'private int'   => array( $self->file( array( 'private_key' => 5 ) ), 'The key file has no client_email or private_key' ),
			'other address' => array( $self->file( array( 'token_uri' => 'https://evil.example/token' ) ), "The key's token_uri is not Google's token address" ),
		);
	}

	/**
	 * Every refusal gives its reason, stores nothing and sends nothing.
	 *
	 * @dataProvider refusals
	 *
	 * @param string $json    Input.
	 * @param string $message Expected reason.
	 */
	public function test_refusals_store_nothing_and_send_nothing( string $json, string $message ): void {
		$result = Credentials::validate( $json );

		$this->assertWPError( $result );
		$this->assertSame( 'perftitle_bad_key', $result->get_error_code() );
		$this->assertSame( $message, $result->get_error_message() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
		$this->assertFalse( get_option( Property::KEY_OPTION ) );
		$this->assertSame( 0, $this->requests );
	}

	public function test_valid_key_keeps_only_two_fields_with_autoload_off(): void {
		$key = Credentials::validate( $this->file() );
		$this->assertIsArray( $key );

		Credentials::store( $key );

		$this->assertSame( 'bot@example.iam.gserviceaccount.com', Credentials::email() );
		$this->assertSame( 'PRIVATE-KEY-TEXT', Credentials::private_key() );
		$stored = (string) get_option( Property::KEY_OPTION );
		$this->assertStringNotContainsString( 'private_key_id', $stored );
		$this->assertStringNotContainsString( 'token_uri', $stored );

		$this->assertArrayNotHasKey( Property::KEY_OPTION, wp_load_alloptions( true ) );
		$this->assertSame( 0, $this->requests );
	}

	public function test_delete_forgets_the_key(): void {
		Credentials::store( (array) Credentials::validate( $this->file() ) );
		Credentials::delete();

		$this->assertSame( '', Credentials::email() );
		$this->assertSame( '', Credentials::private_key() );
	}
}

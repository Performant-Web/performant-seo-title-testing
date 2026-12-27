<?php
/**
 * The Google tab (SPEC §8 F1, F8).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Admin;

use Performant\SeoTitleTesting\Admin\Screen;
use Performant\SeoTitleTesting\Google\Credentials;
use Performant\SeoTitleTesting\Google\Property;
use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Tests;
use WP_UnitTestCase;

/**
 * Covers the tab bar and the Google tab of Admin\Screen, and the template views/google.php.
 */
class GoogleTabTest extends WP_UnitTestCase {

	private const EMAIL = 'lab@project.iam.gserviceaccount.com';

	/**
	 * A generated private key.
	 *
	 * @var string
	 */
	private static string $private = '';

	/**
	 * Requests that would have left the site.
	 *
	 * @var int
	 */
	private int $requests = 0;

	public static function set_up_before_class() {
		parent::set_up_before_class();
		$pair = openssl_pkey_new( array( 'private_key_bits' => 2048 ) );
		openssl_pkey_export( $pair, self::$private );
	}

	public function set_up() {
		parent::set_up();
		Lifecycle::migrate(); // Not ensure(): that trusts a stored version, and a test may leave one without its table.
		$GLOBALS['wpdb']->query( 'DELETE FROM `' . Lifecycle::table() . '`' ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared
		Property::disconnect();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_GET           = array( 'tab' => 'google' );
		$this->requests = 0;
		add_filter(
			'pre_http_request',
			function () {
				++$this->requests;
				return new \WP_Error( 'blocked', 'No request in this test' );
			}
		);
	}

	public function tear_down() {
		$_GET = array();
		parent::tear_down();
	}

	private function render(): string {
		ob_start();
		Screen::render();
		$html = (string) ob_get_clean();
		$this->assertSame( 0, $this->requests, 'Rendering the tab asked Google.' );
		return $html;
	}

	private function store_key( ?array $step4 = null, string $property = '' ): void {
		Credentials::store(
			array(
				'client_email' => self::EMAIL,
				'private_key'  => self::$private,
			)
		);
		if ( '' !== $property ) {
			update_option( Property::PROPERTY_OPTION, $property, false );
		}
		Lifecycle::set_state( Property::STEP4, $step4 );
	}

	private function assert_no_key_in( string $html ): void {
		$this->assertStringNotContainsString( 'BEGIN PRIVATE KEY', $html );
		$body = preg_replace( '/-----[A-Z ]+-----|\s/', '', self::$private );
		$size = strlen( $body );
		for ( $i = 0; $i + 40 <= $size; $i += 20 ) {
			$this->assertStringNotContainsString( substr( $body, $i, 40 ), $html );
		}
	}

	private function assert_no_upload( string $html ): void {
		$this->assertStringNotContainsString( 'type="file"', $html );
		$this->assertStringNotContainsString( '<textarea id="perftitle-key"', $html );
		$this->assertStringNotContainsString( 'data-perftitle-connect', $html );
	}

	public function test_tab_bar_and_unknown_tab_shows_tests() {
		$html = $this->render();
		$this->assertStringContainsString( 'nav-tab-wrapper', $html );
		$this->assertMatchesRegularExpression( '/class="nav-tab nav-tab-active" aria-current="page">Google</', $html );
		$_GET = array( 'tab' => 'nope' );
		$html = $this->render();
		$this->assertMatchesRegularExpression( '/class="nav-tab nav-tab-active" aria-current="page">Tests</', $html );
		$this->assertStringContainsString( 'perftitle-form', $html );
		$this->assertStringContainsString( 'tab=google', $html );
	}

	public function test_openssl_missing_offers_no_upload() {
		add_filter( 'perftitle_openssl_available', '__return_false' );
		$html = $this->render();
		$this->assertStringContainsString( 'PHP&#039;s openssl extension is missing, so this site can&#039;t sign in to Google. Ask your host to enable it.', $html );
		$this->assert_no_upload( $html );
		$this->assertStringNotContainsString( 'data-perftitle-disconnect', $html );
	}

	public function test_no_key_shows_steps_and_form() {
		$html = $this->render();
		$this->assertSame( 6, substr_count( $html, '<li>' ) );
		$this->assertStringContainsString( 'APIs &amp; Services → Library: find Google Search Console API and press Enable.', $html );
		$this->assertStringContainsString( 'and choose Full.', $html );
		$this->assertStringContainsString( 'Key file contents', $html );
		$this->assertStringContainsString( 'Or choose the key file', $html );
		$this->assertStringContainsString( 'accept=".json,application/json"', $html );
		$this->assertStringContainsString( 'data-perftitle-connect', $html );
		$this->assertStringNotContainsString( 'data-perftitle-disconnect', $html );
		$this->assertStringNotContainsString( 'data-perftitle-retry', $html );
	}

	/**
	 * Each stored outcome of step 4, with Retry and Disconnect and no upload.
	 *
	 * @dataProvider key_saved_cases
	 *
	 * @param array  $step4 The stored outcome.
	 * @param string $text  What the tab says.
	 */
	public function test_key_saved_shows_stored_outcome( array $step4, string $text ) {
		$this->store_key( $step4 );
		$html = $this->render();
		$this->assertStringContainsString( 'Key saved for ' . self::EMAIL . '.', $html );
		$this->assertStringContainsString( $text, $html );
		$this->assertStringContainsString( 'data-perftitle-retry', $html );
		$this->assertStringContainsString( 'data-perftitle-disconnect', $html );
		$this->assert_no_upload( $html );
		$this->assert_no_key_in( $html );
	}

	public function key_saved_cases(): array {
		return array(
			'none'         => array(
				array(
					'code'  => 'none',
					'home'  => 'https://example.org',
					'email' => self::EMAIL,
				),
				'This key can&#039;t see a Search Console property for https://example.org. In Search Console → Settings → Users and permissions, add ' . self::EMAIL . '.',
			),
			'api_disabled' => array( array( 'code' => 'api_disabled' ), 'The Search Console API is not switched on in your Google project' ),
			'unreachable'  => array(
				array(
					'code'  => 'unreachable',
					'error' => 'http_503',
				),
				'Could not reach Google: http_503',
			),
		);
	}

	public function test_key_saved_pick_lists_properties_in_order() {
		$this->store_key(
			array(
				'code'       => 'pick',
				'properties' => array( 'https://example.org/b/', 'https://example.org/' ),
			)
		);
		$html = $this->render();
		$this->assertStringContainsString( 'More than one Search Console property matches this site. Choose one:', $html );
		$this->assertSame( 2, substr_count( $html, 'name="perftitle-site"' ) );
		$this->assertLessThan( strpos( $html, 'value="https://example.org/"' ), strpos( $html, 'value="https://example.org/b/"' ) );
		$this->assertStringContainsString( 'Use this property', $html );
		$this->assertStringContainsString( 'data-perftitle-retry', $html );
		$this->assert_no_upload( $html );
	}

	public function test_connected_shows_only_disconnect() {
		$this->store_key( array( 'code' => 'chosen' ), 'sc-domain:example.org' );
		$html = $this->render();
		$this->assertStringContainsString( 'Connected as ' . self::EMAIL . ' to sc-domain:example.org', $html );
		$this->assertStringContainsString( 'data-perftitle-disconnect', $html );
		$this->assertStringNotContainsString( 'data-perftitle-retry', $html );
		$this->assertStringNotContainsString( 'Key saved', $html );
		$this->assert_no_upload( $html );
		$this->assert_no_key_in( $html );
	}

	public function test_disconnect_confirms_only_with_running_test() {
		$this->store_key( array( 'code' => 'chosen' ), 'sc-domain:example.org' );
		$this->assertStringNotContainsString( 'data-confirm', $this->render() );

		$id   = Tests::create(
			array(
				'post_id'        => 0,
				'url'            => 'https://example.org/a/',
				'original_title' => 'Old',
				'test_title'     => 'New',
				'length_days'    => 14,
				'state'          => 'measuring',
				'started_at'     => '2026-05-01 10:00:00',
			)
		);
		$html = $this->render();
		$this->assertStringContainsString( 'data-confirm="Disconnect Google? Test #' . $id . ' on https://example.org/a/ stops now, and its test title stays on the page until you keep it or restore the original."', $html );
	}
}

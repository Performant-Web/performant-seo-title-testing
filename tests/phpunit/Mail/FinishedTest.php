<?php
/**
 * The email when a test finishes (SPEC §7, v0.3).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Mail;

use Performant\SeoTitleTesting\Admin\Screen;
use Performant\SeoTitleTesting\Core\Events;
use Performant\SeoTitleTesting\Mail\Finished;
use Performant\SeoTitleTesting\Verdict;
use WP_UnitTestCase;

/**
 * Covers Mail\Finished through the perftitle_test_finished action; mail is captured by pre_wp_mail.
 */
class FinishedTest extends WP_UnitTestCase {

	private const VERDICTS = array( 'higher', 'lower', 'unclear', 'position-moved', 'too-little', 'no-data' );

	/**
	 * The wp_mail calls caught.
	 *
	 * @var list<array<string, mixed>>
	 */
	private $sent = array();

	/**
	 * What pre_wp_mail returns: true pretends it was sent, false that it failed.
	 *
	 * @var bool
	 */
	private $answer = true;

	public function set_up() {
		parent::set_up();
		$this->sent   = array();
		$this->answer = true;
		update_option( 'admin_email', 'owner@example.org' );
		update_option( 'blogname', 'Tom &amp; Jo' );
		add_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 10, 2 );
		delete_option( Finished::OPTION );
		delete_option( Events::OPTION );
	}

	public function tear_down() {
		remove_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 10 );
		delete_option( Finished::OPTION );
		delete_option( Events::OPTION );
		parent::tear_down();
	}

	/**
	 * Records the call instead of sending.
	 *
	 * @param null|bool            $short Short-circuit value.
	 * @param array<string, mixed> $atts  The wp_mail arguments.
	 * @return bool
	 */
	public function catch_mail( $short, $atts ) {
		$this->sent[] = $atts;
		return $this->answer;
	}

	/**
	 * Fires the action for a row.
	 *
	 * @param string $verdict The verdict.
	 * @param string $state   The state.
	 */
	private function finish( string $verdict = 'unclear', string $state = 'finished' ): void {
		do_action(
			'perftitle_test_finished',
			42,
			array(
				'id'      => 42,
				'url'     => 'https://example.org/a-page/',
				'verdict' => $verdict,
				'state'   => $state,
			)
		);
	}

	/**
	 * The email events recorded.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function events(): array {
		return array_map(
			static function ( $entry ) {
				return $entry['data'];
			},
			Events::list( 'email', 1, 100 )
		);
	}

	public function test_sends_one_plain_text_email_for_each_verdict_when_on() {
		update_option( Finished::OPTION, '1', false );
		foreach ( self::VERDICTS as $verdict ) {
			$this->sent = array();
			$this->finish( $verdict );
			$this->assertCount( 1, $this->sent, $verdict );
			$mail = $this->sent[0];
			$this->assertSame( 'owner@example.org', $mail['to'] );
			$this->assertSame( '[Tom & Jo] Title test #42 finished: ' . Verdict::label( $verdict ), $mail['subject'] );
			$this->assertSame(
				"The title test on https://example.org/a-page/ has finished.\n\n" . Verdict::label( $verdict ) . "\n"
					. 'See the result and keep or restore the title: ' . Screen::url( array( 'test' => 42 ) ),
				$mail['message']
			);
			$this->assertSame( array( 'Content-Type: text/plain; charset=UTF-8' ), (array) $mail['headers'] );
		}
		$events = $this->events();
		$this->assertCount( 6, $events );
		$this->assertSame(
			array(
				'test_id' => 42,
				'sent'    => true,
			),
			$events[0]
		);
	}

	public function test_body_has_no_digits_but_the_id_and_the_urls() {
		update_option( Finished::OPTION, '1', false );
		foreach ( self::VERDICTS as $verdict ) {
			$this->sent = array();
			$this->finish( $verdict );
			$body = $this->sent[0]['message'];
			$rest = str_replace( array( 'https://example.org/a-page/', Screen::url( array( 'test' => 42 ) ) ), '', $body );
			$this->assertDoesNotMatchRegularExpression( '/\d/', $rest, $verdict );
		}
	}

	public function test_sends_nothing_when_off_or_absent() {
		$this->finish();
		update_option( Finished::OPTION, '0', false );
		$this->finish();
		$this->assertSame( array(), $this->sent );
		$this->assertSame( array(), $this->events() );
	}

	public function test_sends_nothing_for_a_stopped_row() {
		update_option( Finished::OPTION, '1', false );
		$this->finish( 'unclear', 'stopped' );
		$this->assertSame( array(), $this->sent );
	}

	public function test_no_address_sends_nothing_and_records_it() {
		update_option( Finished::OPTION, '1', false );
		global $wpdb;
		$wpdb->update( $wpdb->options, array( 'option_value' => '' ), array( 'option_name' => 'admin_email' ) ); // phpcs:ignore WordPress.DB
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'admin_email', 'options' );
		$this->finish();
		$this->assertSame( array(), $this->sent );
		$this->assertSame(
			array(
				array(
					'test_id' => 42,
					'sent'    => false,
					'reason'  => 'no_address',
				),
			),
			$this->events()
		);
	}

	public function test_a_failed_send_is_recorded_and_not_retried() {
		update_option( Finished::OPTION, '1', false );
		$this->answer = false;
		$this->finish();
		$this->assertCount( 1, $this->sent );
		$this->assertSame(
			array(
				array(
					'test_id' => 42,
					'sent'    => false,
					'reason'  => 'wp_mail_failed',
				),
			),
			$this->events()
		);
	}

	public function test_description_test_names_its_kind() {
		update_option( Finished::OPTION, '1', false );
		do_action(
			'perftitle_test_finished',
			43,
			array(
				'id'      => 43,
				'kind'    => 'description',
				'url'     => 'https://example.org/a-page/',
				'verdict' => 'unclear',
				'state'   => 'finished',
			)
		);
		$this->assertCount( 1, $this->sent );
		$this->assertSame( '[Tom & Jo] Description test #43 finished: ' . Verdict::label( 'unclear' ), $this->sent[0]['subject'] );
		$this->assertStringStartsWith( 'The description test on https://example.org/a-page/ has finished.', $this->sent[0]['message'] );
		$this->assertStringContainsString( 'keep or restore the description: ', $this->sent[0]['message'] );
	}
}

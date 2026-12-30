<?php
/**
 * The email when a test finishes (SPEC §7, v0.3): off by default, to the site's administrator address.
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Mail;

use Performant\SeoTitleTesting\Admin\Labels;
use Performant\SeoTitleTesting\Admin\Screen;
use Performant\SeoTitleTesting\Core\Events;
use Performant\SeoTitleTesting\Tests;
use Performant\SeoTitleTesting\Verdict;

/**
 * One plain-text email per finished test: the verdict line and a link to the result, no other numbers.
 * Runs in the daily-check request that stores the result; nothing on page loads.
 */
final class Finished {

	/**
	 * The switch: '1' on, '0' or absent off. Never autoloaded.
	 */
	public const OPTION = 'perftitle_email_finished';

	/**
	 * Hook onto the result being stored.
	 */
	public static function register(): void {
		add_action( 'perftitle_test_finished', array( self::class, 'send' ), 10, 2 );
	}

	/**
	 * Whether the owner turned the email on.
	 */
	public static function enabled(): bool {
		return '1' === get_option( self::OPTION, '0' );
	}

	/**
	 * Send the email for a finished row, when the switch is on. No retry: a failure is recorded.
	 *
	 * @param int                       $id  Test id.
	 * @param array<string, mixed>|null $row The stored row.
	 */
	public static function send( $id, $row = null ): void {
		if ( ! self::enabled() || ! is_array( $row ) || Tests::FINISHED !== ( $row['state'] ?? '' ) ) {
			return;
		}
		$id = (int) $id;
		$to = (string) get_option( 'admin_email' );
		if ( '' === $to || ! is_email( $to ) ) {
			self::record( $id, 'no_address' );
			return;
		}
		$label = Verdict::label( (string) ( $row['verdict'] ?? '' ) );
		$sent  = wp_mail( $to, self::subject( $id, $label, $row ), self::body( $id, (string) ( $row['url'] ?? '' ), $label, $row ), array( 'Content-Type: text/plain; charset=UTF-8' ) );
		self::record( $id, $sent ? '' : 'wp_mail_failed' );
	}

	/**
	 * The subject line.
	 *
	 * @param int                  $id    Test id.
	 * @param string               $label The verdict's words.
	 * @param array<string, mixed> $row   The test row.
	 */
	private static function subject( int $id, string $label, array $row ): string {
		$site = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
		$text = 'description' === Labels::noun( $row )
			/* translators: 1: site name, 2: test number, 3: the verdict's words. */
			? __( '[%1$s] Description test #%2$d finished: %3$s', 'performant-seo-title-testing' )
			/* translators: 1: site name, 2: test number, 3: the verdict's words. */
			: __( '[%1$s] Title test #%2$d finished: %3$s', 'performant-seo-title-testing' );
		return sprintf( $text, $site, $id, $label );
	}

	/**
	 * The four lines of the body.
	 *
	 * @param int                  $id    Test id.
	 * @param string               $url   The tested page's address.
	 * @param string               $label The verdict's words.
	 * @param array<string, mixed> $row   The test row.
	 */
	private static function body( int $id, string $url, string $label, array $row ): string {
		$desc = 'description' === Labels::noun( $row );
		return implode(
			"\n",
			array(
				/* translators: %s: the tested page's address. */
				sprintf( $desc ? __( 'The description test on %s has finished.', 'performant-seo-title-testing' ) : __( 'The title test on %s has finished.', 'performant-seo-title-testing' ), $url ),
				'',
				$label,
				/* translators: %s: the link to the result on the plugin's screen. */
				sprintf( $desc ? __( 'See the result and keep or restore the description: %s', 'performant-seo-title-testing' ) : __( 'See the result and keep or restore the title: %s', 'performant-seo-title-testing' ), Screen::url( array( 'test' => $id ) ) ),
			)
		);
	}

	/**
	 * Record the outcome in the event log.
	 *
	 * @param int    $id     Test id.
	 * @param string $reason Empty when sent, else why not.
	 */
	private static function record( int $id, string $reason ): void {
		$data = array(
			'test_id' => $id,
			'sent'    => '' === $reason,
		);
		if ( '' !== $reason ) {
			$data['reason'] = $reason;
		}
		Events::record( 'email', $data );
	}
}

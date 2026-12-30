<?php
/**
 * The daily check (SPEC F4): steps 1 (page) and 2 (title) on the job runner; `Measure` does 3 to 6.
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Jobs;

use Performant\SeoTitleTesting\Core\Jobs;
use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Periods;
use Performant\SeoTitleTesting\Tests;
use Performant\SeoTitleTesting\Title\Reader;
use Performant\SeoTitleTesting\Title\Store;
use WP_Error;

/**
 * Exists only while a test runs. Every write is guarded by the state the run started from, so the
 * owner's own action wins (F4 rules a and b). A stop by the plugin never touches the post meta (Must never 3).
 */
final class DailyJob {

	public const JOB  = 'daily_check';
	public const HOOK = 'perftitle_daily_check';

	/**
	 * Register the step and the recurring hook.
	 */
	public static function register(): void {
		Jobs::register( self::JOB, array( self::class, 'step' ) );
		add_action( self::HOOK, array( self::class, 'scheduled' ) );
	}

	/**
	 * The recurring event: with no running test remove the schedule, otherwise start a check.
	 */
	public static function scheduled(): void {
		Lifecycle::catch_up();
		if ( ! Tests::running() ) {
			Jobs::unschedule( self::HOOK );
			return;
		}
		self::start();
	}

	/**
	 * Start a check now.
	 *
	 * @return true|WP_Error
	 */
	public static function start() {
		$test = Tests::running();
		if ( ! $test ) {
			return new WP_Error( 'perftitle_no_test', 'No test is running.', array( 'status' => 409 ) );
		}
		if ( ! Jobs::start( self::JOB, self::progress_for( $test ) ) ) {
			return new WP_Error( 'perftitle_busy', 'A check is already running.', array( 'status' => 409 ) );
		}
		return true;
	}

	/**
	 * The progress a check of this test starts from.
	 *
	 * @param array<string, mixed> $test The row.
	 * @return array<string, mixed>
	 */
	public static function progress_for( array $test ): array {
		return array(
			'test_id' => (int) $test['id'],
			'step'    => 1,
			'state'   => (string) $test['state'],
		);
	}

	/**
	 * Cancel (the owner's button): stop before the next step; only `last_checked` is written.
	 *
	 * @return bool Whether a run was under way.
	 */
	public static function cancel(): bool {
		$progress = self::running_progress();
		Jobs::cancel( self::JOB );
		if ( null === $progress ) {
			return false;
		}
		self::write( $progress, array( 'last_checked' => self::now() ) );
		return true;
	}

	/**
	 * The owner's own action ends the check and the schedule; the row is not written.
	 */
	public static function halt(): void {
		Jobs::cancel( self::JOB );
		Jobs::unschedule( self::HOOK );
	}

	/**
	 * Whether a check runs, and its step.
	 *
	 * @return array{running: bool, step: int|null}
	 */
	public static function status(): array {
		$progress = self::running_progress();
		return array(
			'running' => null !== $progress,
			'step'    => null === $progress ? null : (int) ( $progress['step'] ?? 1 ),
		);
	}

	/**
	 * One step of the run.
	 *
	 * @param array<string, mixed> $progress Progress.
	 * @return array<string, mixed>
	 */
	public static function step( array $progress ): array {
		$progress['done'] = true;
		$test             = Tests::get( (int) ( $progress['test_id'] ?? 0 ) );
		if ( ! $test || ! in_array( $test['state'], array( Tests::UNCONFIRMED, Tests::WAITING, Tests::MEASURING ), true ) || ( $progress['state'] ?? '' ) !== $test['state'] ) {
			return $progress; // Rule a: the owner got there first.
		}
		$step = (int) ( $progress['step'] ?? 1 );
		if ( 1 === $step ) {
			$reason = self::page_problem( $test );
			if ( $reason ) {
				self::stop( $progress, $test, $reason );
				return $progress;
			}
			$progress['step'] = 2;
			$progress['done'] = false;
			return $progress;
		}
		if ( $step >= Measure::CRAWL ) {
			return Measure::step( $progress, $test );
		}
		if ( self::title_step( $progress, $test ) && in_array( $test['state'], array( Tests::WAITING, Tests::MEASURING ), true ) ) {
			$progress['step'] = Measure::CRAWL;
			$progress['done'] = false;
		}
		return $progress;
	}

	/**
	 * Step 2: read the page's title and compare.
	 *
	 * @param array<string, mixed> $progress Progress.
	 * @param array<string, mixed> $test     The row.
	 * @return bool Whether the page still shows the test title.
	 */
	private static function title_step( array $progress, array $test ): bool {
		$is_term = 'term' === ( $test['object_type'] ?? 'post' );
		$read    = $is_term ? Reader::read_url( (string) $test['url'] ) : Reader::read( (int) $test['post_id'] );
		if ( is_wp_error( $read ) ) {
			self::write(
				$progress,
				array(
					'fail_count'   => (int) $test['fail_count'] + 1,
					'last_error'   => mb_substr( $read->get_error_message(), 0, 255 ),
					'last_checked' => self::now(),
				)
			);
			return false;
		}
		$ok    = array(
			'fail_count'   => 0,
			'last_error'   => null,
			'last_checked' => self::now(),
		);
		$found = 'description' === ( $test['kind'] ?? 'title' ) ? $read['description'] : $read['title'];
		if ( Reader::same( $found, (string) $test['test_title'] ) ) {
			// A running test carries on to Google's steps, which settle `fail_count` and `last_checked`.
			$fields                = Tests::UNCONFIRMED === $test['state'] ? $ok : array();
			$fields['found_title'] = null;
			if ( Tests::UNCONFIRMED === $test['state'] ) {
				$fields['state']   = Tests::WAITING;
				$fields['seen_at'] = self::now();
			}
			self::write( $progress, $fields );
			return true;
		}
		$ok['found_title'] = mb_substr( $found, 0, 1000 );
		if ( Tests::UNCONFIRMED === $test['state'] ) {
			self::write( $progress, $ok );
			return false;
		}
		self::stop( $progress, $test, Tests::STOP_TITLE_LOST, array( 'found_title' => $ok['found_title'] ) );
		return false;
	}

	/**
	 * Step 1's check: why the page can no longer be tested, or null.
	 *
	 * @param array<string, mixed> $test The row.
	 */
	private static function page_problem( array $test ): ?string {
		if ( 'term' === ( $test['object_type'] ?? 'post' ) ) {
			return self::term_problem( $test );
		}
		$post = get_post( (int) $test['post_id'] );
		if ( ! $post || 'publish' !== $post->post_status || '' !== $post->post_password || ! is_post_type_viewable( $post->post_type ) ) {
			return Tests::STOP_PAGE_GONE;
		}
		return get_permalink( $post ) !== $test['url'] ? Tests::STOP_URL_CHANGED : null;
	}

	/**
	 * Step 1 for a term archive: the term is gone or no longer viewable, or its link changed (F12 item 4).
	 *
	 * @param array<string, mixed> $test The row.
	 */
	private static function term_problem( array $test ): ?string {
		$term = get_term( (int) $test['post_id'] );
		if ( ! $term instanceof \WP_Term || ! is_taxonomy_viewable( $term->taxonomy ) ) {
			return Tests::STOP_PAGE_GONE;
		}
		$link = get_term_link( $term );
		return $link !== $test['url'] ? Tests::STOP_URL_CHANGED : null;
	}

	/**
	 * A stop by the plugin: one guarded write, the log, and the schedule removed.
	 *
	 * @param array<string, mixed> $progress Progress.
	 * @param array<string, mixed> $test     The row.
	 * @param string               $reason   Stop reason.
	 * @param array<string, mixed> $extra    More fields.
	 */
	private static function stop( array $progress, array $test, string $reason, array $extra = array() ): void {
		$now = self::now();
		$won = self::write(
			$progress,
			$extra + array(
				'state'        => Tests::STOPPED,
				'stop_reason'  => $reason,
				'finished_at'  => $now,
				'fail_count'   => 0,
				'last_error'   => null,
				'last_checked' => $now,
			)
		);
		if ( ! $won ) {
			return;
		}
		$title = (string) $test['test_title'];
		$type  = 'term' === ( $test['object_type'] ?? 'post' ) ? 'term' : 'post';
		Store::log( (int) $test['id'], (int) $test['post_id'], 'stopped', $title, $title, $reason, $type );
		Jobs::unschedule( self::HOOK );
	}

	/**
	 * A write guarded by the state the run started from (rule b).
	 *
	 * @param array<string, mixed> $progress Progress.
	 * @param array<string, mixed> $fields   Fields.
	 */
	private static function write( array $progress, array $fields ): bool {
		return Tests::transition( (int) ( $progress['test_id'] ?? 0 ), array( (string) ( $progress['state'] ?? '' ) ), $fields );
	}

	/**
	 * The progress of the run under way, or null.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function running_progress(): ?array {
		$state = Jobs::status( self::JOB );
		return $state && Jobs::busy( self::JOB ) ? $state['progress'] : null;
	}

	/**
	 * Now, UTC, as stored.
	 */
	private static function now(): string {
		return Periods::now()->format( 'Y-m-d H:i:s' );
	}
}

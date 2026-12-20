<?php
/**
 * The job runner (CORE C5): WP-Cron back end, lock, cancel, run_now and the daily schedule (SPEC F4).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Core;

use Performant\SeoTitleTesting\Core\Jobs;
use WP_UnitTestCase;

/**
 * Covers Jobs on the WP-Cron back end; the Action Scheduler case is in JobsActionSchedulerTest.
 */
class JobsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		$this->clean();
		Jobs::register(
			'demo',
			static function ( array $p ): array {
				$p['n']    = ( $p['n'] ?? 0 ) + 1;
				$p['done'] = $p['n'] >= 3;
				return $p;
			}
		);
	}

	public function tear_down() {
		$this->clean();
		parent::tear_down();
	}

	private function clean(): void {
		delete_option( 'perftitle_jobs' );
		delete_option( 'perftitle_lock_demo' );
		wp_clear_scheduled_hook( 'perftitle_job_step', array( 'demo' ) );
		Jobs::unschedule( 'perftitle_daily_check' );
	}

	private function fire(): void {
		do_action( 'perftitle_job_step', 'demo' );
	}

	public function test_three_steps_run_in_order_and_leave_no_event_or_lock() {
		$this->assertTrue( Jobs::start( 'demo' ) );
		$this->assertNotFalse( wp_next_scheduled( 'perftitle_job_step', array( 'demo' ) ) );

		$this->fire();
		$this->assertSame( 1, Jobs::status( 'demo' )['progress']['n'] );
		$this->fire();
		$this->assertSame( 2, Jobs::status( 'demo' )['progress']['n'] );
		$this->fire();

		$status = Jobs::status( 'demo' );
		$this->assertSame( 3, $status['progress']['n'] );
		$this->assertTrue( $status['progress']['done'] );
		$this->assertFalse( wp_next_scheduled( 'perftitle_job_step', array( 'demo' ) ) );
		$this->assertFalse( Jobs::busy( 'demo' ) );
	}

	public function test_a_second_start_while_running_returns_false() {
		$this->assertTrue( Jobs::start( 'demo' ) );
		$this->assertFalse( Jobs::start( 'demo' ) );
	}

	public function test_cancel_after_step_one_stops_before_step_two_and_keeps_progress() {
		Jobs::start( 'demo' );
		$this->fire();
		Jobs::cancel( 'demo' );
		$this->fire();

		$status = Jobs::status( 'demo' );
		$this->assertSame( 1, $status['progress']['n'] );
		$this->assertTrue( $status['cancel'] );
		$this->assertFalse( Jobs::busy( 'demo' ) );
		$this->assertFalse( wp_next_scheduled( 'perftitle_job_step', array( 'demo' ) ) );
	}

	public function test_a_lock_eleven_minutes_old_is_replaced() {
		add_option( 'perftitle_lock_demo', time() - 660, '', false );
		$this->assertFalse( Jobs::busy( 'demo' ) );
		$this->assertTrue( Jobs::start( 'demo' ) );
	}

	public function test_a_fresh_lock_blocks_start() {
		add_option( 'perftitle_lock_demo', time() - 60, '', false );
		$this->assertFalse( Jobs::start( 'demo' ) );
	}

	public function test_run_now_runs_all_steps_in_process() {
		$progress = Jobs::run_now( 'demo' );

		$this->assertSame( 3, $progress['n'] );
		$this->assertFalse( Jobs::busy( 'demo' ) );
		$this->assertFalse( wp_next_scheduled( 'perftitle_job_step', array( 'demo' ) ) );
	}

	public function test_run_now_releases_the_lock_when_a_step_throws() {
		Jobs::register(
			'demo',
			static function (): array {
				throw new \RuntimeException( 'boom' );
			}
		);
		try {
			Jobs::run_now( 'demo' );
			$this->fail( 'Expected exception.' );
		} catch ( \RuntimeException $e ) {
			$this->assertFalse( Jobs::busy( 'demo' ) );
		}
	}

	public function test_a_throwing_step_in_the_queue_releases_the_lock_and_notes_the_error() {
		Jobs::register(
			'demo',
			static function (): array {
				throw new \RuntimeException( 'boom' );
			}
		);
		Jobs::start( 'demo' );
		$this->fire();

		$this->assertFalse( Jobs::busy( 'demo' ) );
		$this->assertSame( 'boom', Jobs::status( 'demo' )['progress']['error'] );
	}

	public function test_schedule_daily_twice_leaves_one_event_and_unschedule_none() {
		Jobs::schedule_daily( 'perftitle_daily_check' );
		Jobs::schedule_daily( 'perftitle_daily_check' );
		$this->assertCount( 1, $this->events( 'perftitle_daily_check' ) );

		Jobs::unschedule( 'perftitle_daily_check' );
		$this->assertCount( 0, $this->events( 'perftitle_daily_check' ) );
	}

	private function events( string $hook ): array {
		$found = array();
		foreach ( _get_cron_array() as $events ) {
			if ( isset( $events[ $hook ] ) ) {
				$found = array_merge( $found, $events[ $hook ] );
			}
		}
		return $found;
	}
}

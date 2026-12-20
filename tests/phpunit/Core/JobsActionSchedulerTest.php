<?php
/**
 * The job runner with Action Scheduler present (stubs record their calls), in its own process.
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Core;

use Performant\SeoTitleTesting\Core\Jobs;
use WP_UnitTestCase;

/**
 * Defining the stubs is global and permanent, hence the separate process.
 */
class JobsActionSchedulerTest extends WP_UnitTestCase {

	/**
	 * Same progress as on WP-Cron, and every Action Scheduler call uses the group.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_the_same_job_runs_and_every_call_uses_the_perftitle_group() {
		$GLOBALS['perftitle_as_calls'] = array();
		require __DIR__ . '/as-stubs.php';

		Jobs::register(
			'demo',
			static function ( array $p ): array {
				$p['n']    = ( $p['n'] ?? 0 ) + 1;
				$p['done'] = $p['n'] >= 3;
				return $p;
			}
		);

		$this->assertTrue( Jobs::start( 'demo' ) );
		$this->assertFalse( Jobs::start( 'demo' ) );
		do_action( 'perftitle_job_step', 'demo' );
		do_action( 'perftitle_job_step', 'demo' );
		do_action( 'perftitle_job_step', 'demo' );
		$this->assertSame( 3, Jobs::status( 'demo' )['progress']['n'] );
		$this->assertFalse( Jobs::busy( 'demo' ) );

		Jobs::schedule_daily( 'perftitle_daily_check' );
		Jobs::unschedule( 'perftitle_daily_check' );

		$calls = $GLOBALS['perftitle_as_calls'];
		$this->assertCount( 3 + 1 + 1, $calls ); // Three enqueues (start, two re-queues), one recurring, one unschedule.
		foreach ( $calls as $call ) {
			$this->assertSame( 'perftitle', $call['group'] );
		}
		$this->assertSame( 'as_schedule_recurring_action', $calls[3]['fn'] );
		$this->assertSame( DAY_IN_SECONDS, $calls[3]['interval'] );

		delete_option( 'perftitle_jobs' );
	}
}

<?php
/**
 * The job runner (CORE C5): batched, resumable jobs with a lock, cancel and a daily schedule.
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Core;

use Performant\SeoTitleTesting\Periods;
use Throwable;

/**
 * Knows nothing of tests, titles or Google: a job is a name and a step callable. Each queued event runs
 * exactly one step (SPEC F4, "each as one batch"). Action Scheduler is used when present, otherwise WP-Cron.
 */
final class Jobs {

	public const STEP_HOOK = 'perftitle_job_step';
	public const GROUP     = 'perftitle';

	private const OPTION      = 'perftitle_jobs';
	private const LOCK_PREFIX = 'perftitle_lock_';
	private const STALE_AFTER = 600; // A step is at most two 10-second calls, so 10 minutes means it died.
	private const MAX_STEPS   = 1000; // Bound for run_now() (Must never 9).

	/**
	 * Step callables by job name, for this request.
	 *
	 * @var array<string, callable>
	 */
	private static array $steps = array();

	/**
	 * Run queued steps.
	 */
	public static function register_hooks(): void {
		add_action( self::STEP_HOOK, array( self::class, 'run_step' ) );
	}

	/**
	 * Register a job's step. The step takes the progress and returns the new progress, with `done` true when finished.
	 *
	 * @param string   $name Job name.
	 * @param callable $step Step callable.
	 */
	public static function register( string $name, callable $step ): void {
		self::$steps[ $name ] = $step;
	}

	/**
	 * Start a job and queue its first step.
	 *
	 * @param string               $name Job name.
	 * @param array<string, mixed> $args Initial progress.
	 * @return bool False when the job's lock is held.
	 */
	public static function start( string $name, array $args = array() ): bool {
		if ( ! self::take_lock( $name ) ) {
			return false;
		}
		self::forget( $name );
		self::save( $name, array_merge( $args, array( 'done' => false ) ), 0, false );
		self::queue( $name );
		return true;
	}

	/**
	 * Run every step in this process, one after the other.
	 *
	 * @param string               $name Job name.
	 * @param array<string, mixed> $args Initial progress.
	 * @return array<string, mixed>|false False when the job's lock is held.
	 */
	public static function run_now( string $name, array $args = array() ): array|false {
		if ( ! self::take_lock( $name ) ) {
			return false;
		}
		$progress = array_merge( $args, array( 'done' => false ) );
		$step     = 0;
		self::forget( $name );
		self::save( $name, $progress, $step, false );

		try {
			while ( empty( $progress['done'] ) && $step < self::MAX_STEPS && ! self::cancelled( $name ) ) {
				$progress = self::call( $name, $progress );
				self::save( $name, $progress, ++$step, self::cancelled( $name ) );
			}
		} finally {
			self::release( $name );
		}
		return $progress;
	}

	/**
	 * Run one queued step, then queue the next or end the job.
	 *
	 * @param string $name Job name.
	 */
	public static function run_step( $name ): void {
		$name  = (string) $name;
		$state = self::state( $name );
		if ( null === $state || ! self::busy( $name ) ) {
			return;
		}
		if ( ! function_exists( 'as_enqueue_async_action' ) ) {
			wp_clear_scheduled_hook( self::STEP_HOOK, array( $name ) ); // Else WP-Cron drops the next event as a duplicate.
		}
		if ( $state['cancel'] ) {
			self::release( $name );
			return;
		}

		try {
			$progress = self::call( $name, $state['progress'] );
		} catch ( Throwable $e ) {
			self::save( $name, array_merge( $state['progress'], array( 'error' => $e->getMessage() ) ), $state['step'], false );
			self::release( $name );
			return;
		}

		self::save( $name, $progress, $state['step'] + 1, false );
		if ( ! empty( $progress['done'] ) ) {
			self::release( $name );
			return;
		}
		self::queue( $name );
	}

	/**
	 * A job's state: progress, step count, start time and the cancel flag.
	 *
	 * @param string $name Job name.
	 * @return array{progress: array<string, mixed>, step: int, started_at: string, cancel: bool}|null
	 */
	public static function status( string $name ): ?array {
		return self::state( $name );
	}

	/**
	 * Stop a job before its next step. The progress keeps its last state.
	 *
	 * @param string $name Job name.
	 */
	public static function cancel( string $name ): void {
		$state = self::state( $name );
		if ( null === $state ) {
			return;
		}
		self::save( $name, $state['progress'], $state['step'], true );
		self::unqueue( $name );
		self::release( $name );
	}

	/**
	 * Whether the job's lock is held and not stale.
	 *
	 * @param string $name Job name.
	 */
	public static function busy( string $name ): bool {
		$locked_at = get_option( self::LOCK_PREFIX . $name, false );
		return false !== $locked_at && Periods::now()->getTimestamp() - (int) $locked_at < self::STALE_AFTER;
	}

	/**
	 * Keep one recurring event every 24 hours on a hook.
	 *
	 * @param string $hook Action hook.
	 */
	public static function schedule_daily( string $hook ): void {
		if ( function_exists( 'as_schedule_recurring_action' ) ) {
			$has = function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( $hook, array(), self::GROUP );
			if ( ! $has ) {
				as_schedule_recurring_action( time() + DAY_IN_SECONDS, DAY_IN_SECONDS, $hook, array(), self::GROUP );
			}
			return;
		}
		if ( ! wp_next_scheduled( $hook ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', $hook );
		}
	}

	/**
	 * Remove the recurring event of a hook, on both back ends.
	 *
	 * @param string $hook Action hook.
	 */
	public static function unschedule( string $hook ): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( $hook, array(), self::GROUP );
		}
		wp_clear_scheduled_hook( $hook );
	}

	/**
	 * Uninstall: delete our actions and our group from Action Scheduler (QUALITY §3.1 scans its groups for
	 * our prefix). It has no call to delete a group, so the one row it made for us goes with a query on its
	 * table; nothing of another plugin's is touched. Bounded: at most 50 batches of 100 actions.
	 */
	public static function forget_group(): void {
		global $wpdb;
		if ( function_exists( 'as_get_scheduled_actions' ) && class_exists( 'ActionScheduler' ) ) {
			try {
				for ( $batch = 0; $batch < 50; $batch++ ) {
					$ids = as_get_scheduled_actions(
						array(
							'group'    => self::GROUP,
							'per_page' => 100,
						),
						'ids'
					);
					if ( ! $ids ) {
						break;
					}
					foreach ( $ids as $id ) {
						\ActionScheduler::store()->delete_action( (string) $id );
					}
				}
			} catch ( Throwable $e ) {
				unset( $e ); // Uninstall shows nothing and is not retried (SPEC §14).
			}
		}
		// A plain delete: without Action Scheduler's table it fails quietly (SHOW TABLES would miss the test suite's temporary tables).
		$quiet = $wpdb->suppress_errors( true );
		$wpdb->delete( $wpdb->prefix . 'actionscheduler_groups', array( 'slug' => self::GROUP ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Uninstall only.
		$wpdb->suppress_errors( $quiet );
	}

	/**
	 * Call the job's step.
	 *
	 * @param string               $name     Job name.
	 * @param array<string, mixed> $progress Current progress.
	 * @return array<string, mixed>
	 */
	private static function call( string $name, array $progress ): array {
		if ( ! isset( self::$steps[ $name ] ) ) {
			return array_merge( $progress, array( 'done' => true ) );
		}
		return (array) call_user_func( self::$steps[ $name ], $progress );
	}

	/**
	 * Whether the job was cancelled.
	 *
	 * @param string $name Job name.
	 */
	private static function cancelled( string $name ): bool {
		$state = self::state( $name );
		return null !== $state && $state['cancel'];
	}

	/**
	 * Queue the next step.
	 *
	 * @param string $name Job name.
	 */
	private static function queue( string $name ): void {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::STEP_HOOK, array( $name ), self::GROUP );
			return;
		}
		wp_schedule_single_event( time(), self::STEP_HOOK, array( $name ) );
		spawn_cron();
	}

	/**
	 * Remove queued steps.
	 *
	 * @param string $name Job name.
	 */
	private static function unqueue( string $name ): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::STEP_HOOK, array( $name ), self::GROUP );
		}
		wp_clear_scheduled_hook( self::STEP_HOOK, array( $name ) );
	}

	/**
	 * Take the lock. add_option is atomic on the options table's unique key; a stale lock is replaced.
	 *
	 * @param string $name Job name.
	 */
	private static function take_lock( string $name ): bool {
		$key = self::LOCK_PREFIX . $name;
		if ( self::busy( $name ) ) {
			return false;
		}
		delete_option( $key );
		return add_option( $key, Periods::now()->getTimestamp(), '', false );
	}

	/**
	 * Drop a job's old state.
	 *
	 * @param string $name Job name.
	 */
	private static function forget( string $name ): void {
		$all = get_option( self::OPTION, array() );
		if ( is_array( $all ) && isset( $all[ $name ] ) ) {
			unset( $all[ $name ] );
			update_option( self::OPTION, $all );
		}
	}

	/**
	 * Release the lock.
	 *
	 * @param string $name Job name.
	 */
	private static function release( string $name ): void {
		delete_option( self::LOCK_PREFIX . $name );
	}

	/**
	 * Read a job's state.
	 *
	 * @param string $name Job name.
	 * @return array{progress: array<string, mixed>, step: int, started_at: string, cancel: bool}|null
	 */
	private static function state( string $name ): ?array {
		$all = get_option( self::OPTION, array() );
		if ( ! is_array( $all ) || ! isset( $all[ $name ] ) || ! is_array( $all[ $name ] ) ) {
			return null;
		}
		/**
		 * Only save() writes this option.
		 *
		 * @var array{progress: array<string, mixed>, step: int, started_at: string, cancel: bool} $state
		 */
		$state = $all[ $name ];
		return $state;
	}

	/**
	 * Store a job's state.
	 *
	 * @param string               $name     Job name.
	 * @param array<string, mixed> $progress Progress to keep.
	 * @param int                  $step     Steps run so far.
	 * @param bool                 $cancel   Whether the job was cancelled.
	 */
	private static function save( string $name, array $progress, int $step, bool $cancel ): void {
		$all = get_option( self::OPTION, false );
		$old = is_array( $all ) && isset( $all[ $name ]['started_at'] ) ? $all[ $name ]['started_at'] : null;
		$all = is_array( $all ) ? $all : array();

		$all[ $name ] = array(
			'progress'   => $progress,
			'step'       => $step,
			'started_at' => $old ?? Periods::now()->format( 'Y-m-d H:i:s' ),
			'cancel'     => $cancel,
		);

		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, $all, '', false );
			return;
		}
		update_option( self::OPTION, $all );
	}
}

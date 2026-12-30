<?php
/**
 * The rows of the tests table: the one class that reads and writes them (SPEC §9).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting;

use Performant\SeoTitleTesting\Jobs\DailyJob;
use Performant\SeoTitleTesting\Title\Store;
use WP_Error;

/**
 * Every method returns its empty value (null, [], 0, false) when the table is missing.
 */
final class Tests {

	public const UNCONFIRMED = 'unconfirmed';
	public const WAITING     = 'waiting';
	public const MEASURING   = 'measuring';
	public const FINISHED    = 'finished';
	public const STOPPED     = 'stopped';

	public const STOP_OWNER        = 'owner';
	public const STOP_PAGE_GONE    = 'page-gone';
	public const STOP_URL_CHANGED  = 'url-changed';
	public const STOP_TITLE_LOST   = 'title-lost';
	public const STOP_DISCONNECTED = 'disconnected';
	public const STOP_DEACTIVATED  = 'deactivated';

	public const KEPT     = 'kept';
	public const RESTORED = 'restored';

	public const PER_PAGE     = 20;
	private const DEFAULT_CAP = 500;

	/**
	 * Reads kept for this request; see memo().
	 *
	 * @var array<string, mixed>
	 */
	private static array $memo = array();

	/**
	 * Columns a caller may write.
	 */
	private const COLUMNS = array(
		'post_id',
		'object_type',
		'kind',
		'url',
		'original_title',
		'test_title',
		'prior_test_id',
		'length_days',
		'state',
		'stop_reason',
		'decision',
		'applied',
		'verdict',
		'started_at',
		'seen_at',
		'crawl_at',
		'finished_at',
		'decided_at',
		'last_checked',
		'baseline_start',
		'baseline_end',
		'test_start',
		'test_end',
		'page_base_clicks',
		'page_base_impr',
		'page_test_clicks',
		'page_test_impr',
		'rest_base_clicks',
		'rest_base_impr',
		'rest_test_clicks',
		'rest_test_impr',
		'page_base_pos',
		'page_test_pos',
		'diff',
		'diff_low',
		'diff_high',
		'inspect_link',
		'found_title',
		'last_error',
		'fail_count',
	);

	/**
	 * Insert a test.
	 *
	 * @param array<string, mixed> $fields Column values; `state` defaults to unconfirmed and `started_at` to now.
	 * @return int The new id, 0 on failure.
	 */
	public static function create( array $fields ): int {
		global $wpdb;
		$defaults = array(
			'object_type' => 'post',
			'kind'        => 'title',
			'state'       => self::UNCONFIRMED,
			'started_at'  => Periods::now()->format( 'Y-m-d H:i:s' ),
		);
		$fields   = self::clean( $fields ) + $defaults;

		$quiet = $wpdb->suppress_errors( true );
		$done  = $wpdb->insert( Lifecycle::table(), $fields ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$id    = $done ? (int) $wpdb->insert_id : 0;
		self::forget();
		$wpdb->suppress_errors( $quiet );
		return $id;
	}

	/**
	 * One test by id.
	 *
	 * @param int $id Test id.
	 * @return array<string, mixed>|null
	 */
	public static function get( int $id ): ?array {
		return self::row( 'by_id', array( $id ) );
	}

	/**
	 * The open test: the row whose decision is empty (at most one).
	 *
	 * @return array<string, mixed>|null
	 */
	public static function open(): ?array {
		return self::open_and_running()['open'];
	}

	/**
	 * The running test: unconfirmed, waiting or measuring.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function running(): ?array {
		return self::open_and_running()['running'];
	}

	/**
	 * Both lookups in one query (the Tests tab's budget, SPEC §10): the newest row of each kind.
	 *
	 * @return array{open: array<string, mixed>|null, running: array<string, mixed>|null}
	 */
	private static function open_and_running(): array {
		return self::memo( 'open and running', array( self::class, 'read_open_and_running' ) );
	}

	/**
	 * The query behind open_and_running(), once a request.
	 *
	 * @return array{open: array<string, mixed>|null, running: array<string, mixed>|null}
	 */
	public static function read_open_and_running(): array {
		$states = array( self::UNCONFIRMED, self::WAITING, self::MEASURING );
		// Bounded: there is at most one open test, and running ones are a subset of it in practice.
		$rows = self::rows( 'open', array( implode( ',', $states ) ) );
		$out  = array(
			'open'    => null,
			'running' => null,
		);
		foreach ( $rows as $row ) {
			if ( null === $out['open'] && '' === (string) $row['decision'] ) {
				$out['open'] = $row;
			}
			if ( null === $out['running'] && in_array( $row['state'], $states, true ) ) {
				$out['running'] = $row;
			}
		}
		return $out;
	}

	/**
	 * Change fields only while the row is in one of the given states.
	 *
	 * @param int                  $id          Test id.
	 * @param string[]             $from_states States the row must be in.
	 * @param array<string, mixed> $fields      Column values to set.
	 * @return bool True only when exactly one row changed.
	 */
	public static function transition( int $id, array $from_states, array $fields ): bool {
		$fields = self::clean( $fields );
		if ( ! $from_states || ! $fields ) {
			return false;
		}
		return 1 === self::write( $id, $fields, $from_states );
	}

	/**
	 * Change fields with no state guard.
	 *
	 * @param int                  $id     Test id.
	 * @param array<string, mixed> $fields Column values to set.
	 */
	public static function update( int $id, array $fields ): bool {
		$fields = self::clean( $fields );
		if ( ! $fields ) {
			return false;
		}
		return false !== self::write( $id, $fields, array() ) && null !== self::get( $id );
	}

	/**
	 * A post's tests, oldest first.
	 *
	 * @param int $post_id Post id.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_post( int $post_id ): array {
		return self::for_object( 'post', $post_id );
	}

	/**
	 * The tests of a post or a term archive, oldest first.
	 *
	 * @param string $object_type post or term.
	 * @param int    $id          Post ID, or term ID for a term.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_object( string $object_type, int $id ): array {
		return self::rows( 'for_object', array( $id, $object_type ) );
	}

	/**
	 * The test whose title the post has applied now.
	 *
	 * @param int $post_id Post id.
	 * @return array<string, mixed>|null
	 */
	public static function applied_for_post( int $post_id ): ?array {
		return self::applied_for_object( 'post', $post_id );
	}

	/**
	 * The test whose title the post or term has applied now (newest by id).
	 *
	 * @param string $object_type post or term.
	 * @param int    $id          Post ID, or term ID for a term.
	 * @param string $kind        title or description: a kept title and a kept description are independent.
	 * @return array<string, mixed>|null
	 */
	public static function applied_for_object( string $object_type, int $id, string $kind = 'title' ): ?array {
		return self::row( 'applied_for_object', array( $id, $object_type, $kind ) );
	}

	/**
	 * When the post's title last changed (UTC): the latest start of its tests, or decision time of the restored ones.
	 *
	 * @param int    $post_id     Post id, or term id for a term.
	 * @param string $object_type post or term.
	 */
	public static function last_title_change( int $post_id, string $object_type = 'post' ): ?string {
		return self::last_change( $post_id, $object_type )['time'];
	}

	/**
	 * The latest title or description change of a post or term, whatever its kind (either alters the snippet, F13).
	 *
	 * @param int    $post_id     Post id, or term id for a term.
	 * @param string $object_type post or term.
	 * @return array{time: ?string, kind: string}
	 */
	public static function last_change( int $post_id, string $object_type = 'post' ): array {
		$latest = null;
		$kind   = 'title';
		foreach ( self::for_object( $object_type, $post_id ) as $row ) {
			$times = array( $row['started_at'] );
			if ( self::RESTORED === $row['decision'] ) {
				$times[] = $row['decided_at'];
			}
			foreach ( $times as $time ) {
				if ( $time && ( null === $latest || $time > $latest ) ) {
					$latest = $time;
					$kind   = self::kind_of( $row );
				}
			}
		}
		return array(
			'time' => $latest,
			'kind' => $kind,
		);
	}

	/**
	 * At the cap, delete the oldest deletable test.
	 *
	 * @return bool False when the table is full and nothing can be deleted.
	 */
	public static function make_room(): bool {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		$count = $wpdb->get_var( 'SELECT COUNT(*) FROM `' . esc_sql( Lifecycle::table() ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our own table name.
		$wpdb->suppress_errors( $quiet );
		if ( null === $count ) {
			return false;
		}
		$cap = max( 1, (int) apply_filters( 'perftitle_max_tests', self::DEFAULT_CAP ) );
		if ( (int) $count < $cap ) {
			return true;
		}
		foreach ( self::rows( 'restored', array( $cap ) ) as $row ) {
			if ( self::can_delete( $row ) ) {
				return self::remove( (int) $row['id'] );
			}
		}
		return false;
	}

	/**
	 * Whether a test's row may be deleted: restored, and the decision is more than 28 Pacific days old.
	 *
	 * @param array<string, mixed> $row A test row.
	 */
	public static function can_delete( array $row ): bool {
		return self::RESTORED === ( $row['decision'] ?? '' )
			&& ! empty( $row['decided_at'] )
			&& Periods::deletable( (string) $row['decided_at'] );
	}

	/**
	 * Delete a test's row: only a restored test, more than 28 days after the restore (SPEC §9).
	 *
	 * @param int $id Test id.
	 * @return array{deleted:bool,id:int}|WP_Error
	 */
	public static function delete( int $id ) {
		$row = self::get( $id );
		if ( ! $row ) {
			return self::not_found();
		}
		if ( self::RESTORED !== $row['decision'] ) {
			return self::refuse( 'perftitle_not_restored', 'Only a test whose original title was restored can be deleted.' );
		}
		if ( ! self::can_delete( $row ) ) {
			return self::refuse( 'perftitle_too_recent', "This test's title change is less than 29 days old. Its row is needed to check the next test's baseline" );
		}
		return self::remove( $id ) ? array(
			'deleted' => true,
			'id'      => $id,
		) : self::not_found();
	}

	/**
	 * Keep a finished test's title (F6). No request, no meta change.
	 *
	 * @param int $id Test id.
	 * @return array<string, mixed>|WP_Error The updated row.
	 */
	public static function keep( int $id ) {
		$row = self::get( $id );
		if ( ! $row ) {
			return self::not_found();
		}
		if ( self::KEPT === $row['decision'] ) {
			return $row;
		}
		if ( in_array( $row['state'], array( self::UNCONFIRMED, self::WAITING, self::MEASURING ), true ) ) {
			return self::refuse( 'perftitle_not_finished', 'The test is still running. Keep applies to a finished test.' );
		}
		if ( self::RESTORED === $row['decision'] ) {
			return self::refuse( 'perftitle_not_applied', 'This test no longer applies its title.' );
		}
		self::update(
			$id,
			array(
				'decision'   => self::KEPT,
				'decided_at' => self::now(),
			)
		);
		Store::log( $id, (int) $row['post_id'], 'kept', (string) $row['test_title'], (string) $row['test_title'], '', self::type_of( $row ), self::kind_of( $row ) );
		return self::get( $id ) ?? $row;
	}

	/**
	 * Put the previous title back, stopping the test if it is running (F6). The owner's action wins (F4).
	 *
	 * @param int $id Test id.
	 * @return array<string, mixed>|WP_Error The updated row.
	 */
	public static function restore( int $id ) {
		$row = self::get( $id );
		if ( ! $row ) {
			return self::not_found();
		}
		if ( ! (int) $row['applied'] ) {
			return self::refuse( 'perftitle_not_applied', 'This test no longer applies its title.' );
		}
		$now     = self::now();
		$stopped = self::transition(
			$id,
			array( self::UNCONFIRMED, self::WAITING, self::MEASURING ),
			array(
				'state'       => self::STOPPED,
				'stop_reason' => self::STOP_OWNER,
				'finished_at' => $now,
			)
		);
		if ( $stopped ) {
			DailyJob::halt();
		}
		self::update(
			$id,
			array(
				'applied'    => 0,
				'decision'   => self::RESTORED,
				'decided_at' => $now,
			)
		);
		$post_id = (int) $row['post_id'];
		$prior   = $row['prior_test_id'] ? self::get( (int) $row['prior_test_id'] ) : null;
		$type    = self::type_of( $row );
		$kind    = self::kind_of( $row );
		if ( $prior ) {
			self::write_title( $type, $post_id, (string) $prior['test_title'], $kind );
			self::update( (int) $prior['id'], array( 'applied' => 1 ) );
		} else {
			self::write_title( $type, $post_id, null, $kind );
		}
		Store::log( $id, $post_id, 'restored', (string) $row['test_title'], $prior ? (string) $prior['test_title'] : (string) $row['original_title'], '', $type, $kind );
		return self::get( $id ) ?? $row;
	}

	/**
	 * The `deleted_post` hook: the page is gone, so its tests stop and nothing applies (F6).
	 *
	 * @param int $post_id Post id.
	 */
	public static function on_deleted_post( $post_id ): void {
		self::stop_for_gone_object( 'post', (int) $post_id );
	}

	/**
	 * The `delete_term` hook: the archive is gone, so its tests stop and nothing applies (F12).
	 *
	 * @param int $term_id Term id.
	 */
	public static function on_delete_term( $term_id ): void {
		self::stop_for_gone_object( 'term', (int) $term_id );
	}

	/**
	 * Stop and restore every test of a post or term that no longer exists.
	 *
	 * @param string $object_type post or term.
	 * @param int    $post_id     Post id, or term id.
	 */
	private static function stop_for_gone_object( string $object_type, int $post_id ): void {
		$now     = self::now();
		$applied = null;
		$halted  = false;
		foreach ( self::for_object( $object_type, $post_id ) as $row ) {
			$running = in_array( $row['state'], array( self::UNCONFIRMED, self::WAITING, self::MEASURING ), true );
			if ( (int) $row['applied'] ) {
				$applied = array( $row, $running );
			}
			if ( $running ) {
				$halted = self::transition(
					(int) $row['id'],
					array( $row['state'] ),
					array(
						'state'       => self::STOPPED,
						'stop_reason' => self::STOP_PAGE_GONE,
						'finished_at' => $now,
					)
				) || $halted;
			}
			$fields = array(
				'applied'  => 0,
				'decision' => self::RESTORED,
			);
			if ( self::RESTORED !== $row['decision'] ) {
				$fields['decided_at'] = $now;
			}
			self::update( (int) $row['id'], $fields );
		}
		if ( 'term' === $object_type ) {
			Store::set_term( $post_id, null );
		}
		Store::recount();
		if ( $halted ) {
			DailyJob::halt();
		}
		if ( $applied ) {
			Store::log( (int) $applied[0]['id'], $post_id, $applied[1] ? 'stopped' : 'restored', (string) $applied[0]['test_title'], '', $applied[1] ? self::STOP_PAGE_GONE : '', $object_type );
		}
	}

	/**
	 * A row's object type; rows from before the column are posts.
	 *
	 * @param array<string, mixed> $row A test row.
	 */
	private static function type_of( array $row ): string {
		return 'term' === ( $row['object_type'] ?? 'post' ) ? 'term' : 'post';
	}

	/**
	 * A row's kind; rows from before the column are titles.
	 *
	 * @param array<string, mixed> $row A test row.
	 */
	private static function kind_of( array $row ): string {
		return 'description' === ( $row['kind'] ?? 'title' ) ? 'description' : 'title';
	}

	/**
	 * Write or remove the applied title (or description) of a post or term.
	 *
	 * @param string      $object_type post or term.
	 * @param int         $id          Post or term id.
	 * @param string|null $title       Title, or null to remove.
	 * @param string      $kind        title or description.
	 */
	private static function write_title( string $object_type, int $id, ?string $title, string $kind = 'title' ): void {
		if ( 'description' === $kind ) {
			Store::set_description( $id, $title );
		} elseif ( 'term' === $object_type ) {
			Store::set_term( $id, $title );
		} else {
			Store::set( $id, $title );
		}
	}

	/**
	 * Now, UTC, as stored.
	 */
	private static function now(): string {
		return Periods::now()->format( 'Y-m-d H:i:s' );
	}

	/**
	 * The 404 of the three routes.
	 */
	private static function not_found(): WP_Error {
		return new WP_Error( 'perftitle_not_found', 'There is no such test.', array( 'status' => 404 ) );
	}

	/**
	 * A 409.
	 *
	 * @param string $code    Error code.
	 * @param string $message Message.
	 */
	private static function refuse( string $code, string $message ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => 409 ) );
	}

	/**
	 * A page of tests for the screen: newest first.
	 *
	 * @param array<string, mixed> $args `state` (optional) and `page` (from 1).
	 * @return array{rows:array<int, array<string, mixed>>,total:int}
	 */
	public static function list( array $args = array() ): array {
		global $wpdb;
		$state  = (string) ( $args['state'] ?? '' );
		$params = '' === $state ? array() : array( $state );
		$quiet  = $wpdb->suppress_errors( true );
		// Two literal queries, never a WHERE built from input.
		if ( '' === $state ) {
			$total = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Lifecycle::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$total = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE state = %s', Lifecycle::table(), $state ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		$wpdb->suppress_errors( $quiet );
		if ( null === $total ) {
			return array(
				'rows'  => array(),
				'total' => 0,
			);
		}
		$offset   = ( max( 1, (int) ( $args['page'] ?? 1 ) ) - 1 ) * self::PER_PAGE;
		$params[] = self::PER_PAGE;
		$params[] = $offset;
		return array(
			'rows'  => self::rows( '' === $state ? 'page' : 'page_in_state', $params ),
			'total' => (int) $total,
		);
	}

	/**
	 * Every test, newest first (the table is capped, so this is bounded); for the command line.
	 *
	 * @param string $state Only this state, or an empty string for all.
	 * @return array<int, array<string, mixed>>
	 */
	public static function all( string $state = '' ): array {
		$cap = max( 1, (int) apply_filters( 'perftitle_max_tests', self::DEFAULT_CAP ) );
		if ( '' === $state ) {
			return self::rows( 'newest', array( $cap ) );
		}
		return self::rows( 'newest_in_state', array( $state, $cap ) );
	}

	/**
	 * How many tests are in each state, in one query.
	 *
	 * @return array<string, int> State => count; states with no test are missing.
	 */
	public static function counts(): array {
		return self::memo( 'counts', array( self::class, 'read_counts' ) );
	}

	/**
	 * The query behind counts().
	 *
	 * @return array<string, int>
	 */
	private static function read_counts(): array {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		$rows  = $wpdb->get_results( 'SELECT state, COUNT(*) AS n FROM `' . esc_sql( Lifecycle::table() ) . '` GROUP BY state', ARRAY_A ); // phpcs:ignore WordPress.DB
		$wpdb->suppress_errors( $quiet );
		$counts = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$counts[ (string) $row['state'] ] = (int) $row['n'];
		}
		return $counts;
	}

	/**
	 * How many tests have each verdict, in one query. Tests with no verdict yet are not counted.
	 *
	 * @return array<string, int> Verdict => count.
	 */
	public static function verdict_counts(): array {
		return self::memo( 'verdicts', array( self::class, 'read_verdict_counts' ) );
	}

	/**
	 * The query behind verdict_counts().
	 *
	 * @return array<string, int>
	 */
	private static function read_verdict_counts(): array {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		$rows  = $wpdb->get_results( 'SELECT verdict, COUNT(*) AS n FROM `' . esc_sql( Lifecycle::table() ) . "` WHERE verdict <> '' GROUP BY verdict", ARRAY_A ); // phpcs:ignore WordPress.DB
		$wpdb->suppress_errors( $quiet );
		$counts = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$counts[ (string) $row['verdict'] ] = (int) $row['n'];
		}
		return $counts;
	}

	/**
	 * The test that replaced each given test: the first later test naming it as `prior_test_id`.
	 *
	 * @param int[] $ids Test ids.
	 * @return array<int, int> Replaced id => replacing id.
	 */
	public static function successors( array $ids ): array {
		if ( ! $ids ) {
			return array();
		}
		$found  = array();
		$values = array_map( 'strval', $ids );
		foreach ( self::rows( 'successors', array( implode( ',', $values ) ) ) as $row ) {
			$found[ (int) $row['prior_test_id'] ] = (int) $row['id'];
		}
		return $found;
	}

	/**
	 * Read a value once per request: the screen's header, list and foot ask for the same few results.
	 * Every write below calls forget(), so a read after a write is fresh.
	 *
	 * @param string   $key  Cache key.
	 * @param callable $read Reads the value.
	 * @return mixed
	 */
	public static function memo( string $key, callable $read ) {
		if ( ! array_key_exists( $key, self::$memo ) ) {
			self::$memo[ $key ] = $read();
		}
		return self::$memo[ $key ];
	}

	/**
	 * Drop the per-request reads; for every write, and for code that changes the table another way.
	 */
	public static function forget(): void {
		self::$memo = array();
	}

	/**
	 * Keep only known columns.
	 *
	 * @param array<string, mixed> $fields Column values.
	 * @return array<string, mixed>
	 */
	private static function clean( array $fields ): array {
		return array_intersect_key( $fields, array_flip( self::COLUMNS ) );
	}

	/**
	 * Run one UPDATE for a row, optionally only in given states.
	 *
	 * @param int                  $id     Test id.
	 * @param array<string, mixed> $fields Cleaned column values.
	 * @param string[]             $states States the row must be in; empty for any.
	 * @return int|false Rows changed, or false on error.
	 */
	private static function write( int $id, array $fields, array $states ) {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		$done  = false;
		if ( ! $states ) {
			$done = $wpdb->update( Lifecycle::table(), $fields, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		// One update per allowed state, so the state guard stays inside each statement. Stop at the
		// first that changes the row: it may have moved the row into another allowed state.
		foreach ( $states as $state ) {
			$where = array(
				'id'    => $id,
				'state' => $state,
			);
			$done  = $wpdb->update( Lifecycle::table(), $fields, $where ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $done ) {
				break;
			}
		}
		self::forget();
		$wpdb->suppress_errors( $quiet );
		return $done;
	}

	/**
	 * Delete one row.
	 *
	 * @param int $id Test id.
	 */
	private static function remove( int $id ): bool {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		$done  = $wpdb->delete( Lifecycle::table(), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::forget();
		$wpdb->suppress_errors( $quiet );
		return 1 === $done;
	}

	/**
	 * First row of a named query.
	 *
	 * @param string            $name   Name of a query in rows() (one that ends in LIMIT 1).
	 * @param array<int, mixed> $params Values.
	 * @return array<string, mixed>|null
	 */
	private static function row( string $name, array $params = array() ): ?array {
		return self::rows( $name, $params )[0] ?? null;
	}

	/**
	 * Rows of a named query. Each SELECT is one literal string: the table goes in through %i, values
	 * through placeholders. A list of states or ids is passed as one comma-separated string and
	 * matched with FIND_IN_SET.
	 *
	 * @param string            $name   Query name.
	 * @param array<int, mixed> $params Values after the table.
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows( string $name, array $params = array() ): array {
		global $wpdb;
		$rows  = null;
		$quiet = $wpdb->suppress_errors( true );
		switch ( $name ) {
			case 'by_id':
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 1', Lifecycle::table(), $params[0] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				break;
			case 'open':
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE decision = '' OR FIND_IN_SET( state, %s ) ORDER BY id DESC LIMIT 20", Lifecycle::table(), $params[0] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				break;
			case 'for_object':
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE post_id = %d AND object_type = %s ORDER BY id ASC', Lifecycle::table(), $params[0], $params[1] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				break;
			case 'applied_for_object':
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE post_id = %d AND object_type = %s AND kind = %s AND applied = 1 ORDER BY id DESC LIMIT 1', Lifecycle::table(), $params[0], $params[1], $params[2] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				break;
			case 'restored':
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE decision = 'restored' AND decided_at IS NOT NULL ORDER BY id ASC LIMIT %d", Lifecycle::table(), $params[0] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				break;
			case 'newest':
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY started_at DESC, id DESC LIMIT %d', Lifecycle::table(), $params[0] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				break;
			case 'newest_in_state':
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE state = %s ORDER BY started_at DESC, id DESC LIMIT %d', Lifecycle::table(), $params[0], $params[1] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				break;
			case 'page':
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY started_at DESC, id DESC LIMIT %d OFFSET %d', Lifecycle::table(), $params[0], $params[1] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				break;
			case 'page_in_state':
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE state = %s ORDER BY started_at DESC, id DESC LIMIT %d OFFSET %d', Lifecycle::table(), $params[0], $params[1], $params[2] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				break;
			case 'successors':
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE FIND_IN_SET( prior_test_id, %s ) ORDER BY id DESC', Lifecycle::table(), $params[0] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				break;
		}
		$wpdb->suppress_errors( $quiet );
		return is_array( $rows ) ? $rows : array();
	}
}

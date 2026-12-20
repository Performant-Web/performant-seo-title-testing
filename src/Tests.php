<?php
/**
 * The rows of the tests table: the one class that reads and writes them (SPEC §9).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting;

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
	 * Columns a caller may write.
	 */
	private const COLUMNS = array(
		'post_id',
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
			'state'      => self::UNCONFIRMED,
			'started_at' => Periods::now()->format( 'Y-m-d H:i:s' ),
		);
		$fields   = self::clean( $fields ) + $defaults;

		$quiet = $wpdb->suppress_errors( true );
		$done  = $wpdb->insert( Lifecycle::table(), $fields ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$id    = $done ? (int) $wpdb->insert_id : 0;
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
		return self::row( 'WHERE id = %d', array( $id ) );
	}

	/**
	 * The open test: the row whose decision is empty (at most one).
	 *
	 * @return array<string, mixed>|null
	 */
	public static function open(): ?array {
		return self::row( "WHERE decision = '' ORDER BY id DESC" );
	}

	/**
	 * The running test: unconfirmed, waiting or measuring.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function running(): ?array {
		$states = array( self::UNCONFIRMED, self::WAITING, self::MEASURING );
		return self::row( 'WHERE state IN (' . self::placeholders( $states ) . ') ORDER BY id DESC', $states );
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
		return self::rows( 'WHERE post_id = %d ORDER BY id ASC', array( $post_id ) );
	}

	/**
	 * The test whose title the post has applied now.
	 *
	 * @param int $post_id Post id.
	 * @return array<string, mixed>|null
	 */
	public static function applied_for_post( int $post_id ): ?array {
		return self::row( 'WHERE post_id = %d AND applied = 1 ORDER BY id DESC', array( $post_id ) );
	}

	/**
	 * When the post's title last changed (UTC): the latest start of its tests, or decision time of the restored ones.
	 *
	 * @param int $post_id Post id.
	 */
	public static function last_title_change( int $post_id ): ?string {
		$latest = null;
		foreach ( self::for_post( $post_id ) as $row ) {
			$times = array( $row['started_at'] );
			if ( self::RESTORED === $row['decision'] ) {
				$times[] = $row['decided_at'];
			}
			foreach ( $times as $time ) {
				if ( $time && ( null === $latest || $time > $latest ) ) {
					$latest = $time;
				}
			}
		}
		return $latest;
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
		foreach ( self::rows( "WHERE decision = 'restored' AND decided_at IS NOT NULL ORDER BY id ASC LIMIT %d", array( $cap ) ) as $row ) {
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
	 * Delete a test's row when it can be deleted.
	 *
	 * @param int $id Test id.
	 */
	public static function delete( int $id ): bool {
		$row = self::get( $id );
		return $row && self::can_delete( $row ) && self::remove( $id );
	}

	/**
	 * A page of tests for the screen: newest first.
	 *
	 * @param array<string, mixed> $args `state` (optional) and `page` (from 1).
	 * @return array{rows:array<int, array<string, mixed>>,total:int}
	 */
	public static function list( array $args = array() ): array {
		global $wpdb;
		$where  = '';
		$params = array();
		if ( ! empty( $args['state'] ) ) {
			$where    = 'WHERE state = %s';
			$params[] = (string) $args['state'];
		}
		$table = esc_sql( Lifecycle::table() );
		$quiet = $wpdb->suppress_errors( true );
		$sql   = "SELECT COUNT(*) FROM `{$table}` {$where}";
		$total = $wpdb->get_var( $params ? $wpdb->prepare( $sql, $params ) : $sql ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared -- Our own table name.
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
			'rows'  => self::rows( $where . ' ORDER BY started_at DESC, id DESC LIMIT %d OFFSET %d', $params ),
			'total' => (int) $total,
		);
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
	 * A comma-separated list of %s placeholders.
	 *
	 * @param array<int, string> $values Values.
	 */
	private static function placeholders( array $values ): string {
		return implode( ', ', array_fill( 0, count( $values ), '%s' ) );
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
		$sets   = array();
		$params = array();
		foreach ( $fields as $column => $value ) {
			if ( null === $value ) {
				$sets[] = "`{$column}` = NULL";
			} else {
				$sets[]   = "`{$column}` = %s";
				$params[] = $value;
			}
		}
		$params[] = $id;
		$guard    = '';
		if ( $states ) {
			$guard  = ' AND state IN (' . self::placeholders( $states ) . ')';
			$params = array_merge( $params, array_values( $states ) );
		}
		$sql   = 'UPDATE `' . esc_sql( Lifecycle::table() ) . '` SET ' . implode( ', ', $sets ) . ' WHERE id = %d' . $guard;
		$quiet = $wpdb->suppress_errors( true );
		$done  = $wpdb->query( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared -- Our own table name and columns.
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
		$wpdb->suppress_errors( $quiet );
		return 1 === $done;
	}

	/**
	 * First row for a WHERE tail.
	 *
	 * @param string            $tail   SQL after the table name, with placeholders.
	 * @param array<int, mixed> $params Values.
	 * @return array<string, mixed>|null
	 */
	private static function row( string $tail, array $params = array() ): ?array {
		$rows = self::rows( $tail . ' LIMIT 1', $params );
		return $rows[0] ?? null;
	}

	/**
	 * Rows for a WHERE tail.
	 *
	 * @param string            $tail   SQL after the table name, with placeholders.
	 * @param array<int, mixed> $params Values.
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows( string $tail, array $params = array() ): array {
		global $wpdb;
		$sql   = 'SELECT * FROM `' . esc_sql( Lifecycle::table() ) . '` ' . $tail;
		$quiet = $wpdb->suppress_errors( true );
		$rows  = $wpdb->get_results( $params ? $wpdb->prepare( $sql, $params ) : $sql, ARRAY_A ); // phpcs:ignore WordPress.DB, WordPress.DB.PreparedSQL.NotPrepared -- Our own table name.
		$wpdb->suppress_errors( $quiet );
		return is_array( $rows ) ? $rows : array();
	}
}

<?php
/**
 * The 500-test fixture (SPEC §10): seeds the tests table directly, for the screen's query and time budgets.
 *
 * Run: bin/dev wp eval-file tests/fixtures/tests/seed.php   (add the word clear after the path to empty the table instead; WP-CLI refuses a --clear flag).
 * Every run first truncates the tests table, so any existing test rows are removed before seeding (with clear, the table is only emptied).
 * No hooks, no requests, no post meta: rows go in through $wpdb->insert() only. tests/ never ships.
 *
 * @package Performant\SeoTitleTesting
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'perftitle_fixture_seed_tests' ) ) {
	/**
	 * Insert $count rows: one measuring, the rest finished or stopped, every verdict and stop reason in use.
	 *
	 * @param int $count Rows to insert (500, the cap).
	 * @param int $now   The lab's clock, a Unix time; started_at counts back from it an hour apart.
	 * @return int Rows inserted.
	 */
	function perftitle_fixture_seed_tests( int $count = 500, int $now = 0 ): int {
		global $wpdb;
		$now      = $now ? $now : time();
		$table    = \Performant\SeoTitleTesting\Lifecycle::table();
		$verdicts = array( 'higher', 'lower', 'unclear', 'position-moved', 'too-little', 'no-data' );
		$reasons  = array( 'owner', 'page-gone', 'url-changed', 'title-lost', 'disconnected', 'deactivated' );
		$inserted = 0;
		for ( $i = 0; $i < $count; $i++ ) {
			$started = gmdate( 'Y-m-d H:i:s', $now - ( $i + 1 ) * HOUR_IN_SECONDS );
			$day     = gmdate( 'Y-m-d', $now - ( $i + 1 ) * HOUR_IN_SECONDS );
			$row     = array(
				'post_id'        => 1000 + $i,
				'url'            => 'https://example.org/fixture-' . $i . '/',
				'original_title' => 'Original title ' . $i,
				'test_title'     => 'Test title ' . $i,
				'length_days'    => 14,
				'state'          => 0 === $i ? 'measuring' : ( 0 === $i % 3 ? 'stopped' : 'finished' ),
				'started_at'     => $started,
				'baseline_start' => gmdate( 'Y-m-d', strtotime( $day ) - 15 * DAY_IN_SECONDS ),
				'baseline_end'   => gmdate( 'Y-m-d', strtotime( $day ) - DAY_IN_SECONDS ),
				'decision'       => '',
				'applied'        => 0,
			);
			if ( 0 === $i ) {
				$row['test_start'] = $day;
				$row['applied']    = 1;
			} else {
				$row['finished_at'] = $started;
				$row['decision']    = 0 === $i % 2 ? 'kept' : 'restored';
				$row['applied']     = 1 === $i ? 1 : 0;
				if ( 'stopped' === $row['state'] ) {
					$row['stop_reason'] = $reasons[ $i % count( $reasons ) ];
				} else {
					$row['verdict'] = $verdicts[ $i % count( $verdicts ) ];
				}
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- A test-only fixture.
			$inserted += (int) $wpdb->insert( $table, $row );
		}
		\Performant\SeoTitleTesting\Tests::forget();
		return $inserted;
	}
}

if ( defined( 'WP_CLI' ) && WP_CLI && isset( $GLOBALS['argv'] ) ) {
	\Performant\SeoTitleTesting\Lifecycle::ensure();
	$perftitle_table = \Performant\SeoTitleTesting\Lifecycle::table();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our own table.
	$GLOBALS['wpdb']->query( "TRUNCATE TABLE `{$perftitle_table}`" );
	if ( in_array( 'clear', (array) ( $args ?? array() ), true ) || in_array( '--clear', (array) $GLOBALS['argv'], true ) ) {
		WP_CLI::success( 'Tests table emptied.' );
	} else {
		WP_CLI::success( perftitle_fixture_seed_tests() . ' tests seeded.' );
	}
}

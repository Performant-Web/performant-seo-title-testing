<?php
/**
 * The `wp performant-title` commands (SPEC F8). A person at the shell counts as the owner.
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting;

use Performant\SeoTitleTesting\Admin\Labels;
use Performant\SeoTitleTesting\Admin\Panel;
use Performant\SeoTitleTesting\Core\Jobs;
use Performant\SeoTitleTesting\Jobs\DailyJob;

/**
 * The do_* methods hold the work and return `code`, `lines` and `items`; the command methods only print,
 * so the work is testable without WP-CLI. Exit codes: 0 done, 1 failed, 2 wrong argument.
 */
final class Cli {

	private const LIST_COLUMNS = array( 'id', 'kind', 'url', 'state', 'stop_reason', 'verdict', 'decision', 'applied', 'test_title', 'started_at' );
	private const STATES       = array( Tests::UNCONFIRMED, Tests::WAITING, Tests::MEASURING, Tests::FINISHED, Tests::STOPPED );

	/**
	 * List the tests, newest first.
	 *
	 * ## OPTIONS
	 *
	 * [--state=<state>]
	 * : One of unconfirmed, waiting, measuring, finished, stopped.
	 *
	 * [--format=<format>]
	 * : table, json or csv. Default table.
	 *
	 * @param array<int, string>   $args  Positional arguments.
	 * @param array<string, mixed> $assoc Options.
	 */
	public function list( $args, $assoc ): void {
		unset( $args );
		$result = $this->do_list( $assoc );
		$format = (string) ( $assoc['format'] ?? 'table' );
		if ( 0 === $result['code'] && ! empty( $result['items'] ) ) {
			\WP_CLI\Utils\format_items( $format, $result['items'], self::LIST_COLUMNS );
			return;
		}
		if ( 0 === $result['code'] && in_array( $format, array( 'csv', 'json' ), true ) ) {
			\WP_CLI::line( 'csv' === $format ? implode( ',', self::LIST_COLUMNS ) : '[]' );
			return;
		}
		$this->finish( $result );
	}

	/**
	 * Show every stored field of one test.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : The test id.
	 *
	 * [--format=<format>]
	 * : table or json. Default table.
	 *
	 * @param array<int, string>   $args  Positional arguments.
	 * @param array<string, mixed> $assoc Options.
	 */
	public function show( $args, $assoc ): void {
		$result = $this->do_show( $args, $assoc );
		if ( 0 === $result['code'] && ! empty( $result['items'] ) ) {
			\WP_CLI\Utils\format_items( 'table', $result['items'], array( 'Field', 'Value' ) );
			return;
		}
		$this->finish( $result );
	}

	/**
	 * Run the daily check's steps for the running test now, and print the state afterwards.
	 *
	 * @param array<int, string>   $args  Positional arguments.
	 * @param array<string, mixed> $assoc Options.
	 */
	public function check( $args, $assoc ): void {
		unset( $args, $assoc );
		$this->finish( $this->do_check() );
	}

	/**
	 * Put the previous title back (F6's Restore).
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : The test id.
	 *
	 * [--yes]
	 * : Answer yes to the confirmation.
	 *
	 * @param array<int, string>   $args  Positional arguments.
	 * @param array<string, mixed> $assoc Options.
	 */
	public function restore( $args, $assoc ): void {
		$this->finish( $this->do_restore( $args, $assoc, array( $this, 'ask' ) ) );
	}

	/**
	 * Remove the plugin's data from every site of a network, 100 sites at a time, as uninstall would.
	 * Safe to run again after an interruption.
	 *
	 * ## OPTIONS
	 *
	 * [--network]
	 * : Required: run on every site of the network.
	 *
	 * @param array<int, string>   $args  Positional arguments.
	 * @param array<string, mixed> $assoc Options.
	 */
	public function cleanup( $args, $assoc ): void {
		unset( $args );
		$this->finish( $this->do_cleanup( $assoc ) );
	}

	/**
	 * The cleanup's work (SPEC §14, F8).
	 *
	 * @param array<string, mixed> $assoc Options.
	 * @return array{code: int, lines: list<string>}
	 */
	public function do_cleanup( array $assoc ): array {
		if ( ! is_multisite() ) {
			return $this->result( 2, 'This site is not part of a network.' );
		}
		if ( empty( $assoc['network'] ) ) {
			return $this->result( 2, 'Use --network: cleanup runs on every site of the network.' );
		}
		$failed  = array();
		$cleaned = 0;
		for ( $offset = 0; ; $offset += 100 ) {
			$ids = get_sites(
				array(
					'fields'  => 'ids',
					'number'  => 100,
					'offset'  => $offset,
					'orderby' => 'id',
					'order'   => 'ASC',
				)
			);
			if ( ! $ids ) {
				break;
			}
			foreach ( $ids as $id ) {
				$why = $this->cleanup_site( (int) $id );
				if ( '' === $why ) {
					++$cleaned;
				} else {
					$failed[] = 'Site ' . $id . ': ' . $why;
				}
			}
		}
		if ( $failed ) {
			return array(
				'code'  => 1,
				'lines' => $failed,
			);
		}
		update_site_option( Lifecycle::CLEANED_OPTION, 1 );
		return $this->result( 0, 'Cleaned ' . $cleaned . ' sites.' );
	}

	/**
	 * Clean one site; the reason it failed, or an empty string.
	 *
	 * @param int $id Site id.
	 */
	private function cleanup_site( int $id ): string {
		$why = '';
		switch_to_blog( $id );
		try {
			$keep = (bool) get_option( Lifecycle::KEEP_DATA_OPTION );
			Lifecycle::uninstall_site();
			if ( ! $keep && Lifecycle::table_exists() ) {
				$why = 'The table is still there.';
			}
		} catch ( \Throwable $e ) {
			$why = $e->getMessage();
		}
		restore_current_blog();
		return $why;
	}

	/**
	 * The list's work.
	 *
	 * @param array<string, mixed> $assoc Options.
	 * @return array{code: int, lines: list<string>, items?: list<array<string, mixed>>}
	 */
	public function do_list( array $assoc ): array {
		if ( Lifecycle::cleaned() ) {
			return $this->result( 1, Lifecycle::cleaned_text() );
		}
		Lifecycle::catch_up();
		if ( ! Lifecycle::ensure() ) {
			return $this->no_table();
		}
		$state  = (string) ( $assoc['state'] ?? '' );
		$format = (string) ( $assoc['format'] ?? 'table' );
		if ( '' !== $state && ! in_array( $state, self::STATES, true ) ) {
			return $this->result( 2, 'Unknown state: ' . $state . '. Use one of: ' . implode( ', ', self::STATES ) . '.' );
		}
		if ( ! in_array( $format, array( 'table', 'json', 'csv' ), true ) ) {
			return $this->result( 2, 'Unknown format: ' . $format . '. Use one of: table, json, csv.' );
		}
		$items = array();
		foreach ( Tests::all( $state ) as $row ) {
			$item = array();
			foreach ( self::LIST_COLUMNS as $column ) {
				$item[ $column ] = $row[ $column ] ?? ( 'kind' === $column ? 'title' : '' );
			}
			$items[] = $item;
		}
		$result          = $this->result( 0 );
		$result['items'] = $items;
		if ( ! $items && 'table' === $format ) {
			$result['lines'] = array( 'No tests.' );
		}
		return $result;
	}

	/**
	 * The show's work.
	 *
	 * @param array<int, string>   $args  Positional arguments.
	 * @param array<string, mixed> $assoc Options.
	 * @return array{code: int, lines: list<string>, items?: list<array<string, mixed>>}
	 */
	public function do_show( array $args, array $assoc ): array {
		if ( Lifecycle::cleaned() ) {
			return $this->result( 1, Lifecycle::cleaned_text() );
		}
		Lifecycle::catch_up();
		if ( ! Lifecycle::ensure() ) {
			return $this->no_table();
		}
		$format = (string) ( $assoc['format'] ?? 'table' );
		if ( ! in_array( $format, array( 'table', 'json' ), true ) ) {
			return $this->result( 2, 'Unknown format: ' . $format . '. Use one of: table, json.' );
		}
		$row = $this->find( $args );
		if ( is_string( $row ) ) {
			return $this->result( 2, $row );
		}
		if ( 'json' === $format ) {
			return $this->result( 0, (string) wp_json_encode( $row, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		}
		$items = array();
		foreach ( $row as $field => $value ) {
			$items[] = array(
				'Field' => $field,
				'Value' => null === $value ? '' : (string) $value,
			);
		}
		$result          = $this->result( 0 );
		$result['items'] = $items;
		return $result;
	}

	/**
	 * The check's work: the steps of the daily check, in this process.
	 *
	 * @return array{code: int, lines: list<string>}
	 */
	public function do_check(): array {
		if ( Lifecycle::cleaned() ) {
			return $this->result( 1, Lifecycle::cleaned_text() );
		}
		Lifecycle::catch_up();
		if ( ! Lifecycle::ensure() ) {
			return $this->no_table();
		}
		$test = Tests::running();
		if ( ! $test ) {
			return $this->result( 0, 'No test is running.' );
		}
		$before = (int) $test['fail_count'];
		if ( false === Jobs::run_now( DailyJob::JOB, DailyJob::progress_for( $test ) ) ) {
			return $this->result( 1, 'A check is already running.' );
		}
		$after = Tests::get( (int) $test['id'] );
		if ( ! $after ) {
			return $this->result( 1, 'Test #' . $test['id'] . ' no longer exists.' );
		}
		$lines = array( 'Test #' . $after['id'] . ': ' . Labels::state( $after ) );
		if ( ! empty( $after['last_error'] ) ) {
			$lines[] = 'Last error: ' . $after['last_error'];
		}
		$failed = (int) $after['fail_count'] > $before || Tests::STOPPED === $after['state'];
		return array(
			'code'  => $failed ? 1 : 0,
			'lines' => $lines,
		);
	}

	/**
	 * The restore's work. Only this command changes a title.
	 *
	 * @param array<int, string>   $args    Positional arguments.
	 * @param array<string, mixed> $assoc   Options.
	 * @param callable             $confirm Called with the question; true to go on.
	 * @return array{code: int, lines: list<string>}
	 */
	public function do_restore( array $args, array $assoc, callable $confirm ): array {
		if ( Lifecycle::cleaned() ) {
			return $this->result( 1, Lifecycle::cleaned_text() );
		}
		Lifecycle::catch_up();
		if ( ! Lifecycle::ensure() ) {
			return $this->no_table();
		}
		$row = $this->find( $args );
		if ( is_string( $row ) ) {
			return $this->result( 2, $row );
		}
		$headline = Labels::headline( $row );
		$after    = Panel::title_after_restore( $row );
		if ( empty( $assoc['yes'] ) && ! $confirm( sprintf( 'Put the previous title back on %1$s? The page will show "%2$s".', $headline, $after ) ) ) {
			return $this->result( 0, 'Nothing was changed.' );
		}
		$done = Tests::restore( (int) $row['id'] );
		if ( is_wp_error( $done ) ) {
			return $this->result( 1, $done->get_error_message() );
		}
		return $this->result( 0, sprintf( 'Restored. %1$s now shows "%2$s".', $headline, $after ) );
	}

	/**
	 * Ask on the terminal; anything but y means no.
	 *
	 * @param string $question The question.
	 */
	public function ask( string $question ): bool {
		fwrite( STDOUT, $question . ' [y/n] ' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return 'y' === strtolower( trim( (string) fgets( STDIN ) ) );
	}

	/**
	 * The row for the first argument, or the message why not.
	 *
	 * @param array<int, string> $args Positional arguments.
	 * @return array<string, mixed>|string
	 */
	private function find( array $args ) {
		$given = (string) ( $args[0] ?? '' );
		$id    = ctype_digit( $given ) ? (int) $given : 0;
		$row   = $id > 0 ? Tests::get( $id ) : null;
		return $row ? $row : 'Test ' . $given . ' does not exist.';
	}

	/**
	 * A result with at most one line.
	 *
	 * @param int    $code Exit code.
	 * @param string $line The line, if any.
	 * @return array{code: int, lines: list<string>}
	 */
	private function result( int $code, string $line = '' ): array {
		return array(
			'code'  => $code,
			'lines' => '' === $line ? array() : array( $line ),
		);
	}

	/**
	 * The result for a missing table (SPEC F8, §11).
	 *
	 * @return array{code: int, lines: list<string>}
	 */
	private function no_table(): array {
		return $this->result( 1, Lifecycle::table_error_text() );
	}

	/**
	 * Print the lines (to STDERR for a failure) and end with the code.
	 *
	 * @param array{code: int, lines: list<string>} $result The result.
	 */
	private function finish( array $result ): void {
		foreach ( $result['lines'] as $line ) {
			if ( $result['code'] ) {
				\WP_CLI::error( $line, false );
			} else {
				\WP_CLI::line( $line );
			}
		}
		if ( $result['code'] ) {
			\WP_CLI::halt( $result['code'] );
		}
	}
}

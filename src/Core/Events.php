<?php
/**
 * The event log (CORE C6): one option, a list of entries in time order, kept 90 days and capped at 1,000.
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Core;

use Performant\SeoTitleTesting\Periods;

/**
 * Every method returns its empty value when the option is missing or not a list.
 *
 * The log is an option rather than a table: the plugin writes a handful of entries a day, and the
 * cap keeps it small. It is never autoloaded, so pages that do not read it do not pay for it.
 *
 * @phpstan-type Entry array{time: string, kind: string, data: array<string, mixed>}
 */
final class Events {

	private const OPTION      = 'perftitle_events';
	private const RETAIN_DAYS = 90;
	private const CAP         = 1000;

	/**
	 * Keys that must never be stored, at any depth: credentials (Must never 8).
	 */
	private const SECRET_KEYS = array( 'key', 'private_key', 'token', 'access_token' );

	/**
	 * Append an entry of the given kind, then apply retention and the cap.
	 *
	 * @param string               $kind Entry kind, e.g. `title_change`.
	 * @param array<string, mixed> $data Entry data. Secret keys are dropped before saving.
	 */
	public static function record( string $kind, array $data ): void {
		$entries   = self::read();
		$entries[] = array(
			'time' => Periods::now()->format( 'Y-m-d H:i:s' ),
			'kind' => $kind,
			'data' => self::without_secrets( $data ),
		);

		$entries = self::retain( $entries );

		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, $entries, '', false );
			return;
		}
		update_option( self::OPTION, $entries );
	}

	/**
	 * One page of entries of a kind, newest first.
	 *
	 * @param string $kind     Entry kind.
	 * @param int    $page     Page number, from 1.
	 * @param int    $per_page Entries per page.
	 * @return list<Entry>
	 */
	public static function list( string $kind, int $page, int $per_page ): array {
		$offset = ( max( 1, $page ) - 1 ) * max( 1, $per_page );

		return array_slice( self::of_kind( $kind ), $offset, max( 1, $per_page ) );
	}

	/**
	 * How many entries of a kind are kept.
	 *
	 * @param string $kind Entry kind.
	 */
	public static function count( string $kind ): int {
		return count( self::of_kind( $kind ) );
	}

	/**
	 * The newest entries of every kind, newest first.
	 *
	 * @param int $n How many.
	 * @return list<Entry>
	 */
	public static function last( int $n ): array {
		return array_slice( array_reverse( self::read() ), 0, max( 0, $n ) );
	}

	/**
	 * Entries of one kind, newest first.
	 *
	 * @param string $kind Entry kind.
	 * @return list<Entry>
	 */
	private static function of_kind( string $kind ): array {
		$matching = array_filter(
			self::read(),
			static fn ( array $entry ): bool => $entry['kind'] === $kind
		);

		return array_reverse( array_values( $matching ) );
	}

	/**
	 * The stored entries, oldest first.
	 *
	 * @return list<Entry>
	 */
	private static function read(): array {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			return array();
		}

		/**
		 * The stored list, typed for PHPStan (get_option() returns mixed).
		 *
		 * @var list<Entry> $entries
		 */
		$entries = array_values( array_filter( $stored, 'is_array' ) );
		return $entries;
	}

	/**
	 * Sort by time, drop entries older than the retention period, then the oldest beyond the cap.
	 *
	 * @param array<int, Entry> $entries Entries to trim.
	 * @return list<Entry> Trimmed entries, oldest first.
	 */
	private static function retain( array $entries ): array {
		// 'Y-m-d H:i:s' in UTC sorts the same as time order, so a string compare is enough.
		usort( $entries, static fn ( array $a, array $b ): int => strcmp( $a['time'], $b['time'] ) );

		$cutoff = Periods::now()->modify( '-' . self::RETAIN_DAYS . ' days' )->format( 'Y-m-d H:i:s' );
		$kept   = array_values( array_filter( $entries, static fn ( array $entry ): bool => $entry['time'] >= $cutoff ) );

		return array_slice( $kept, -self::CAP );
	}

	/**
	 * A copy of the data with the secret keys removed, at any depth.
	 *
	 * @param array<string, mixed> $data Entry data.
	 * @return array<string, mixed> The data without secret keys.
	 */
	private static function without_secrets( array $data ): array {
		foreach ( self::SECRET_KEYS as $secret ) {
			unset( $data[ $secret ] );
		}
		foreach ( $data as $name => $value ) {
			if ( is_array( $value ) ) {
				$data[ $name ] = self::without_secrets( $value );
			}
		}

		return $data;
	}
}

<?php
/**
 * The adjusted difference, its range, the verdict and the texts of a result (SPEC §8 F5, §9).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Numbers in; difference, range and verdict out. No I/O. Every rule compares the stored (rounded) values, so a
 * verdict can be recomputed from its row.
 */
final class Verdict {

	private const MIN_CELL = 10;

	/**
	 * The ends of the range are this many standard errors from the difference (95%).
	 */
	private const Z = 1.96;

	/**
	 * Computes the verdict for a set of numbers (keys as in SPEC F5; positions are floats).
	 *
	 * @param array<string,int|float> $n The eight counts and the two positions.
	 * @return array{verdict:string,diff:?float,diff_low:?float,diff_high:?float,page_base_pos:float,page_test_pos:float}
	 */
	public static function compute( array $n ): array {
		$out = array(
			'verdict'       => 'unclear',
			'diff'          => null,
			'diff_low'      => null,
			'diff_high'     => null,
			'page_base_pos' => round( (float) ( $n['page_base_pos'] ?? 0 ), 2 ),
			'page_test_pos' => round( (float) ( $n['page_test_pos'] ?? 0 ), 2 ),
		);

		if ( 0 === (int) $n['page_base_impr'] || 0 === (int) $n['page_test_impr'] ) {
			$out['verdict'] = 'no-data';
			return $out;
		}
		if ( ! empty( self::short_cells( $n, 'page' ) ) || ! empty( self::short_cells( $n, 'rest' ) ) ) {
			$out['verdict'] = 'too-little';
			return $out;
		}

		$out = array_merge( $out, self::difference( $n ) );

		$tolerance = (float) apply_filters( 'perftitle_position_tolerance', 1.0 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$moved     = abs( (int) round( $out['page_base_pos'] * 100 ) - (int) round( $out['page_test_pos'] * 100 ) );
		if ( $moved >= (int) round( $tolerance * 100 ) ) {
			$out['verdict'] = 'position-moved';
		} elseif ( $out['diff_low'] > 0 ) {
			$out['verdict'] = 'higher';
		} elseif ( $out['diff_high'] < 0 ) {
			$out['verdict'] = 'lower';
		}
		return $out;
	}

	/**
	 * The adjusted difference and the ends of its range, from unrounded values, each then rounded to four.
	 *
	 * @param array<string,int|float> $n The numbers.
	 * @return array{diff:float,diff_low:float,diff_high:float}
	 */
	private static function difference( array $n ): array {
		$cells = array();
		foreach ( array( 'page_base', 'page_test', 'rest_base', 'rest_test' ) as $cell ) {
			$impr           = (int) $n[ $cell . '_impr' ];
			$p              = (int) $n[ $cell . '_clicks' ] / $impr;
			$cells[ $cell ] = array( $p, $p * ( 1 - $p ) / $impr );
		}
		$d  = ( $cells['page_test'][0] - $cells['page_base'][0] ) - ( $cells['rest_test'][0] - $cells['rest_base'][0] );
		$se = sqrt( $cells['page_base'][1] + $cells['page_test'][1] + $cells['rest_base'][1] + $cells['rest_test'][1] );
		return array(
			'diff'      => round( $d, 4 ),
			'diff_low'  => round( $d - self::Z * $se, 4 ),
			'diff_high' => round( $d + self::Z * $se, 4 ),
		);
	}

	/**
	 * Whether either period of one group (page or rest) falls short of the threshold.
	 *
	 * @param array<string,int|float> $n      The numbers.
	 * @param string                  $group  'page' or 'rest'.
	 * @return string[] The short periods ('base', 'test').
	 */
	private static function short_cells( array $n, string $group ): array {
		$short = array();
		foreach ( array( 'base', 'test' ) as $period ) {
			$clicks = (int) $n[ "{$group}_{$period}_clicks" ];
			$impr   = (int) $n[ "{$group}_{$period}_impr" ];
			if ( $clicks < self::MIN_CELL || $impr - $clicks < self::MIN_CELL ) {
				$short[] = $period;
			}
		}
		return $short;
	}

	/**
	 * A stored fraction as points to one decimal, in integer arithmetic (SPEC F5 "Showing points").
	 *
	 * @param float $fraction For example 0.0190.
	 */
	public static function points( float $fraction ): string {
		$n         = (int) round( $fraction * 10000 );
		$magnitude = intdiv( abs( $n ) + 5, 10 );
		$text      = intdiv( $magnitude, 10 ) . '.' . ( $magnitude % 10 );
		return ( $n < 0 && $magnitude > 0 ? '−' : '' ) . $text;
	}

	/**
	 * The "Shown as" column.
	 *
	 * @param string $verdict One of the six verdicts.
	 */
	public static function label( string $verdict ): string {
		switch ( $verdict ) {
			case 'no-data':
				return __( 'No Search Console data for this page', 'performant-seo-title-testing' );
			case 'too-little':
				return __( 'Too little data to say', 'performant-seo-title-testing' );
			case 'position-moved':
				return __( 'The page\'s position changed, so the titles can\'t be compared', 'performant-seo-title-testing' );
			case 'higher':
				return __( 'Higher click-through rate with the test title', 'performant-seo-title-testing' );
			case 'lower':
				return __( 'Lower click-through rate with the test title', 'performant-seo-title-testing' );
			default:
				return __( 'No clear difference', 'performant-seo-title-testing' );
		}
	}

	/**
	 * The "Text under it" column.
	 *
	 * @param array<string,mixed> $row The computed result plus the numbers, and for `no-data` the `url`,
	 *                                 `baseline_start`, `baseline_end`, `test_start` and `test_end` dates.
	 */
	public static function text( array $row ): string {
		switch ( $row['verdict'] ) {
			case 'no-data':
				return self::no_data_text( $row );
			case 'too-little':
				return self::too_little_text( $row );
			case 'position-moved':
				return sprintf(
					/* translators: 1: position before, 2: position after. */
					__( 'Average position went from %1$s to %2$s. Click-through rate depends on position far more than on the title.', 'performant-seo-title-testing' ),
					sprintf( '%.1F', $row['page_base_pos'] ),
					sprintf( '%.1F', $row['page_test_pos'] )
				);
			case 'higher':
				return sprintf(
					/* translators: 1: points, 2: low end of the range, 3: high end. */
					__( '%1$s points higher than the rest of the site\'s change (range %2$s to %3$s).', 'performant-seo-title-testing' ),
					self::points( abs( (float) $row['diff'] ) ),
					self::points( (float) $row['diff_low'] ),
					self::points( (float) $row['diff_high'] )
				);
			case 'lower':
				return sprintf(
					/* translators: 1: points, 2: low end of the range, 3: high end. */
					__( '%1$s points lower than the rest of the site\'s change (range %2$s to %3$s).', 'performant-seo-title-testing' ),
					self::points( abs( (float) $row['diff'] ) ),
					self::points( (float) $row['diff_low'] ),
					self::points( (float) $row['diff_high'] )
				);
			default:
				return sprintf(
					/* translators: 1: low end of the range, 2: high end. */
					__( 'The range runs from %1$s to %2$s points, so it includes no change at all.', 'performant-seo-title-testing' ),
					self::points( (float) $row['diff_low'] ),
					self::points( (float) $row['diff_high'] )
				);
		}
	}

	/**
	 * Text of verdict 1.
	 *
	 * @param array<string,mixed> $row The row.
	 */
	private static function no_data_text( array $row ): string {
		if ( 0 === (int) $row['page_base_impr'] ) {
			$days   = (int) ( new DateTimeImmutable( $row['baseline_start'] ) )->diff( new DateTimeImmutable( $row['baseline_end'] ) )->days + 1;
			$period = sprintf(
				/* translators: 1: number of days, 2: first date, 3: last date. */
				__( 'the %1$d days before the test (%2$s to %3$s)', 'performant-seo-title-testing' ),
				$days,
				self::date( $row['baseline_start'] ),
				self::date( $row['baseline_end'] )
			);
		} else {
			$period = sprintf(
				/* translators: 1: first date, 2: last date. */
				__( 'the test period (%1$s to %2$s)', 'performant-seo-title-testing' ),
				self::date( $row['test_start'] ),
				self::date( $row['test_end'] )
			);
		}
		return sprintf(
			/* translators: 1: the page address, 2: the period. */
			__( 'Search Console has no numbers for %1$s in %2$s. It counts clicks under the address Google treats as canonical.', 'performant-seo-title-testing' ),
			(string) $row['url'],
			$period
		);
	}

	/**
	 * Text of verdict 2: the page's pairs, or the rest's when only the rest falls short.
	 *
	 * @param array<string,mixed> $row The row.
	 */
	private static function too_little_text( array $row ): string {
		$group = empty( self::short_cells( $row, 'page' ) ) ? 'rest' : 'page';
		return sprintf(
			/* translators: 1: clicks before, 2: impressions before, 3: clicks after, 4: impressions after. */
			__( 'The page had %1$s clicks from %2$s impressions before and %3$s from %4$s after. A comparison needs at least 10 clicks in each period, for the page and for the rest of the site.', 'performant-seo-title-testing' ),
			number_format_i18n( (int) $row[ "{$group}_base_clicks" ] ),
			number_format_i18n( (int) $row[ "{$group}_base_impr" ] ),
			number_format_i18n( (int) $row[ "{$group}_test_clicks" ] ),
			number_format_i18n( (int) $row[ "{$group}_test_impr" ] )
		);
	}

	/**
	 * A Y-m-d date in the site's date format.
	 *
	 * @param string $ymd The date.
	 */
	public static function date( string $ymd ): string {
		$utc = new DateTimeZone( 'UTC' );
		return (string) wp_date( get_option( 'date_format' ), ( new DateTimeImmutable( $ymd . ' 12:00:00', $utc ) )->getTimestamp(), $utc );
	}

	/**
	 * The limits paragraph, shown with every result; a description test's adds one sentence (F13).
	 *
	 * @param string $kind title or description.
	 */
	public static function limits( string $kind = 'title' ): string {
		$text = __( 'This compares two stretches of time, not two groups of searchers. Other things changed between them too: what people searched for, competitors\' results, Google\'s own updates. The comparison with the rest of the site allows for changes that touched the whole site, not ones that touched only this page. The range covers counting noise alone, so the real uncertainty is wider. Google chooses the title it shows in results and may have shown another; Search Console does not report which title was shown.', 'performant-seo-title-testing' );
		if ( 'description' !== $kind ) {
			return $text;
		}
		return $text . ' ' . __( 'Google often shows text of its own choosing instead of the meta description, so this change may not have been shown to searchers at all.', 'performant-seo-title-testing' );
	}
}

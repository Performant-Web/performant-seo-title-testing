<?php
/**
 * The words the screen uses for a test's state, stop reason and verdict (SPEC §8).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Admin;

use Performant\SeoTitleTesting\Periods;
use Performant\SeoTitleTesting\Tests;

/**
 * Labels and small display helpers shared by the list and the panel.
 */
final class Labels {

	/**
	 * What the row tests: `description` for a meta description test (F13), else `title`.
	 *
	 * @param array<string, mixed> $row A test row, or a log entry's data.
	 */
	public static function noun( array $row ): string {
		return 'description' === ( $row['kind'] ?? 'title' ) ? 'description' : 'title';
	}

	/**
	 * The panel's words that name what is tested (F6, F13).
	 *
	 * @param string $noun title or description.
	 * @return array<string, string>
	 */
	public static function words( string $noun ): array {
		if ( 'description' === $noun ) {
			return array(
				'original'        => __( 'Original description', 'performant-seo-title-testing' ),
				'test'            => __( 'Test description', 'performant-seo-title-testing' ),
				'kept_note'       => __( "This description is shown while the plugin is active. To make it permanent, copy it into your SEO plugin's meta description field for this page, then press Stop applying this description.", 'performant-seo-title-testing' ),
				'keep'            => __( 'Keep the test description', 'performant-seo-title-testing' ),
				/* translators: 1: page headline, 2: description. */
				'keep_confirm'    => __( 'Keep the test description on %1$s? The page keeps showing "%2$s".', 'performant-seo-title-testing' ),
				'stop'            => __( 'Stop applying this description', 'performant-seo-title-testing' ),
				'restore'         => __( 'Restore the original description', 'performant-seo-title-testing' ),
				/* translators: 1: page headline, 2: description. */
				'restore_confirm' => __( 'Put the previous description back on %1$s? The page will show "%2$s".', 'performant-seo-title-testing' ),
				/* translators: %d: test id. */
				'delete_confirm'  => __( "Delete test #%d? Its row is removed; the page's description doesn't change.", 'performant-seo-title-testing' ),
				'check'           => __( 'Check description', 'performant-seo-title-testing' ),
			);
		}
		return array(
			'original'        => __( 'Original title', 'performant-seo-title-testing' ),
			'test'            => __( 'Test title', 'performant-seo-title-testing' ),
			'kept_note'       => __( "This title is shown while the plugin is active. To make it permanent, copy it into your SEO plugin's title field for this page, then press Stop applying this title.", 'performant-seo-title-testing' ),
			'keep'            => __( 'Keep the test title', 'performant-seo-title-testing' ),
			/* translators: 1: page headline, 2: title. */
			'keep_confirm'    => __( 'Keep the test title on %1$s? The page keeps showing "%2$s".', 'performant-seo-title-testing' ),
			'stop'            => __( 'Stop applying this title', 'performant-seo-title-testing' ),
			'restore'         => __( 'Restore the original title', 'performant-seo-title-testing' ),
			/* translators: 1: page headline, 2: title. */
			'restore_confirm' => __( 'Put the previous title back on %1$s? The page will show "%2$s".', 'performant-seo-title-testing' ),
			/* translators: %d: test id. */
			'delete_confirm'  => __( "Delete test #%d? Its row is removed; the page's title doesn't change.", 'performant-seo-title-testing' ),
			'check'           => __( 'Check title', 'performant-seo-title-testing' ),
		);
	}

	/**
	 * The state's "Shown as" label.
	 *
	 * @param string $state A test state.
	 * @param string $noun  title or description.
	 */
	public static function state_name( string $state, string $noun = 'title' ): string {
		$names = array(
			Tests::UNCONFIRMED => 'description' === $noun ? __( 'Description not showing yet', 'performant-seo-title-testing' ) : __( 'Title not showing yet', 'performant-seo-title-testing' ),
			Tests::WAITING     => __( 'Waiting for Google to re-read the page', 'performant-seo-title-testing' ),
			Tests::MEASURING   => __( 'Measuring', 'performant-seo-title-testing' ),
			Tests::FINISHED    => __( 'Finished', 'performant-seo-title-testing' ),
			Tests::STOPPED     => __( 'Stopped', 'performant-seo-title-testing' ),
		);
		return $names[ $state ] ?? $state;
	}

	/**
	 * A row's state as shown: for a stopped test, the reason.
	 *
	 * @param array<string, mixed> $row A test row.
	 */
	public static function state( array $row ): string {
		if ( Tests::STOPPED !== $row['state'] ) {
			return self::state_name( (string) $row['state'], self::noun( $row ) );
		}
		$reason = self::reason( $row );
		return '' === $reason ? self::state_name( Tests::STOPPED ) : $reason;
	}

	/**
	 * The stop reason's label.
	 *
	 * @param array<string, mixed> $row A test row.
	 */
	private static function reason( array $row ): string {
		return self::stop_reason( (string) $row['stop_reason'], (string) $row['finished_at'], self::noun( $row ) );
	}

	/**
	 * A stop reason's label, or an empty string for an unknown reason.
	 *
	 * @param string $reason      A stop reason, one of Tests::STOP_*.
	 * @param string $finished_at When it stopped, UTC (`Y-m-d H:i:s`); used for the title-lost date.
	 * @param string $noun        title or description.
	 */
	public static function stop_reason( string $reason, string $finished_at, string $noun = 'title' ): string {
		$stopped = __( 'Stopped', 'performant-seo-title-testing' );
		switch ( $reason ) {
			case Tests::STOP_OWNER:
				return __( 'Stopped by you', 'performant-seo-title-testing' );
			case Tests::STOP_PAGE_GONE:
				return $stopped . ': ' . __( 'The page is no longer published', 'performant-seo-title-testing' );
			case Tests::STOP_URL_CHANGED:
				return $stopped . ': ' . __( "The page's address changed", 'performant-seo-title-testing' );
			case Tests::STOP_TITLE_LOST:
				$lost = 'description' === $noun
					/* translators: %s: a date. */
					? __( 'The page stopped showing the test description on %s', 'performant-seo-title-testing' )
					/* translators: %s: a date. */
					: __( 'The page stopped showing the test title on %s', 'performant-seo-title-testing' );
				return $stopped . ': ' . sprintf( $lost, self::pacific_date( $finished_at ) );
			case Tests::STOP_DISCONNECTED:
				return $stopped . ': ' . __( 'Google was disconnected', 'performant-seo-title-testing' );
			case Tests::STOP_DEACTIVATED:
				return $stopped . ': ' . __( 'The plugin was deactivated during the test', 'performant-seo-title-testing' );
		}
		return '';
	}

	/**
	 * The Pacific day of a UTC time, in the site's date format; empty when there is no time.
	 *
	 * @param string $utc UTC time, or ''.
	 */
	private static function pacific_date( string $utc ): string {
		if ( '' === $utc ) {
			return '';
		}
		$pacific = new \DateTimeZone( Periods::PACIFIC );
		// Noon, so no zone offset in the site's time zone can move the day.
		$noon = new \DateTimeImmutable( Periods::day( $utc ) . ' 12:00:00', $pacific );
		return (string) wp_date( get_option( 'date_format' ), $noon->getTimestamp(), $pacific );
	}

	/**
	 * The page's headline: the post's title (with "(posts page)" for the posts page), a term archive's label,
	 * or the stored address when the post or term is gone.
	 *
	 * @param array<string, mixed> $row A test row.
	 */
	public static function headline( array $row ): string {
		$id = (int) $row['post_id'];
		if ( 'term' === ( $row['object_type'] ?? 'post' ) ) {
			$term = get_term( $id );
			return $term instanceof \WP_Term ? self::term_label( $term ) : (string) $row['url'];
		}
		if ( ! get_post( $id ) ) {
			return (string) $row['url'];
		}
		if ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_for_posts' ) === $id ) {
			/* translators: %s: page headline. */
			return sprintf( __( '%s (posts page)', 'performant-seo-title-testing' ), get_the_title( $id ) );
		}
		return get_the_title( $id );
	}

	/**
	 * A term archive's headline: "Shoes (Category archive)".
	 *
	 * @param \WP_Term $term The term.
	 */
	public static function term_label( \WP_Term $term ): string {
		$taxonomy = get_taxonomy( $term->taxonomy );
		$singular = $taxonomy ? $taxonomy->labels->singular_name : $term->taxonomy;
		/* translators: 1: term name, 2: taxonomy singular name, such as Category. */
		return sprintf( __( '%1$s (%2$s archive)', 'performant-seo-title-testing' ), $term->name, $singular );
	}
}

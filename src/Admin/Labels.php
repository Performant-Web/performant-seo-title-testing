<?php
/**
 * The words the screen uses for a test's state, stop reason and verdict (SPEC §8).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Admin;

use Performant\SeoTitleTesting\Tests;

/**
 * Labels and small display helpers shared by the list and the panel.
 */
final class Labels {

	/**
	 * The state's "Shown as" label.
	 *
	 * @param string $state A test state.
	 */
	public static function state_name( string $state ): string {
		$names = array(
			Tests::UNCONFIRMED => __( 'Title not showing yet', 'performant-seo-title-testing' ),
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
			return self::state_name( (string) $row['state'] );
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
		$stopped = __( 'Stopped', 'performant-seo-title-testing' );
		switch ( (string) $row['stop_reason'] ) {
			case Tests::STOP_OWNER:
				return __( 'Stopped by you', 'performant-seo-title-testing' );
			case Tests::STOP_PAGE_GONE:
				return $stopped . ': ' . __( 'The page is no longer published', 'performant-seo-title-testing' );
			case Tests::STOP_URL_CHANGED:
				return $stopped . ': ' . __( "The page's address changed", 'performant-seo-title-testing' );
			case Tests::STOP_TITLE_LOST:
				$when = $row['finished_at'] ? wp_date( get_option( 'date_format' ), (int) strtotime( $row['finished_at'] . ' UTC' ) ) : '';
				/* translators: %s: a date. */
				return $stopped . ': ' . sprintf( __( 'The page stopped showing the test title on %s', 'performant-seo-title-testing' ), (string) $when );
			case Tests::STOP_DISCONNECTED:
				return $stopped . ': ' . __( 'Google was disconnected', 'performant-seo-title-testing' );
			case Tests::STOP_DEACTIVATED:
				return $stopped . ': ' . __( 'The plugin was deactivated during the test', 'performant-seo-title-testing' );
		}
		return '';
	}

	/**
	 * The page's headline: the post's title, or the stored address when the post is gone.
	 *
	 * @param array<string, mixed> $row A test row.
	 */
	public static function headline( array $row ): string {
		return get_post( (int) $row['post_id'] ) ? get_the_title( (int) $row['post_id'] ) : (string) $row['url'];
	}
}

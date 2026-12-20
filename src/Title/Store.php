<?php
/**
 * The applied title: the one code that writes or deletes the post meta `_perftitle_title` (SPEC §8 F2, F6, F7, §9).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Title;

use Performant\SeoTitleTesting\Core\Events;

/**
 * Touches only `_perftitle_title` and `perftitle_applied`; never another plugin's data (Must never 5).
 */
final class Store {

	public const META_KEY       = '_perftitle_title';
	public const APPLIED_OPTION = 'perftitle_applied';

	/**
	 * Write the applied title of a post, or with null remove it. Then recount and clear the post's cache.
	 *
	 * @param int         $post_id Post ID.
	 * @param string|null $title   The title, or null to remove it.
	 */
	public static function set( int $post_id, ?string $title ): void {
		if ( $post_id < 1 ) {
			return;
		}
		if ( null === $title ) {
			delete_post_meta( $post_id, self::META_KEY );
		} else {
			$value = array(
				'post_id' => $post_id,
				'title'   => $title,
			);
			// wp_slash: update_post_meta unslashes its value, which would eat backslashes in a title.
			update_post_meta( $post_id, self::META_KEY, wp_slash( $value ) );
		}
		self::recount();
		clean_post_cache( $post_id );
	}

	/**
	 * Log one title change (F7); apply and restore also tell other code through an action.
	 *
	 * @param int    $test_id Test ID.
	 * @param int    $post_id Post ID.
	 * @param string $action  applied, restored, kept or stopped.
	 * @param string $before  Title before.
	 * @param string $after   Title after.
	 * @param string $reason  Stop reason, for a stop.
	 */
	public static function log( int $test_id, int $post_id, string $action, string $before, string $after, string $reason = '' ): void {
		Events::record(
			'title_change',
			array(
				'test_id' => $test_id,
				'post_id' => $post_id,
				'action'  => $action,
				'before'  => $before,
				'after'   => $after,
				'reason'  => $reason,
			)
		);
		if ( in_array( $action, array( 'applied', 'restored' ), true ) ) {
			do_action( 'perftitle_title_changed', $post_id, $before, $after, $action );
		}
	}

	/**
	 * Count the `_perftitle_title` rows (copies on other posts included) into the autoloaded option.
	 *
	 * @return int The count.
	 */
	public static function recount(): int {
		global $wpdb;
		$count  = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", self::META_KEY )
		);
		$stored = get_option( self::APPLIED_OPTION, false );
		if ( false === $stored || (int) $stored !== $count ) {
			update_option( self::APPLIED_OPTION, $count, true );
		}
		return $count;
	}
}

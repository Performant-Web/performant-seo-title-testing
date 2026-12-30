<?php
/**
 * The applied title: the one code that writes or deletes the post and term meta `_perftitle_title` (SPEC §8 F2, F6, F7, F12, §9).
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
	 * Write the applied title of a term archive, or with null remove it. Then recount and clear the term's cache.
	 *
	 * @param int         $term_id Term ID.
	 * @param string|null $title   The title, or null to remove it.
	 */
	public static function set_term( int $term_id, ?string $title ): void {
		if ( $term_id < 1 ) {
			return;
		}
		if ( null === $title ) {
			delete_term_meta( $term_id, self::META_KEY );
		} else {
			$value = array(
				'term_id' => $term_id,
				'title'   => $title,
			);
			update_term_meta( $term_id, self::META_KEY, wp_slash( $value ) );
		}
		self::recount();
		clean_term_cache( $term_id );
	}

	/**
	 * Log one title change (F7); apply and restore also tell other code through an action.
	 *
	 * @param int    $test_id Test ID.
	 * @param int    $post_id     Post ID, or the term ID for a term.
	 * @param string $action      applied, restored, kept or stopped.
	 * @param string $before      Title before.
	 * @param string $after       Title after.
	 * @param string $reason      Stop reason, for a stop.
	 * @param string $object_type post or term.
	 */
	public static function log( int $test_id, int $post_id, string $action, string $before, string $after, string $reason = '', string $object_type = 'post' ): void {
		$data = array(
			'test_id' => $test_id,
			'post_id' => $post_id,
			'action'  => $action,
			'before'  => $before,
			'after'   => $after,
			'reason'  => $reason,
		);
		if ( 'term' === $object_type ) {
			$data['object_type'] = 'term';
		}
		Events::record( 'title_change', $data );
		// The action's first argument is documented as a post ID, so a term change does not fire it (SPEC §9).
		if ( 'post' === $object_type && in_array( $action, array( 'applied', 'restored' ), true ) ) {
			do_action( 'perftitle_title_changed', $post_id, $before, $after, $action );
		}
	}

	/**
	 * Count the `_perftitle_title` rows of posts and terms (copies included) into the autoloaded option.
	 * Runs on apply, restore, activation and catch-up; never on a page load.
	 *
	 * @return int The count.
	 */
	public static function recount(): int {
		global $wpdb;
		$count  = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", self::META_KEY )
		);
		$count += (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->termmeta} WHERE meta_key = %s", self::META_KEY )
		);
		$stored = get_option( self::APPLIED_OPTION, false );
		if ( false === $stored || (int) $stored !== $count ) {
			update_option( self::APPLIED_OPTION, $count, true );
		}
		return $count;
	}
}

<?php
/**
 * The applied title and description: the one code that writes or deletes the post and term meta `_perftitle_title`
 * and the post meta `_perftitle_description` (SPEC §8 F2, F6, F7, F12, F13, §9).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Title;

use Performant\SeoTitleTesting\Core\Events;

/**
 * Touches only `_perftitle_title`, `_perftitle_description` and `perftitle_applied`; never another plugin's data (Must never 5).
 */
final class Store {

	public const META_KEY        = '_perftitle_title';
	public const DESCRIPTION_KEY = '_perftitle_description';
	public const APPLIED_OPTION  = 'perftitle_applied';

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
	 * Write the applied meta description of a post, or with null remove it. Then recount and clear the post's cache.
	 *
	 * @param int         $post_id Post ID.
	 * @param string|null $text    The description, or null to remove it.
	 */
	public static function set_description( int $post_id, ?string $text ): void {
		if ( $post_id < 1 ) {
			return;
		}
		if ( null === $text ) {
			delete_post_meta( $post_id, self::DESCRIPTION_KEY );
		} else {
			$value = array(
				'post_id'     => $post_id,
				'description' => $text,
			);
			update_post_meta( $post_id, self::DESCRIPTION_KEY, wp_slash( $value ) );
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
	 * Log one title or description change (F7, F13); a title's apply and restore also tell other code through an action.
	 *
	 * @param int    $test_id Test ID.
	 * @param int    $post_id     Post ID, or the term ID for a term.
	 * @param string $action      applied, restored, kept or stopped.
	 * @param string $before      Title before.
	 * @param string $after       Title after.
	 * @param string $reason      Stop reason, for a stop.
	 * @param string $object_type post or term.
	 * @param string $kind        title or description.
	 */
	public static function log( int $test_id, int $post_id, string $action, string $before, string $after, string $reason = '', string $object_type = 'post', string $kind = 'title' ): void {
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
		if ( 'description' === $kind ) {
			$data['kind'] = 'description';
		}
		Events::record( 'title_change', $data );
		// The action is documented as a post's title change, so a term or a description does not fire it (SPEC §9).
		if ( 'post' === $object_type && 'title' === $kind && in_array( $action, array( 'applied', 'restored' ), true ) ) {
			do_action( 'perftitle_title_changed', $post_id, $before, $after, $action );
		}
	}

	/**
	 * Count the `_perftitle_title` rows of posts and terms and the `_perftitle_description` rows of posts
	 * (copies included) into the autoloaded option, so F3's "no filter while 0" covers descriptions too.
	 * Runs on apply, restore, activation and catch-up; never on a page load.
	 *
	 * @return int The count.
	 */
	public static function recount(): int {
		global $wpdb;
		$count  = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key IN ( %s, %s )", self::META_KEY, self::DESCRIPTION_KEY )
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

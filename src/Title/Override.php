<?php
/**
 * The title on the page: the one front-end callback on the three title filters (SPEC §8 F3, §9).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Title;

/**
 * Returns the applied title on the queried post and its input everywhere else. Reads nothing about who is
 * asking (Must never 6), and adds no filter when no title is applied, so a page costs no extra query.
 */
final class Override {

	private const PRIORITY = 999;

	/**
	 * Add the callbacks on a front-end request when at least one title is applied.
	 */
	public static function register(): void {
		// No REST check here: this runs on plugins_loaded, before WordPress knows a request is REST (REST_REQUEST is
		// set in parse_request). A REST response prints no <title> and is never is_singular(), so the callback
		// returns its input unchanged there, at +0 queries.
		if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		if ( (int) get_option( Store::APPLIED_OPTION ) < 1 ) {
			return;
		}
		add_filter( 'pre_get_document_title', array( self::class, 'escaped' ), self::PRIORITY );
		// Checked in the source of Yoast SEO 29.1 and Rank Math 1.0.285 (SPEC §15.2): both escape after
		// their own filter, so these two take plain text.
		add_filter( 'wpseo_title', array( self::class, 'plain' ), self::PRIORITY );
		add_filter( 'rank_math/frontend/title', array( self::class, 'plain' ), self::PRIORITY );
	}

	/**
	 * Callback for `pre_get_document_title`: WordPress prints a short-circuited title as it is.
	 *
	 * @param mixed $title The title so far.
	 * @return mixed
	 */
	public static function escaped( $title ) {
		$applied = self::queried_title();
		return '' === $applied ? $title : esc_html( $applied );
	}

	/**
	 * Callback for `wpseo_title` and `rank_math/frontend/title`: the plugin escapes it afterwards.
	 *
	 * @param mixed $title The title so far.
	 * @return mixed
	 */
	public static function plain( $title ) {
		$applied = self::queried_title();
		return '' === $applied ? $title : $applied;
	}

	/**
	 * The applied title of a post, or '' when it has none. A value copied from another post is ignored (F3).
	 *
	 * @param int $post_id Post ID.
	 */
	public static function applied_title( int $post_id ): string {
		if ( $post_id < 1 ) {
			return '';
		}
		$value = get_post_meta( $post_id, Store::META_KEY, true );
		if ( ! is_array( $value ) || (int) ( $value['post_id'] ?? 0 ) !== $post_id ) {
			return '';
		}
		$title = $value['title'] ?? '';
		return is_string( $title ) ? $title : '';
	}

	/**
	 * The applied title of the queried post, only on a singular page.
	 */
	private static function queried_title(): string {
		return is_singular() ? self::applied_title( (int) get_queried_object_id() ) : '';
	}
}

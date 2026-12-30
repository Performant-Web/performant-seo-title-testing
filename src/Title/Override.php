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
		// No REST guard on purpose: this runs on `plugins_loaded`, before WordPress defines REST_REQUEST, and a
		// REST response prints no <title> and never has is_singular() true, so the callback returns its input.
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
	 * The applied title of the queried post, on a singular page, on page 1 of the posts page (SPEC §8 F9) and on page 1 of a term archive (F12).
	 */
	private static function queried_title(): string {
		if ( is_singular() || self::is_posts_page() ) {
			return self::applied_title( (int) get_queried_object_id() );
		}
		if ( ( is_category() || is_tag() || is_tax() ) && ! is_paged() ) {
			return self::applied_term_title( (int) get_queried_object_id() );
		}
		return '';
	}

	/**
	 * The applied title of a term, or '' when it has none. A value copied from another term is ignored (F12).
	 *
	 * @param int $term_id Term ID.
	 */
	public static function applied_term_title( int $term_id ): string {
		if ( $term_id < 1 ) {
			return '';
		}
		$value = get_term_meta( $term_id, Store::META_KEY, true );
		if ( ! is_array( $value ) || (int) ( $value['term_id'] ?? 0 ) !== $term_id ) {
			return '';
		}
		$title = $value['title'] ?? '';
		return is_string( $title ) ? $title : '';
	}

	/**
	 * Page 1 of the posts page only: page 2 and later are other addresses in Search Console (F9). The options are
	 * autoloaded, so this costs no query.
	 */
	private static function is_posts_page(): bool {
		$posts_page = (int) get_option( 'page_for_posts' );
		return is_home()
			&& ! is_paged()
			&& 'page' === get_option( 'show_on_front' )
			&& $posts_page > 0
			&& (int) get_queried_object_id() === $posts_page;
	}
}

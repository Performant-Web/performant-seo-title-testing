<?php
/**
 * The title on the page (SPEC §8 F3; Must never 6).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Title;

use Performant\SeoTitleTesting\Title\Override;
use Performant\SeoTitleTesting\Title\Store;
use WP_UnitTestCase;

/**
 * Covers Title\Override.
 */
class OverrideTest extends WP_UnitTestCase {

	private const FILTERS = array( 'pre_get_document_title', 'wpseo_title', 'rank_math/frontend/title', 'wpseo_metadesc', 'rank_math/frontend/description' );

	public function set_up() {
		parent::set_up();
		delete_option( 'perftitle_applied' );
		$this->remove_ours();
	}

	public function tear_down() {
		$this->remove_ours();
		unset( $_SERVER['HTTP_USER_AGENT'] );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	private function remove_ours(): void {
		foreach ( self::FILTERS as $filter ) {
			remove_filter( $filter, array( Override::class, 'escaped' ), 999 );
			remove_filter( $filter, array( Override::class, 'plain' ), 999 );
			remove_filter( $filter, array( Override::class, 'description' ), 999 );
		}
	}

	private function post_with_description( string $text = 'New text' ): int {
		update_option( 'perftitle_applied', 1 );
		$id = self::factory()->post->create();
		Store::set_description( $id, $text );
		Override::register();
		return $id;
	}

	private function assert_description_applies(): void {
		$id    = $this->post_with_description();
		$other = self::factory()->post->create();
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- invokes the SEO plugins' own filters (SPEC §15.2).
		$this->go_to( get_permalink( $id ) );
		$_SERVER['HTTP_USER_AGENT'] = 'Googlebot';
		$before                     = get_num_queries();
		$this->assertSame( 'New text', apply_filters( 'wpseo_metadesc', 'Old text', null ) );
		$this->assertSame( 'New text', apply_filters( 'rank_math/frontend/description', 'Old text' ) );
		$this->assertSame( $before, get_num_queries() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 'New text', apply_filters( 'wpseo_metadesc', 'Old text', null ) );

		$this->go_to( get_permalink( $other ) );
		$this->assertSame( 'Old text', apply_filters( 'wpseo_metadesc', 'Old text', null ) );
		$this->assertSame( 'Old text', apply_filters( 'rank_math/frontend/description', 'Old text' ) );
		$cat = self::factory()->category->create();
		$this->go_to( get_category_link( $cat ) );
		$this->assertSame( 'Old text', apply_filters( 'wpseo_metadesc', 'Old text', null ) );
		// phpcs:enable
	}

	/**
	 * Runs apart so the constant stays defined for this test only.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_the_description_applies_with_yoast() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- simulates the SEO plugin.
		define( 'WPSEO_VERSION', '29.1' );
		$this->assertTrue( Override::description_supported() );
		$this->assert_description_applies();
	}

	/**
	 * Runs apart so the constant stays defined for this test only.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_the_description_applies_with_rank_math() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- simulates the SEO plugin.
		define( 'RANK_MATH_VERSION', '1.0.285' );
		$this->assert_description_applies();
	}

	public function test_without_an_seo_plugin_no_description_callback_is_added() {
		// Fails loudly if another test in this process defines an SEO constant, rather than passing for the wrong reason.
		$this->assertTrue( ! defined( 'WPSEO_VERSION' ) && ! defined( 'RANK_MATH_VERSION' ) );
		$id = $this->post_with_description();
		$this->assertFalse( Override::description_supported() );
		$this->assertFalse( has_filter( 'wpseo_metadesc', array( Override::class, 'description' ) ) );
		$this->assertFalse( has_filter( 'rank_math/frontend/description', array( Override::class, 'description' ) ) );
		$this->go_to( get_permalink( $id ) );
		$this->assertStringNotContainsString( 'New text', wp_get_document_title() );
	}

	/**
	 * Runs apart so the constant stays defined for this test only.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_no_description_callback_when_nothing_is_applied() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- simulates the SEO plugin.
		define( 'WPSEO_VERSION', '29.1' );
		update_option( 'perftitle_applied', 0 );
		Override::register();
		$this->assertFalse( has_filter( 'wpseo_metadesc', array( Override::class, 'description' ) ) );
	}

	public function test_a_copied_description_with_another_post_id_is_ignored() {
		$id     = $this->post_with_description();
		$copied = array(
			'post_id'     => $id + 99,
			'description' => 'Copied',
		);
		update_post_meta( $id, Store::DESCRIPTION_KEY, $copied );
		$this->assertSame( '', Override::applied_description( $id ) );
	}

	private function has_ours( string $filter ): bool {
		return false !== has_filter( $filter, array( Override::class, 'escaped' ) )
			|| false !== has_filter( $filter, array( Override::class, 'plain' ) );
	}

	public function test_no_filter_is_added_when_nothing_is_applied() {
		update_option( 'perftitle_applied', 0 );
		Override::register();
		foreach ( self::FILTERS as $filter ) {
			$this->assertFalse( $this->has_ours( $filter ), $filter );
		}
	}

	public function test_each_filter_gets_the_callback_at_999_on_the_front_end() {
		update_option( 'perftitle_applied', 1 );
		Override::register();
		$this->assertSame( 999, has_filter( 'pre_get_document_title', array( Override::class, 'escaped' ) ) );
		$this->assertSame( 999, has_filter( 'wpseo_title', array( Override::class, 'plain' ) ) );
		$this->assertSame( 999, has_filter( 'rank_math/frontend/title', array( Override::class, 'plain' ) ) );
	}

	public function test_no_filter_is_added_in_admin() {
		update_option( 'perftitle_applied', 1 );
		set_current_screen( 'dashboard' );
		Override::register();
		foreach ( self::FILTERS as $filter ) {
			$this->assertFalse( $this->has_ours( $filter ), $filter );
		}
	}

	public function test_the_applied_title_shows_on_its_post_only() {
		$a = self::factory()->post->create();
		$b = self::factory()->post->create();
		Store::set( $a, 'Applied A' );

		$this->go_to( get_permalink( $a ) );
		$this->assertSame( 'Applied A', Override::escaped( 'Original' ) );
		$this->assertSame( 'Applied A', Override::plain( 'Original' ) );

		$this->go_to( get_permalink( $b ) );
		$this->assertSame( 'Original', Override::escaped( 'Original' ) );

		$this->go_to( home_url( '/' ) );
		$this->assertSame( 'Original', Override::escaped( 'Original' ) );

		$this->go_to( get_term_link( 1, 'category' ) );
		$this->assertSame( 'Original', Override::escaped( 'Original' ) );
	}

	public function test_a_copied_meta_with_another_post_id_is_ignored() {
		$a = self::factory()->post->create();
		$b = self::factory()->post->create();
		Store::set( $a, 'Applied A' );
		$copy = array(
			'post_id' => $a,
			'title'   => 'Applied A',
		);
		update_post_meta( $b, '_perftitle_title', wp_slash( $copy ) );

		$this->go_to( get_permalink( $b ) );
		$this->assertSame( 'Original', Override::escaped( 'Original' ) );
		$this->assertSame( '', Override::applied_title( $b ) );
		$this->assertSame( 'Applied A', Override::applied_title( $a ) );
	}

	public function test_the_document_title_is_escaped_and_the_plain_filters_are_not() {
		$a = self::factory()->post->create();
		Store::set( $a, 'Fish & Chips "today"' );
		$this->go_to( get_permalink( $a ) );

		$this->assertSame( 'Fish &amp; Chips &quot;today&quot;', Override::escaped( '' ) );
		$this->assertSame( 'Fish & Chips "today"', Override::plain( '' ) );
	}

	public function test_who_asks_changes_nothing() {
		$a = self::factory()->post->create();
		Store::set( $a, 'Applied A' );
		$this->go_to( get_permalink( $a ) );

		$_SERVER['HTTP_USER_AGENT'] = 'Googlebot';
		$bot                        = Override::escaped( 'Original' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 'Applied A', $bot );
		$this->assertSame( 'Applied A', Override::escaped( 'Original' ) );
	}

	/**
	 * A static front page and a posts page "Blog" with a title applied there (SPEC §8 F9).
	 *
	 * @param string $title The applied title of the posts page.
	 */
	private function posts_page_with_title( string $title = 'Blog Title' ): int {
		update_option( 'show_on_front', 'page' );
		$front = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Home',
			)
		);
		$blog  = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Blog',
			)
		);
		update_option( 'page_on_front', $front );
		update_option( 'page_for_posts', $blog );
		Store::set( $blog, $title );
		return $blog;
	}

	public function test_the_posts_page_shows_its_applied_title_on_page_one() {
		update_option( 'perftitle_applied', 1 );
		self::factory()->post->create_many( 12 );
		$blog = $this->posts_page_with_title();

		$this->go_to( get_permalink( $blog ) );
		$this->assertTrue( is_home() );
		$this->assertFalse( is_paged() );
		$this->assertSame( 'Blog Title', Override::escaped( 'Original' ) );
		$this->assertSame( 'Blog Title', Override::plain( 'Original' ) );
	}

	public function test_page_two_of_the_posts_page_keeps_its_own_title() {
		update_option( 'perftitle_applied', 1 );
		self::factory()->post->create_many( 12 );
		$this->set_permalink_structure( '/%postname%/' );
		$blog = $this->posts_page_with_title();

		$this->go_to( get_permalink( $blog ) . 'page/2/' );
		$this->assertTrue( is_paged() );
		$this->assertSame( 'Original', Override::escaped( 'Original' ) );
		$this->assertSame( 'Original', Override::plain( 'Original' ) );
	}

	public function test_the_front_page_a_post_and_the_feed_keep_their_titles() {
		update_option( 'perftitle_applied', 1 );
		$blog = $this->posts_page_with_title();
		$post = self::factory()->post->create();

		$this->go_to( home_url( '/' ) );
		$this->assertSame( 'Original', Override::escaped( 'Original' ) );

		$this->go_to( get_permalink( $post ) );
		$this->assertSame( 'Original', Override::escaped( 'Original' ) );

		Override::register();
		$this->go_to( get_feed_link() );
		$this->assertSame( 'Original', Override::plain( 'Original' ) );
		$this->assertNotSame( 'Blog Title', Override::plain( 'Original' ) );
		$this->assertStringNotContainsString( 'Blog Title', get_wp_title_rss() );
		$this->assertSame( 'Blog Title', Override::applied_title( $blog ) );
	}

	public function test_the_seo_plugin_filters_show_the_title_on_page_one_only() {
		update_option( 'perftitle_applied', 1 );
		self::factory()->post->create_many( 12 );
		$this->set_permalink_structure( '/%postname%/' );
		$blog = $this->posts_page_with_title();
		Override::register();

		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- invokes the SEO plugins' own filters (SPEC §15.2).
		$this->go_to( get_permalink( $blog ) );
		$this->assertSame( 'Blog Title', apply_filters( 'wpseo_title', 'Original' ) );
		$this->assertSame( 'Blog Title', apply_filters( 'rank_math/frontend/title', 'Original' ) );

		$this->go_to( get_permalink( $blog ) . 'page/2/' );
		$this->assertSame( 'Original', apply_filters( 'wpseo_title', 'Original' ) );
		$this->assertSame( 'Original', apply_filters( 'rank_math/frontend/title', 'Original' ) );
		// phpcs:enable
	}

	public function test_a_post_costs_no_query_of_ours_while_only_the_posts_page_has_a_title() {
		update_option( 'perftitle_applied', 1 );
		$this->posts_page_with_title();
		$post = self::factory()->post->create();
		Override::register();
		global $wpdb;

		$this->go_to( get_permalink( $post ) );
		$before = $wpdb->num_queries;
		wp_get_document_title();
		$with_ours = $wpdb->num_queries - $before;

		remove_filter( 'pre_get_document_title', array( Override::class, 'escaped' ), 999 );
		$this->go_to( get_permalink( $post ) );
		$before = $wpdb->num_queries;
		wp_get_document_title();
		$without_ours = $wpdb->num_queries - $before;

		$this->assertSame( $without_ours, $with_ours );
	}

	public function test_a_category_archive_keeps_its_title() {
		update_option( 'perftitle_applied', 1 );
		$this->posts_page_with_title();
		Override::register();

		$this->go_to( get_category_link( 1 ) );
		$this->assertSame( 'Original', Override::escaped( 'Original' ) );
	}

	public function test_the_posts_page_as_front_page_uses_the_singular_path() {
		update_option( 'perftitle_applied', 1 );
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $page );
		update_option( 'page_for_posts', $page );
		Store::set( $page, 'Same Title' );

		$this->go_to( home_url( '/?page_id=' . $page ) );
		$this->assertSame( 'Same Title', Override::escaped( 'Original' ) );
	}

	public function test_the_posts_page_costs_at_most_one_query_of_ours() {
		update_option( 'perftitle_applied', 1 );
		$blog = $this->posts_page_with_title();
		Override::register();

		$this->go_to( get_permalink( $blog ) );
		// The worst case: the posts page's meta is not in the cache yet (SPEC §15.7).
		wp_cache_delete( $blog, 'post_meta' );
		global $wpdb;
		$before = $wpdb->num_queries;
		$this->assertSame( 'Blog Title', wp_get_document_title() );
		$this->assertLessThanOrEqual( 1, $wpdb->num_queries - $before );
	}

	public function test_the_posts_page_meta_priming_is_measured() {
		$blog = $this->posts_page_with_title();
		$this->go_to( get_permalink( $blog ) );
		// Store::set() evicted the posts page's meta before go_to(), so only the main query could have primed it.
		$this->assertFalse( wp_cache_get( $blog, 'post_meta' ) );
		global $wpdb;
		$before = $wpdb->num_queries;
		get_post_meta( $blog, Store::META_KEY, true );
		// Recorded in SPEC §15.7: the main query does not prime the posts page's meta, so reading it costs one query.
		$this->assertSame( 1, $wpdb->num_queries - $before );
	}

	/**
	 * The posts page with a description applied, as posts_page_with_title() does for a title (SPEC §8 F13).
	 *
	 * @param string $text The applied description of the posts page.
	 */
	private function posts_page_with_description( string $text = 'Blog description' ): int {
		update_option( 'perftitle_applied', 1 );
		$blog = $this->posts_page_with_title();
		Store::set_description( $blog, $text );
		Override::register();
		return $blog;
	}

	/**
	 * Runs apart so the constant stays defined for this test only.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_page_one_of_the_posts_page_applies_its_description() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- simulates the SEO plugin.
		define( 'WPSEO_VERSION', '29.1' );
		self::factory()->post->create_many( 12 );
		$blog = $this->posts_page_with_description();

		$this->go_to( get_permalink( $blog ) );
		$this->assertTrue( is_home() );
		$this->assertFalse( is_paged() );
		$this->assertSame( 'Blog description', Override::description( 'Original' ) );
	}

	/**
	 * Runs apart so the constant stays defined for this test only.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_page_two_of_the_posts_page_keeps_its_description() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- simulates the SEO plugin.
		define( 'WPSEO_VERSION', '29.1' );
		self::factory()->post->create_many( 12 );
		$this->set_permalink_structure( '/%postname%/' );
		$blog = $this->posts_page_with_description();

		$this->go_to( get_permalink( $blog ) . 'page/2/' );
		$this->assertTrue( is_paged() );
		$this->assertSame( 'Original', Override::description( 'Original' ) );
	}
}

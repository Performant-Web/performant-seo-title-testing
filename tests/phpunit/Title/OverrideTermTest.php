<?php
/**
 * The applied title on page 1 of a term archive (SPEC §8 F12, §15.10).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Title;

use Performant\SeoTitleTesting\Title\Override;
use Performant\SeoTitleTesting\Title\Store;
use WP_UnitTestCase;

/**
 * Covers Title\Override on term archives.
 */
class OverrideTermTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( 'perftitle_applied' );
		$this->remove_ours();
		// set_permalink_structure() re-inits the rewrite object and drops the taxonomies' permastructs, so add them back.
		$this->set_permalink_structure( '/%postname%/' );
		create_initial_taxonomies();
		register_taxonomy( 'perftitle_genre', 'post', array( 'public' => true ) );
		flush_rewrite_rules();
	}

	public function tear_down() {
		$this->remove_ours();
		unregister_taxonomy( 'perftitle_genre' );
		parent::tear_down();
	}

	private function remove_ours(): void {
		foreach ( array( 'pre_get_document_title', 'wpseo_title', 'rank_math/frontend/title' ) as $filter ) {
			remove_filter( $filter, array( Override::class, 'escaped' ), 999 );
			remove_filter( $filter, array( Override::class, 'plain' ), 999 );
		}
	}

	private function term( string $taxonomy, string $name ): int {
		return self::factory()->term->create(
			array(
				'taxonomy' => $taxonomy,
				'name'     => $name,
			)
		);
	}

	private function apply( int $term_id, string $title, ?int $recorded = null ): void {
		update_term_meta(
			$term_id,
			Store::META_KEY,
			array(
				'term_id' => $recorded ?? $term_id,
				'title'   => $title,
			)
		);
		update_option( 'perftitle_applied', 1 );
		Override::register();
	}

	/**
	 * Data provider: the three kinds of archive.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function taxonomies(): array {
		return array(
			'category' => array( 'category' ),
			'tag'      => array( 'post_tag' ),
			'custom'   => array( 'perftitle_genre' ),
		);
	}

	/**
	 * Page 1 shows the applied title, through all three filters.
	 *
	 * @dataProvider taxonomies
	 * @param string $taxonomy Taxonomy.
	 */
	public function test_page_one_shows_the_applied_title( string $taxonomy ) {
		$term = $this->term( $taxonomy, 'Shoes' );
		$this->apply( $term, 'Shoes for Every Day' );

		$this->go_to( get_term_link( $term, $taxonomy ) );
		$this->assertSame( 'Shoes for Every Day', wp_get_document_title() );
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- invokes the SEO plugins' own filters (SPEC §15.2).
		$this->assertSame( 'Shoes for Every Day', apply_filters( 'wpseo_title', 'Original' ) );
		$this->assertSame( 'Shoes for Every Day', apply_filters( 'rank_math/frontend/title', 'Original' ) );
		// phpcs:enable
	}

	public function test_page_two_the_front_page_a_post_another_archive_and_the_feed_keep_their_titles() {
		$shoes = $this->term( 'category', 'Shoes' );
		$hats  = $this->term( 'category', 'Hats' );
		$post  = self::factory()->post->create();
		wp_set_post_categories( $post, array( $shoes ) );
		wp_set_post_categories( self::factory()->post->create(), array( $shoes ) );
		$this->apply( $shoes, 'Shoes for Every Day' );

		update_option( 'posts_per_page', 1 );
		$this->go_to( get_term_link( $shoes, 'category' ) . 'page/2/' );
		$this->assertTrue( is_paged() );
		$this->assertSame( 'Shoes &#8211; Page 2 &#8211; Test Blog', wp_get_document_title() );

		foreach ( array( home_url( '/' ), get_permalink( $post ), get_term_link( $hats, 'category' ) ) as $url ) {
			$this->go_to( $url );
			$this->assertStringNotContainsString( 'Shoes for Every Day', wp_get_document_title(), $url );
		}
		$this->go_to( get_feed_link() );
		$this->assertStringNotContainsString( 'Shoes for Every Day', get_wp_title_rss() );
	}

	public function test_a_meta_naming_another_term_is_ignored() {
		$shoes = $this->term( 'category', 'Shoes' );
		$hats  = $this->term( 'category', 'Hats' );
		$this->apply( $shoes, 'Copied', $hats );

		$this->go_to( get_term_link( $shoes, 'category' ) );
		$this->assertStringNotContainsString( 'Copied', wp_get_document_title() );
	}

	public function test_the_archive_costs_at_most_one_query_and_other_pages_none() {
		global $wpdb;
		$shoes = $this->term( 'category', 'Shoes' );
		$post  = self::factory()->post->create();
		$this->apply( $shoes, 'Shoes for Every Day' );

		$this->go_to( get_term_link( $shoes, 'category' ) );
		wp_cache_delete( $shoes, 'term_meta' );
		$before = $wpdb->num_queries;
		$this->assertSame( 'Shoes for Every Day', wp_get_document_title() );
		$this->assertLessThanOrEqual( 1, $wpdb->num_queries - $before );

		$this->go_to( get_permalink( $post ) );
		$with_ours = $this->title_queries();
		$this->remove_ours();
		$this->go_to( get_permalink( $post ) );
		$this->assertSame( $this->title_queries(), $with_ours );
	}

	public function test_nothing_applied_adds_no_callback_and_no_query() {
		global $wpdb;
		$shoes = $this->term( 'category', 'Shoes' );
		update_term_meta( $shoes, Store::META_KEY, $this->meta( $shoes, 'X' ) );
		update_option( 'perftitle_applied', 0 );
		Override::register();

		$this->assertFalse( has_filter( 'pre_get_document_title', array( Override::class, 'escaped' ) ) );
		$this->go_to( get_term_link( $shoes, 'category' ) );
		$this->assertSame( 0, $this->title_queries() );
	}

	/**
	 * §15.10 (a): whether the queried term's meta is already cached when the callback runs.
	 *
	 * @dataProvider taxonomies
	 * @param string $taxonomy Taxonomy.
	 */
	public function test_term_meta_priming_is_measured( string $taxonomy ) {
		global $wpdb;
		$term = $this->term( $taxonomy, 'Shoes' );
		update_term_meta( $term, Store::META_KEY, $this->meta( $term, 'T' ) );
		wp_cache_delete( $term, 'term_meta' );
		$this->go_to( get_term_link( $term, $taxonomy ) );
		$primed = false !== wp_cache_get( $term, 'term_meta' );
		$before = $wpdb->num_queries;
		get_term_meta( $term, Store::META_KEY, true );
		// Recorded in SPEC §15.10: the number is the one asserted below.
		$this->assertFalse( $primed, $taxonomy );
		$this->assertSame( 1, $wpdb->num_queries - $before, $taxonomy );
	}

	public function test_a_nested_category_path_and_plain_addresses_resolve_to_the_term() {
		$parent = $this->term( 'category', 'Footwear' );
		$child  = self::factory()->term->create(
			array(
				'taxonomy' => 'category',
				'name'     => 'Boots',
				'parent'   => $parent,
			)
		);
		$tag    = $this->term( 'post_tag', 'Sale' );
		$this->apply( $child, 'Boots for Winter' );
		$this->apply( $tag, 'Sale Items' );

		$this->go_to( home_url( '/category/footwear/boots/' ) );
		$this->assertSame( $child, get_queried_object_id() );
		$this->assertSame( 'Boots for Winter', wp_get_document_title() );

		$this->set_permalink_structure( '' );
		$this->go_to( home_url( '/?cat=' . $child ) );
		$this->assertSame( 'Boots for Winter', wp_get_document_title() );
		$this->go_to( home_url( '/?tag=sale' ) );
		$this->assertSame( 'Sale Items', wp_get_document_title() );
	}

	private function meta( int $term_id, string $title ): array {
		return array(
			'term_id' => $term_id,
			'title'   => $title,
		);
	}

	private function title_queries(): int {
		global $wpdb;
		$before = $wpdb->num_queries;
		wp_get_document_title();
		return $wpdb->num_queries - $before;
	}
}

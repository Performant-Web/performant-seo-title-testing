<?php
/**
 * The applied title: write, remove, recount, cache, log (SPEC §8 F6, F7; Must never 5).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Title;

use Performant\SeoTitleTesting\Core\Events;
use Performant\SeoTitleTesting\Title\Store;
use WP_UnitTestCase;

/**
 * Covers Title\Store.
 */
class StoreTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( 'perftitle_events' );
		delete_option( 'perftitle_applied' );
	}

	public function test_set_writes_the_two_key_array_recounts_and_clears_the_cache() {
		$id = self::factory()->post->create();
		get_post( $id );
		$this->assertNotFalse( wp_cache_get( $id, 'posts' ) );

		Store::set( $id, 'New Title' );

		$this->assertSame(
			array(
				'post_id' => $id,
				'title'   => 'New Title',
			),
			get_post_meta( $id, '_perftitle_title', true )
		);
		$this->assertSame( 1, (int) get_option( 'perftitle_applied' ) );
		$this->assertFalse( wp_cache_get( $id, 'posts' ) );

		global $wpdb;
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", 'perftitle_applied' ) ); // phpcs:ignore WordPress.DB
		$this->assertContains( $autoload, array( 'yes', 'on', 'auto', 'auto-on' ) );
	}

	public function test_a_title_with_a_backslash_is_stored_as_given() {
		$id = self::factory()->post->create();
		Store::set( $id, 'A \\ B "q"' );
		$this->assertSame( 'A \\ B "q"', get_post_meta( $id, '_perftitle_title', true )['title'] );
	}

	public function test_null_deletes_the_meta_and_the_count_is_zero() {
		$id = self::factory()->post->create();
		Store::set( $id, 'New Title' );
		Store::set( $id, null );

		$this->assertSame( '', get_post_meta( $id, '_perftitle_title', true ) );
		$this->assertSame( 0, (int) get_option( 'perftitle_applied' ) );
	}

	public function test_a_copy_on_another_post_counts() {
		$one = self::factory()->post->create();
		$two = self::factory()->post->create();
		Store::set( $one, 'New Title' );
		add_post_meta(
			$two,
			'_perftitle_title',
			array(
				'post_id' => $one,
				'title'   => 'New Title',
			)
		);

		$this->assertSame( 2, Store::recount() );
		$this->assertSame( 2, (int) get_option( 'perftitle_applied' ) );
	}

	public function test_log_records_one_entry_with_six_keys_and_fires_the_action_for_applied_and_restored() {
		$fired = array();
		add_action(
			'perftitle_title_changed',
			static function ( $post_id, $before, $after, $action ) use ( &$fired ) {
				$fired[] = array( $post_id, $before, $after, $action );
			},
			10,
			4
		);

		Store::log( 3, 42, 'applied', 'Old', 'New' );
		Store::log( 3, 42, 'restored', 'New', 'Old' );
		Store::log( 3, 42, 'kept', 'New', 'New' );
		Store::log( 3, 42, 'stopped', 'New', 'New', 'deactivated' );

		$this->assertSame( array( array( 42, 'Old', 'New', 'applied' ), array( 42, 'New', 'Old', 'restored' ) ), $fired );
		$this->assertSame( 4, Events::count( 'title_change' ) );
		$entry = Events::last( 1 )[0];
		$this->assertSame( array( 'test_id', 'post_id', 'action', 'before', 'after', 'reason' ), array_keys( $entry['data'] ) );
		$this->assertSame( 'deactivated', $entry['data']['reason'] );
	}

	public function test_set_term_writes_the_term_meta_and_counts_with_post_meta() {
		$term = self::factory()->term->create();
		$post = self::factory()->post->create();
		Store::set( $post, 'Post Title' );

		Store::set_term( $term, 'Shoes for Every Day \\ "q"' );

		$this->assertSame(
			array(
				'term_id' => $term,
				'title'   => 'Shoes for Every Day \\ "q"',
			),
			get_term_meta( $term, '_perftitle_title', true )
		);
		$this->assertSame( 2, (int) get_option( 'perftitle_applied' ) );

		Store::set_term( $term, null );
		$this->assertSame( '', get_term_meta( $term, '_perftitle_title', true ) );
		$this->assertSame( 1, (int) get_option( 'perftitle_applied' ) );
	}

	public function test_log_for_a_term_records_object_type_and_fires_no_action() {
		$fired = 0;
		add_action(
			'perftitle_title_changed',
			static function () use ( &$fired ) {
				++$fired;
			}
		);

		Store::log( 5, 77, 'applied', 'Old', 'New', '', 'term' );
		Store::log( 5, 77, 'restored', 'New', 'Old', '', 'term' );

		$this->assertSame( 0, $fired );
		$entry = Events::last( 1 )[0];
		$this->assertSame( 'term', $entry['data']['object_type'] );
		$this->assertSame( 77, $entry['data']['post_id'] );
	}

	public function test_set_description_writes_and_deletes_the_description_meta() {
		$id = self::factory()->post->create();
		get_post( $id );

		Store::set_description( $id, 'A \\ short "summary"' );

		$this->assertSame(
			array(
				'post_id'     => $id,
				'description' => 'A \\ short "summary"',
			),
			get_post_meta( $id, '_perftitle_description', true )
		);
		$this->assertSame( '', get_post_meta( $id, '_perftitle_title', true ) );
		$this->assertSame( 1, (int) get_option( 'perftitle_applied' ) );
		$this->assertFalse( wp_cache_get( $id, 'posts' ) );

		Store::set_description( $id, null );
		$this->assertSame( '', get_post_meta( $id, '_perftitle_description', true ) );
		$this->assertSame( 0, (int) get_option( 'perftitle_applied' ) );
	}

	public function test_the_count_covers_title_meta_description_meta_and_term_meta() {
		$one  = self::factory()->post->create();
		$two  = self::factory()->post->create();
		$term = self::factory()->term->create();

		Store::set( $one, 'Title' );
		Store::set_description( $two, 'Description' );
		Store::set_term( $term, 'Archive' );

		$this->assertSame( 3, (int) get_option( 'perftitle_applied' ) );
		$this->assertSame( 3, Store::recount() );
	}

	public function test_log_for_a_description_records_kind_and_fires_no_action() {
		$fired = 0;
		add_action(
			'perftitle_title_changed',
			static function () use ( &$fired ) {
				++$fired;
			}
		);

		Store::log( 6, 42, 'applied', 'Old text', 'New text', '', 'post', 'description' );
		Store::log( 6, 42, 'restored', 'New text', 'Old text', '', 'post', 'description' );

		$this->assertSame( 0, $fired );
		$entry = Events::last( 1 )[0];
		$this->assertSame( 'description', $entry['data']['kind'] );
		$this->assertArrayNotHasKey( 'object_type', $entry['data'] );

		Store::log( 6, 42, 'applied', 'Old', 'New' );
		$this->assertArrayNotHasKey( 'kind', Events::last( 1 )[0]['data'] );
		$this->assertSame( 1, $fired );
	}

	public function test_other_plugins_data_is_untouched() {
		global $wpdb;
		$id = self::factory()->post->create();
		foreach ( array( '_yoast_wpseo_title', '_yoast_wpseo_metadesc', 'rank_math_title', 'rank_math_description' ) as $key ) {
			add_post_meta( $id, $key, 'Their ' . $key );
		}
		update_option( 'wpseo_titles', array( 'title-post' => '%%title%%' ) );
		update_option( 'rank-math-options-titles', array( 'pt_post_title' => '%title%' ) );

		$snapshot = function () use ( $wpdb ) {
			$meta = $wpdb->get_results( "SELECT * FROM {$wpdb->postmeta} WHERE meta_key NOT LIKE '%perftitle\_%' ORDER BY meta_id", ARRAY_A ); // phpcs:ignore WordPress.DB
			$opts = $wpdb->get_results( "SELECT * FROM {$wpdb->options} WHERE option_name NOT LIKE '%perftitle\_%' AND option_name NOT LIKE '\_transient%' AND option_name NOT LIKE '\_site\_transient%' ORDER BY option_id", ARRAY_A ); // phpcs:ignore WordPress.DB
			return array( $meta, $opts );
		};
		$before   = $snapshot();
		Store::set( $id, 'New Title' );
		Store::set( $id, null );
		Store::set_description( $id, 'New description' );
		Store::set_description( $id, null );
		$this->assertSame( $before, $snapshot() );
	}
}

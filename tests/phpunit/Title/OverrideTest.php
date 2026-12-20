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

	private const FILTERS = array( 'pre_get_document_title', 'wpseo_title', 'rank_math/frontend/title' );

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
		}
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
}

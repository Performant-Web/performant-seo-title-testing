<?php
/**
 * The privacy-policy text (CORE C13, SPEC §13).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Core;

use Performant\SeoTitleTesting\Lifecycle;
use WP_Hook;
use WP_Privacy_Policy_Content;
use WP_UnitTestCase;

/**
 * Covers Privacy through Lifecycle::register().
 */
class PrivacyTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WP_Privacy_Policy_Content' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
		}
	}

	public function test_admin_init_registers_one_entry_naming_google_search_console(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'dashboard' );
		// Core's own admin_init callbacks check for updates over the network: set them aside, register ours.
		global $wp_filter;
		$saved = $wp_filter['admin_init'] ?? null;
		remove_all_actions( 'admin_init' );
		Lifecycle::register();
		do_action( 'admin_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's hook.
		$this->assertCount( 1, $wp_filter['admin_init']->callbacks[10] );
		remove_all_actions( 'admin_init' );
		if ( $saved ) {
			$wp_filter['admin_init'] = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Putting back what we set aside.
		}

		$entries = array_filter(
			WP_Privacy_Policy_Content::get_suggested_policy_text(),
			static fn ( array $entry ): bool => 'Performant SEO Title Testing' === $entry['plugin_name']
		);

		$this->assertCount( 1, $entries );
		$text = reset( $entries )['policy_text'];
		$this->assertStringContainsString( 'Google Search Console', $text );
		$this->assertStringContainsString( "Nothing is sent to the plugin's authors", $text );
	}

	public function test_front_end_registers_nothing(): void {
		global $wp_filter;
		$policy_before = $this->count_our_policy_entries();
		// Snapshot every hook, then set aside the hooks this test looks at, so the counts show only Lifecycle::register().
		$saved = array_map( static fn ( WP_Hook $hook ): WP_Hook => clone $hook, $wp_filter );
		remove_all_actions( 'admin_init' );
		remove_all_actions( 'wp_initialize_site' );
		remove_all_actions( 'wp_uninitialize_site' );
		$before = $this->callback_counts();

		Lifecycle::register();

		$after = $this->callback_counts();

		$wp_filter = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Putting back what we set aside.

		$grown = array();
		foreach ( $after as $name => $count ) {
			$delta = $count - ( $before[ $name ] ?? 0 );
			if ( 0 !== $delta ) {
				$grown[ $name ] = $delta;
			}
		}
		ksort( $grown );
		// Lifecycle's two network hooks, and one admin_init callback from Core\Privacy. No front-end hook grows.
		$this->assertSame(
			array(
				'admin_init'           => 1,
				'wp_initialize_site'   => 1,
				'wp_uninitialize_site' => 1,
			),
			$grown
		);
		// The text is offered only once admin_init runs, so registering adds no entry. An earlier test may have left one.
		$this->assertSame( $policy_before, $this->count_our_policy_entries() );
	}

	private function count_our_policy_entries(): int {
		return count(
			array_filter(
				WP_Privacy_Policy_Content::get_suggested_policy_text(),
				static fn ( array $entry ): bool => 'Performant SEO Title Testing' === $entry['plugin_name']
			)
		);
	}

	/**
	 * Callback count per hook name, across every hook in $wp_filter.
	 *
	 * @return array<string, int>
	 */
	private function callback_counts(): array {
		global $wp_filter;
		$counts = array();
		foreach ( $wp_filter as $name => $hook ) {
			$counts[ $name ] = array_sum( array_map( 'count', $hook->callbacks ) );
		}
		return $counts;
	}
}

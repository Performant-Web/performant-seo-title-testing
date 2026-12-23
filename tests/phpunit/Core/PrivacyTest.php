<?php
/**
 * The privacy-policy text (CORE C13, SPEC §13).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Core;

use Performant\SeoTitleTesting\Lifecycle;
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
}

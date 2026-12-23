<?php
/**
 * The privacy-policy text (CORE C13): offered in Settings → Privacy → Policy Guide.
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Core;

/**
 * Registers suggested policy text on admin requests only; nothing runs on the front end (SPEC §10).
 */
final class Privacy {

	/**
	 * Offer the text under a plugin name.
	 *
	 * The text is a callable, run on admin_init: a translated string built earlier would trigger
	 * WordPress's too-early translation notice.
	 *
	 * @param string   $name Plugin name shown in the Policy Guide.
	 * @param callable $html Returns the text as HTML.
	 */
	public static function register( string $name, callable $html ): void {
		add_action(
			'admin_init',
			static function () use ( $name, $html ): void {
				if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
					wp_add_privacy_policy_content( $name, wp_kses_post( wpautop( (string) $html() ) ) );
				}
			}
		);
	}
}

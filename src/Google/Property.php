<?php
/**
 * The Search Console connection (SPEC §8 F1, §9).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Google;

/**
 * Milestone 1 holds only the connected state; F1 adds the rest here.
 */
final class Property {

	public const KEY_OPTION      = 'perftitle_google_key';
	public const PROPERTY_OPTION = 'perftitle_google_property';

	/**
	 * Whether a key and a property are both stored. Nothing is sent to Google to find out.
	 */
	public static function is_connected(): bool {
		return '' !== (string) get_option( self::KEY_OPTION, '' )
			&& '' !== (string) get_option( self::PROPERTY_OPTION, '' );
	}
}

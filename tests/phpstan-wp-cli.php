<?php
/**
 * The few WP-CLI functions Cli uses, for PHPStan only (WP-CLI isn't a dependency).
 *
 * @package Performant\SeoTitleTesting
 */

namespace {
	class WP_CLI {
		/**
		 * @param string $name Command.
		 * @param mixed  $callable Class or callable.
		 */
		public static function add_command( $name, $callable ): void {}
		public static function line( string $message = '' ): void {}
		public static function error( string $message, bool $exit = true ): void {}
		public static function halt( int $code ): void {}
	}
}

namespace WP_CLI\Utils {
	/**
	 * @param string                           $format Format.
	 * @param array<int, array<string, mixed>> $items  Items.
	 * @param array<int, string>               $fields Fields.
	 */
	function format_items( $format, $items, $fields ): void {}
}

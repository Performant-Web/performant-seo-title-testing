<?php
/**
 * Must never 1: no word that calls a result a win, and the limits paragraph (SPEC §6.1, F5).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests;

use Performant\SeoTitleTesting\Verdict;
use WP_UnitTestCase;

/**
 * Scans what ships for the forbidden words. Tests and SPEC.md are not scanned: they must name the words.
 */
class StringsTest extends WP_UnitTestCase {

	private const WORDS = '/\b(winner|winning|significant|proven|proves|guarantee\w*)\b/i';

	public function test_no_forbidden_word_ships() {
		$root  = dirname( __DIR__, 2 );
		$files = array( $root . '/readme.txt', $root . '/performant-seo-title-testing.php' );
		foreach ( array( 'src', 'assets' ) as $dir ) {
			if ( ! is_dir( "$root/$dir" ) ) {
				continue;
			}
			$it = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( "$root/$dir", \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $file ) {
				if ( $file->isFile() && ! preg_match( '/\.(png|jpe?g|gif|svg|woff2?|mo)$/i', $file->getFilename() ) ) {
					$files[] = $file->getPathname();
				}
			}
		}
		$found = array();
		foreach ( $files as $path ) {
			$text = is_readable( $path ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( preg_match_all( self::WORDS, $text, $m ) ) {
				$found[] = basename( $path ) . ': ' . implode( ', ', $m[0] );
			}
		}
		$this->assertSame( array(), $found );
	}

	public function test_limits_paragraph_equals_the_spec() {
		$spec = (string) file_get_contents( dirname( __DIR__, 2 ) . '/SPEC.md' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertStringContainsString( '"' . Verdict::limits() . '"', $spec );
	}
}

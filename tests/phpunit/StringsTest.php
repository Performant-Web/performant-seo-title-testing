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

	/**
	 * Files that must be in the scan. If one of them is missing, the scan has the wrong root.
	 */
	private const MUST_SCAN = array( 'src/Verdict.php', 'readme.txt', 'performant-seo-title-testing.php' );

	public function test_no_forbidden_word_ships() {
		$root  = (string) realpath( dirname( __DIR__, 2 ) );
		$files = $this->shipped_files( $root );

		$this->assertNotEmpty( $files, 'The scan found no files.' );
		foreach ( self::MUST_SCAN as $must ) {
			$this->assertContains( $root . '/' . $must, $files, "$must is not in the scan." );
		}

		$found = array();
		foreach ( $files as $path ) {
			$this->assertTrue( is_readable( $path ), "$path is not readable, so it was not scanned." );
			$text = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( preg_match_all( self::WORDS, $text, $m ) ) {
				$found[] = basename( $path ) . ': ' . implode( ', ', $m[0] );
			}
		}
		$this->assertSame( array(), $found );
	}

	public function test_forbidden_words_pattern() {
		foreach ( array( 'a winner', 'Significant', 'proves', 'guaranteed' ) as $bad ) {
			$this->assertSame( 1, preg_match( self::WORDS, $bad ), "The pattern misses '$bad'." );
		}
		foreach ( array( 'insignificant', 'provenance' ) as $fine ) {
			$this->assertSame( 0, preg_match( self::WORDS, $fine ), "The pattern wrongly matches '$fine'." );
		}
	}

	public function test_limits_paragraph_equals_the_spec() {
		$spec = (string) file_get_contents( dirname( __DIR__, 2 ) . '/SPEC.md' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertStringContainsString( '"' . Verdict::limits() . '"', $spec );
	}

	/**
	 * The files that ship: the two top-level files and every file under src/ and assets/, minus images and fonts.
	 *
	 * @param string $root Real path of the plugin root.
	 * @return string[] Real paths.
	 */
	private function shipped_files( string $root ): array {
		$files = array_filter( array( realpath( "$root/readme.txt" ), realpath( "$root/performant-seo-title-testing.php" ) ) );
		foreach ( array( 'src', 'assets' ) as $dir ) {
			$this->assertTrue( is_dir( "$root/$dir" ), "$root/$dir is missing, so it was not scanned." );
			$it = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( "$root/$dir", \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $file ) {
				if ( $file->isFile() && ! preg_match( '/\.(png|jpe?g|gif|svg|woff2?|mo)$/i', $file->getFilename() ) ) {
					$files[] = $file->getRealPath();
				}
			}
		}
		return array_values( $files );
	}
}

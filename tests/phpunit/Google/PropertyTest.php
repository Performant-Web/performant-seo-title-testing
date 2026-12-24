<?php
/**
 * Which Search Console property is the site's (SPEC §8 F1 step 4, §12).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Tests\Google;

use Performant\SeoTitleTesting\Google\Property;
use WP_UnitTestCase;

/**
 * Covers Property::match(). No I/O.
 */
class PropertyTest extends WP_UnitTestCase {

	private const HOME = 'https://www.example.com';

	public function test_a_prefix_on_the_bare_domain_does_not_match_www() {
		$this->assertSame( null, Property::match( array( 'https://example.com/' ), self::HOME )['chosen'] );
		$this->assertSame( array(), Property::match( array( 'https://example.com/' ), self::HOME )['pick'] );
	}

	public function test_a_domain_property_is_chosen() {
		$this->assertSame( 'sc-domain:example.com', Property::match( array( 'sc-domain:example.com' ), self::HOME )['chosen'] );
	}

	public function test_a_domain_beats_prefixes() {
		$sites = array( 'https://www.example.com/', 'https://www.example.com/blog/', 'sc-domain:example.com' );
		$this->assertSame( 'sc-domain:example.com', Property::match( $sites, self::HOME )['chosen'] );
	}

	public function test_the_longest_matching_domain_wins() {
		$sites = array( 'sc-domain:example.com', 'sc-domain:www.example.com' );
		$this->assertSame( 'sc-domain:www.example.com', Property::match( $sites, self::HOME )['chosen'] );
	}

	public function test_a_domain_must_end_at_a_dot() {
		$this->assertNull( Property::match( array( 'sc-domain:ample.com' ), self::HOME )['chosen'] );
	}

	public function test_one_prefix_is_chosen() {
		$this->assertSame( 'https://www.example.com/', Property::match( array( 'https://www.example.com/', 'https://other.test/' ), self::HOME )['chosen'] );
	}

	public function test_two_prefixes_are_offered_in_googles_order() {
		$result = Property::match( array( 'https://www.example.com/', 'https://www.example.com/blog/', 'https://x.test/' ), 'https://www.example.com/blog' );
		$this->assertNull( $result['chosen'] );
		$this->assertSame( array( 'https://www.example.com/', 'https://www.example.com/blog/' ), $result['pick'] );
	}

	public function test_http_and_https_never_match_each_other() {
		$this->assertNull( Property::match( array( 'http://www.example.com/' ), self::HOME )['chosen'] );
		$this->assertNull( Property::match( array( 'https://www.example.com/' ), 'http://www.example.com' )['chosen'] );
	}
}

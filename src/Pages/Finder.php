<?php
/**
 * SPEC §8 F10: the site's pages with the most clicks that a test could start on.
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Pages;

use Performant\SeoTitleTesting\Google\Client;
use Performant\SeoTitleTesting\Google\Property;
use Performant\SeoTitleTesting\Tests;
use Performant\SeoTitleTesting\Tests\Starter;
use WP_Post;
use WP_Error;

/**
 * Resolves Google's page rows as F2 step 1.1 does, leaves out what can't be tested, caps at 20. Stores nothing.
 */
final class Finder {

	public const CAP = 20;

	/**
	 * Ask Google, then resolve. The caller has checked the connection.
	 *
	 * @return array{pages: array<int, array<string, mixed>>, listed: int}|WP_Error
	 */
	public static function find() {
		$rows = ( new Client() )->top_pages( (string) get_option( Property::PROPERTY_OPTION, '' ) );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		return array(
			'pages'  => self::rows( $rows ),
			'listed' => count( $rows ),
		);
	}

	/**
	 * The pages to show, in the input order, at most 20. Rows after the 20th are not resolved.
	 *
	 * @param array<int, array{url: string, clicks: int, impressions: int}> $rows Google's rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function rows( array $rows ): array {
		$open  = Tests::open();
		$taken = $open ? (int) $open['post_id'] : 0;
		$shown = array();
		$seen  = array();
		foreach ( $rows as $row ) {
			if ( count( $shown ) >= self::CAP ) {
				break;
			}
			$post = Starter::resolve( $row['url'] );
			if ( ! $post instanceof WP_Post || $post->ID === $taken || isset( $seen[ $post->ID ] ) ) {
				continue;
			}
			$seen[ $post->ID ] = true;
			$shown[]           = array(
				'url'         => get_permalink( $post ),
				'post_id'     => $post->ID,
				'headline'    => html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' ),
				'clicks'      => $row['clicks'],
				'impressions' => $row['impressions'],
			);
		}
		return $shown;
	}
}

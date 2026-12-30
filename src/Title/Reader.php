<?php
/**
 * The site reads its own page: title, robots and canonical (SPEC §8 F2, F4; §9 "HTML parsing").
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Title;

use Performant\SeoTitleTesting\Core\Events;
use WP_Error;
use WP_HTML_Tag_Processor;

/**
 * One request to one post's permalink and the parse of its head. Decides nothing about tests.
 */
final class Reader {

	/**
	 * Read a post's page as a logged-out visitor.
	 *
	 * @param int $post_id Post ID. Only its permalink is ever requested.
	 * @return array{status: int, title: string, description: string, noindex: bool, canonical: ?string}|WP_Error
	 */
	public static function read( int $post_id ) {
		$url = get_permalink( $post_id );
		return self::read_url( is_string( $url ) ? $url : '' );
	}

	/**
	 * Read an address on this site as a logged-out visitor (a post's permalink or a term archive's link).
	 *
	 * @param string $url The address; the only one ever requested.
	 * @return array{status: int, title: string, description: string, noindex: bool, canonical: ?string}|WP_Error
	 */
	public static function read_url( string $url ) {
		if ( '' === $url ) {
			return self::failure( 'no permalink', 'no permalink' );
		}

		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 10,
				'redirection'         => 0,
				'limit_response_size' => 524288,
				'user-agent'          => 'PerformantSeoTitleTesting/' . PERFTITLE_VERSION,
				'cookies'             => array(),
			)
		);
		if ( is_wp_error( $response ) ) {
			return self::failure( $response->get_error_message(), $response->get_error_message() );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status ) {
			return self::failure( (string) $status, (string) $status, $status );
		}

		$parsed = self::parse( (string) wp_remote_retrieve_body( $response ) );
		if ( null === $parsed['title'] ) {
			return new WP_Error(
				'perftitle_fetch_failed',
				'The page has no <title> element',
				array( 'status' => 502 )
			);
		}
		$parsed['description'] = (string) $parsed['description'];
		$parsed['status']      = 200;
		return $parsed;
	}

	/**
	 * Decode entities, turn each whitespace run into one space, trim the ends. Case is kept.
	 *
	 * @param string $text Text.
	 */
	public static function normalise( string $text ): string {
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( '/\s+/u', ' ', $text );
		return trim( (string) $text );
	}

	/**
	 * Whether two texts are the same once normalised (case counts).
	 *
	 * @param string $a First text.
	 * @param string $b Second text.
	 */
	public static function same( string $a, string $b ): bool {
		return self::normalise( $a ) === self::normalise( $b );
	}

	/**
	 * Whether a canonical URL names another page than the permalink: scheme and host in lower case, one
	 * trailing slash ignored.
	 *
	 * @param string $canonical Canonical URL.
	 * @param string $permalink Permalink.
	 */
	public static function canonical_differs( string $canonical, string $permalink ): bool {
		return self::canonical_key( $canonical ) !== self::canonical_key( $permalink );
	}

	/**
	 * Parse the head: first title, robots, canonical. The title is null when there is none.
	 *
	 * @param string $html Page HTML.
	 * @return array{title: ?string, description: ?string, noindex: bool, canonical: ?string}
	 */
	private static function parse( string $html ): array {
		$out       = array(
			'title'       => null,
			'description' => null,
			'noindex'     => false,
			'canonical'   => null,
		);
		$processor = new WP_HTML_Tag_Processor( $html );
		while ( $processor->next_tag() ) {
			$tag = $processor->get_tag();
			if ( 'TITLE' === $tag && null === $out['title'] ) {
				// Core returns the text of a TITLE (an RCDATA element) already decoded, so normalise()
				// would decode a second time; it is not applied here (SPEC §15.5).
				$out['title'] = self::collapse( (string) $processor->get_modifiable_text() );
			} elseif ( 'META' === $tag && self::is_noindex_meta( $processor ) ) {
				$out['noindex'] = true;
			} elseif ( 'META' === $tag && null === $out['description'] && self::is_description_meta( $processor ) ) {
				$out['description'] = self::normalise( (string) $processor->get_attribute( 'content' ) );
			} elseif ( 'LINK' === $tag && null === $out['canonical'] ) {
				$rel = $processor->get_attribute( 'rel' );
				if ( is_string( $rel ) && in_array( 'canonical', (array) preg_split( '/\s+/', strtolower( $rel ) ), true ) ) {
					$href = $processor->get_attribute( 'href' );
					if ( is_string( $href ) && '' !== $href ) {
						$out['canonical'] = $href;
					}
				}
			}
		}
		return $out;
	}

	/**
	 * Whether the processor's current META is a robots or googlebot tag with noindex or none.
	 *
	 * Matches anywhere in the document, not only the head: Google also honours a robots meta in the body,
	 * and refusing on a stray noindex is the cautious side (SPEC F2 step 1.2).
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor on a META tag.
	 */
	private static function is_noindex_meta( WP_HTML_Tag_Processor $processor ): bool {
		$name    = $processor->get_attribute( 'name' );
		$content = $processor->get_attribute( 'content' );
		if ( ! is_string( $name ) || ! is_string( $content ) ) {
			return false;
		}
		if ( ! in_array( strtolower( trim( $name ) ), array( 'robots', 'googlebot' ), true ) ) {
			return false;
		}
		$values = array_map( 'trim', explode( ',', strtolower( $content ) ) );
		return (bool) array_intersect( $values, array( 'noindex', 'none' ) );
	}

	/**
	 * Whether the processor's current META is a description tag with a content attribute.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor on a META tag.
	 */
	private static function is_description_meta( WP_HTML_Tag_Processor $processor ): bool {
		$name = $processor->get_attribute( 'name' );
		return is_string( $name ) && 'description' === strtolower( trim( $name ) )
			&& is_string( $processor->get_attribute( 'content' ) );
	}

	/**
	 * Whitespace runs to one space and trimmed, without decoding.
	 *
	 * @param string $text Text.
	 */
	private static function collapse( string $text ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Scheme and host lower-cased, one trailing slash removed.
	 *
	 * @param string $url URL.
	 */
	private static function canonical_key( string $url ): string {
		$url = trim( $url );
		if ( preg_match( '#^([a-z][a-z0-9+.\-]*)://([^/?\#]*)(.*)$#i', $url, $m ) ) {
			$url = strtolower( $m[1] ) . '://' . strtolower( $m[2] ) . $m[3];
		}
		return (string) preg_replace( '#/$#', '', $url );
	}

	/**
	 * A failed read: log it without the URL or the title, and return the error.
	 *
	 * @param string $detail Text for the owner.
	 * @param string $logged What the event log keeps.
	 * @param int    $status HTTP status, 0 when none.
	 */
	private static function failure( string $detail, string $logged, int $status = 0 ): WP_Error {
		Events::record(
			'site_read',
			array(
				'status' => $status,
				'error'  => $logged,
			)
		);
		return new WP_Error(
			'perftitle_fetch_failed',
			'This site could not read its own page: ' . $detail,
			array(
				'status' => 502,
				'fix'    => 'Site Health → Status → loopback requests',
			)
		);
	}
}

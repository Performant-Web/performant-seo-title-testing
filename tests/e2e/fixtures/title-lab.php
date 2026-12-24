<?php
/**
 * Test-only fixture, the title lab (SPEC §12, milestone 1): pages and switches on the dev site for
 * Title\Reader, Title\Override and the start flow, and the lab's clock. tests/ never ships (.distignore).
 *
 * `titleLab( 'on' )` (tests/e2e/utils/title-lab.ts) copies this file into wp-content/mu-plugins.
 * A post's meta `_perftitle_lab` names its case; the option `perftitle_lab` (autoload off, an array)
 * holds the rest:
 *
 * - `noindex`: prints a robots noindex tag;
 * - `canonical`: the canonical link is the URL in the meta's second value;
 * - `no-title`: the page has no `<title>` (no `title-tag` support for that request);
 * - `stale`: the first request stores the page's HTML in the option; later requests get that copy
 *   until the meta is removed;
 * - `late-title`: an output buffer replaces the text of the first `<title>` with `Lab Late Title`;
 * - option `token` (`issued`, `refused` or `timeout`): what oauth2.googleapis.com/token answers (no request leaves the site);
 * - option `sites` (`domain`, `prefix`, `two-prefixes`, `none`, `disabled`, `timeout`): what www.googleapis.com/webmasters/v3/sites answers for the dev site's home;
 * - option `analytics` (`clicks`, `impressions`): the one day, yesterday, that the Search Analytics query for a page answers with (no option: no rows);
 * - option `now`: a UTC timestamp, given to Periods::freeze() so Pacific dates are fixed.
 *
 * @package Performant\SeoTitleTesting
 */

/**
 * The case of a post, and the meta's values (the case first).
 *
 * @param int $post_id Post ID.
 * @return string[]
 */
function perftitle_lab_values( int $post_id ): array {
	return array_map( 'strval', (array) get_post_meta( $post_id, '_perftitle_lab', false ) );
}

/**
 * The case of the page being requested, or an empty string.
 */
function perftitle_lab_case(): string {
	if ( ! is_singular() ) {
		return '';
	}
	$values = perftitle_lab_values( (int) get_queried_object_id() );
	return $values[0] ?? '';
}

add_action(
	'plugins_loaded',
	static function (): void {
		$lab = get_option( 'perftitle_lab', array() );
		if ( is_array( $lab ) && isset( $lab['now'] ) && class_exists( 'Performant\SeoTitleTesting\Periods' ) ) {
			Performant\SeoTitleTesting\Periods::freeze( (int) $lab['now'] );
		}
	},
	30
);

add_action(
	'wp_head',
	static function (): void {
		if ( 'noindex' === perftitle_lab_case() ) {
			echo '<meta name="robots" content="noindex">' . "\n";
		}
	}
);

add_filter(
	'get_canonical_url',
	static function ( $url, $post ) {
		$values = perftitle_lab_values( (int) $post->ID );
		if ( 'canonical' === ( $values[0] ?? '' ) && ! empty( $values[1] ) ) {
			return $values[1];
		}
		return $url;
	},
	10,
	2
);

add_action(
	'template_redirect',
	static function (): void {
		$case = perftitle_lab_case();
		$id   = (int) get_queried_object_id();

		if ( 'no-title' === $case ) {
			remove_theme_support( 'title-tag' );
			// Block themes print the title through their own hook, added later than this.
			add_action(
				'wp_head',
				static function (): void {
					remove_action( 'wp_head', '_wp_render_title_tag', 1 );
					remove_action( 'wp_head', '_block_template_render_title_tag', 1 );
				},
				0
			);
		} elseif ( 'late-title' === $case ) {
			ob_start(
				static function ( string $html ): string {
					return (string) preg_replace( '#(<title[^>]*>).*?(</title>)#is', '${1}Lab Late Title${2}', $html, 1 );
				}
			);
		} elseif ( 'stale' === $case ) {
			$lab    = (array) get_option( 'perftitle_lab', array() );
			$stored = $lab['stale'][ $id ] ?? null;
			if ( is_string( $stored ) ) {
				echo $stored; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A stored copy of our own page.
				exit;
			}
			ob_start();
			$level = ob_get_level();
			add_action(
				'shutdown',
				static function () use ( $id, $level ): void {
					while ( ob_get_level() > $level ) {
						ob_end_flush();
					}
					$lab                 = (array) get_option( 'perftitle_lab', array() );
					$lab['stale'][ $id ] = (string) ob_get_contents();
					update_option( 'perftitle_lab', $lab, false );
				},
				0
			);
		}
	},
	20 // After WordPress's canonical redirect, so a redirect is never the stored copy.
);

add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		if ( 'https://oauth2.googleapis.com/token' !== $url ) {
			return $pre;
		}
		$lab  = (array) get_option( 'perftitle_lab', array() );
		$case = (string) ( $lab['token'] ?? 'issued' );
		if ( 'timeout' === $case ) {
			return new WP_Error( 'http_request_failed', 'Lab timeout' );
		}
		$refused = 'refused' === $case;
		return array(
			'headers'  => array(),
			'body'     => $refused ? '{"error":"invalid_grant"}' : '{"access_token":"lab-token","expires_in":3599}',
			'response' => array(
				'code'    => $refused ? 400 : 200,
				'message' => $refused ? 'Bad Request' : 'OK',
			),
			'cookies'  => array(),
		);
	},
	10,
	3
);

add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		unset( $args );
		if ( 'https://www.googleapis.com/webmasters/v3/sites' !== $url ) {
			return $pre;
		}
		$lab  = (array) get_option( 'perftitle_lab', array() );
		$case = (string) ( $lab['sites'] ?? 'domain' );
		if ( 'timeout' === $case ) {
			return new WP_Error( 'http_request_failed', 'Lab timeout' );
		}
		$host     = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$home     = trailingslashit( home_url() );
		$lists    = array(
			'domain'       => array( 'sc-domain:' . $host ),
			'prefix'       => array( $home ),
			'two-prefixes' => array( $home, trailingslashit( home_url() ) . 'blog/' ),
			'none'         => array( 'https://elsewhere.example/' ),
		);
		$disabled = 'disabled' === $case;
		$body     = $disabled
			? array(
				'error' => array(
					'status'  => 'PERMISSION_DENIED',
					'details' => array( array( 'reason' => 'SERVICE_DISABLED' ) ),
				),
			)
			: array(
				'siteEntry' => array_map(
					static fn( $url ) => array(
						'siteUrl'         => $url,
						'permissionLevel' => 'siteOwner',
					),
					$lists[ $case ] ?? array()
				),
			);
		return array(
			'headers'  => array(),
			'body'     => (string) wp_json_encode( $body ),
			'response' => array(
				'code'    => $disabled ? 403 : 200,
				'message' => $disabled ? 'Forbidden' : 'OK',
			),
			'cookies'  => array(),
		);
	},
	10,
	3
);

add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		unset( $args );
		if ( false === strpos( $url, 'https://www.googleapis.com/webmasters/v3/sites/' ) || ! str_ends_with( $url, '/searchAnalytics/query' ) ) {
			return $pre;
		}
		$lab  = (array) get_option( 'perftitle_lab', array() );
		$rows = array();
		if ( isset( $lab['analytics'] ) ) {
			$yesterday = Performant\SeoTitleTesting\Periods::baseline( Performant\SeoTitleTesting\Periods::today(), 14 )[1];
			$rows[]    = array(
				'keys'        => array( $yesterday ),
				'clicks'      => (int) $lab['analytics']['clicks'],
				'impressions' => (int) $lab['analytics']['impressions'],
			);
		}
		return array(
			'headers'  => array(),
			'body'     => (string) wp_json_encode( array( 'rows' => $rows ) ),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
	},
	10,
	3
);

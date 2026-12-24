<?php
/**
 * The Search Console connection: match the site's property, keep the outcome, disconnect (SPEC §8 F1, §9).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Google;

use Performant\SeoTitleTesting\Jobs\Measure;
use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Periods;
use Performant\SeoTitleTesting\Tests;
use Performant\SeoTitleTesting\Title\Store;
use WP_Error;

/**
 * The key is never returned from here; only the address, the property and the outcome of step 4.
 */
final class Property {

	public const KEY_OPTION      = 'perftitle_google_key';
	public const PROPERTY_OPTION = 'perftitle_google_property';
	public const STEP4           = 'google_step4';

	/**
	 * Whether a key and a property are both stored. Nothing is sent to Google to find out.
	 */
	public static function is_connected(): bool {
		return self::has_key() && '' !== (string) get_option( self::PROPERTY_OPTION, '' );
	}

	/**
	 * Whether a key is stored.
	 */
	public static function has_key(): bool {
		return '' !== (string) get_option( self::KEY_OPTION, '' );
	}

	/**
	 * The connection state: no_key, key_saved or connected.
	 */
	public static function state(): string {
		if ( ! self::has_key() ) {
			return 'no_key';
		}
		return self::is_connected() ? 'connected' : 'key_saved';
	}

	/**
	 * The stored outcome of the latest step 4.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function step4(): ?array {
		$state = json_decode( (string) get_option( Lifecycle::STATE_OPTION, '' ), true );
		return is_array( $state ) && is_array( $state[ self::STEP4 ] ?? null ) ? $state[ self::STEP4 ] : null;
	}

	/**
	 * Which of the key's properties are the site's (pure).
	 *
	 * @param string[] $site_urls Properties as Google returned them.
	 * @param string   $home      The home URL.
	 * @return array{chosen: string|null, pick: string[]}
	 */
	public static function match( array $site_urls, string $home ): array {
		$found = self::matching( $site_urls, $home );
		if ( $found['domains'] ) {
			usort( $found['domains'], fn( $a, $b ) => strlen( $b ) <=> strlen( $a ) );
			return array(
				'chosen' => $found['domains'][0],
				'pick'   => array(),
			);
		}
		if ( 1 === count( $found['prefixes'] ) ) {
			return array(
				'chosen' => $found['prefixes'][0],
				'pick'   => array(),
			);
		}
		return array(
			'chosen' => null,
			'pick'   => $found['prefixes'],
		);
	}

	/**
	 * Step 4: list the properties, match the site, store the outcome.
	 *
	 * @return array<string, mixed> The outcome, as stored.
	 */
	public static function refresh(): array {
		$sites = ( new Client() )->sites();
		return self::settle( $sites );
	}

	/**
	 * Store the owner's pick when it is one of the matching properties.
	 *
	 * @param string $site_url The chosen property.
	 * @return string|WP_Error The property stored.
	 */
	public static function choose( string $site_url ) {
		$sites = ( new Client() )->sites();
		if ( is_wp_error( $sites ) ) {
			self::settle( $sites );
			return $sites;
		}
		$found = self::matching( $sites, home_url() );
		if ( ! in_array( $site_url, array_merge( $found['domains'], $found['prefixes'] ), true ) ) {
			return new WP_Error( 'perftitle_bad_property', __( 'This property does not match this site', 'performant-seo-title-testing' ), array( 'status' => 400 ) );
		}
		self::save( $site_url );
		return $site_url;
	}

	/**
	 * Disconnect: forget the key, property, token and outcome; stop a running test (its title stays).
	 *
	 * @return int|null The stopped test's id.
	 */
	public static function disconnect(): ?int {
		Credentials::delete();
		delete_option( self::PROPERTY_OPTION );
		Token::forget();
		Lifecycle::set_state( self::STEP4, null );
		Lifecycle::set_state( Client::STATE_403, null );
		Lifecycle::set_state( Measure::LIMIT, null );

		$test = Tests::running();
		if ( ! $test ) {
			return null;
		}
		$stopped = Tests::transition(
			(int) $test['id'],
			array( Tests::UNCONFIRMED, Tests::WAITING, Tests::MEASURING ),
			array(
				'state'       => Tests::STOPPED,
				'stop_reason' => Tests::STOP_DISCONNECTED,
				'finished_at' => Periods::now()->format( 'Y-m-d H:i:s' ),
			)
		);
		if ( ! $stopped ) {
			return null;
		}
		$title = (string) $test['test_title'];
		Store::log( (int) $test['id'], (int) $test['post_id'], 'stopped', $title, $title, Tests::STOP_DISCONNECTED );
		return (int) $test['id'];
	}

	/**
	 * Turn a property list (or an error) into the stored outcome.
	 *
	 * @param string[]|WP_Error $sites Result of Client::sites().
	 * @return array<string, mixed>
	 */
	private static function settle( $sites ): array {
		if ( is_wp_error( $sites ) ) {
			$data    = $sites->get_error_data();
			$outcome = 'perftitle_api_disabled' === $sites->get_error_code()
				? array( 'code' => 'api_disabled' )
				: array(
					'code'  => 'unreachable',
					'error' => (string) ( is_array( $data ) && isset( $data['error'] ) ? $data['error'] : $sites->get_error_code() ),
				);
		} else {
			$home    = home_url();
			$matched = self::match( $sites, $home );
			if ( null !== $matched['chosen'] ) {
				self::save( $matched['chosen'] );
				return self::remember( array( 'code' => 'chosen' ) );
			}
			$outcome = $matched['pick']
				? array(
					'code'       => 'pick',
					'properties' => $matched['pick'],
				)
				: array(
					'code'  => 'none',
					'home'  => $home,
					'email' => Credentials::email(),
				);
		}
		return self::remember( $outcome );
	}

	/**
	 * Keep the outcome of step 4.
	 *
	 * @param array<string, mixed> $outcome Outcome.
	 * @return array<string, mixed>
	 */
	private static function remember( array $outcome ): array {
		Lifecycle::set_state( self::STEP4, $outcome );
		return $outcome;
	}

	/**
	 * Store the property, autoload off.
	 *
	 * @param string $site_url Property.
	 */
	private static function save( string $site_url ): void {
		delete_option( self::PROPERTY_OPTION );
		add_option( self::PROPERTY_OPTION, $site_url, '', false );
		self::remember( array( 'code' => 'chosen' ) );
	}

	/**
	 * The matching properties, split into domain and URL-prefix ones, in Google's order.
	 *
	 * @param string[] $site_urls Properties.
	 * @param string   $home      The home URL.
	 * @return array{domains: string[], prefixes: string[]}
	 */
	private static function matching( array $site_urls, string $home ): array {
		$host   = strtolower( (string) wp_parse_url( $home, PHP_URL_HOST ) );
		$prefix = trailingslashit( $home );
		$found  = array(
			'domains'  => array(),
			'prefixes' => array(),
		);
		foreach ( $site_urls as $url ) {
			if ( 0 === strpos( $url, 'sc-domain:' ) ) {
				$domain = strtolower( substr( $url, 10 ) );
				if ( '' !== $domain && ( $host === $domain || str_ends_with( $host, '.' . $domain ) ) ) {
					$found['domains'][] = $url;
				}
			} elseif ( '' !== $url && 0 === strpos( $prefix, $url ) ) {
				$found['prefixes'][] = $url;
			}
		}
		return $found;
	}
}

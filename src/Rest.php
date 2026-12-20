<?php
/**
 * The REST routes under performant-title/v1 (SPEC §9, CORE C4).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting;

use Performant\SeoTitleTesting\Tests\Starter;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Registers the routes and answers them through the components. Cookie authentication checks the nonce.
 */
final class Rest {

	public const NAMESPACE = 'performant-title/v1';

	/**
	 * Hook the routes.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Register the routes.
	 */
	public static function routes(): void {
		$page  = array(
			'type'     => 'string',
			'required' => true,
		);
		$title = array(
			'type'     => 'string',
			'required' => true,
		);
		$days  = array(
			'type'    => 'integer',
			'enum'    => array( 14, 28 ),
			'default' => 14,
		);
		register_rest_route(
			self::NAMESPACE,
			'/tests/preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'preview' ),
				'permission_callback' => array( self::class, 'allowed' ),
				'args'                => array( 'page' => $page ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/tests',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'start' ),
				'permission_callback' => array( self::class, 'allowed' ),
				'args'                => array(
					'page'  => $page,
					'title' => $title,
					'days'  => $days,
				),
			)
		);
		$id = array(
			'type'              => 'integer',
			'sanitize_callback' => 'absint',
		);
		foreach ( array( 'keep', 'restore' ) as $action ) {
			register_rest_route(
				self::NAMESPACE,
				'/tests/(?P<id>\\d+)/' . $action,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => fn( WP_REST_Request $request ) => self::act( $action, (int) $request['id'] ),
					'permission_callback' => array( self::class, 'allowed' ),
					'args'                => array( 'id' => $id ),
				)
			);
		}
		register_rest_route(
			self::NAMESPACE,
			'/tests/(?P<id>\\d+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => fn( WP_REST_Request $request ) => self::act( 'delete', (int) $request['id'] ),
				'permission_callback' => array( self::class, 'allowed' ),
				'args'                => array( 'id' => $id ),
			)
		);
	}

	/**
	 * Keep, restore or delete a test.
	 *
	 * @param string $action keep, restore or delete.
	 * @param int    $id     Test id.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function act( string $action, int $id ) {
		return self::answer( Lifecycle::ensure() ? Tests::$action( $id ) : self::no_table(), 200 );
	}

	/**
	 * Whether the current user may use the routes.
	 */
	public static function allowed(): bool {
		return current_user_can( Plugin::capability() );
	}

	/**
	 * POST /tests/preview.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function preview( WP_REST_Request $request ) {
		return self::answer( Lifecycle::ensure() ? Starter::preview( (string) $request['page'] ) : self::no_table(), 200 );
	}

	/**
	 * POST /tests.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function start( WP_REST_Request $request ) {
		$result = Lifecycle::ensure()
			? Starter::start( (string) $request['page'], (string) $request['title'], (int) $request['days'] )
			: self::no_table();
		return self::answer( $result, 201 );
	}

	/**
	 * An answer, or the error as it is.
	 *
	 * @param array<string, mixed>|WP_Error $result Result.
	 * @param int                           $status Status for a success.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function answer( $result, int $status ) {
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, max( 100, min( 599, $status ) ) );
	}

	/**
	 * The 503 for a missing table, with the database's reason.
	 */
	private static function no_table(): WP_Error {
		$state = json_decode( (string) get_option( Lifecycle::STATE_OPTION, '' ), true );
		$why   = is_array( $state ) && isset( $state['table_error']['message'] ) ? (string) $state['table_error']['message'] : '';
		return new WP_Error( 'perftitle_no_table', "The plugin's table could not be created: " . $why, array( 'status' => 503 ) );
	}
}

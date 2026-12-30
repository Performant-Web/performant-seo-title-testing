<?php
/**
 * The REST routes under performant-title/v1 (SPEC §9, CORE C4).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting;

use Performant\SeoTitleTesting\Admin\Chart;
use Performant\SeoTitleTesting\Google\Client;
use Performant\SeoTitleTesting\Google\Credentials;
use Performant\SeoTitleTesting\Google\Property;
use Performant\SeoTitleTesting\Google\Token;
use Performant\SeoTitleTesting\Jobs\DailyJob;
use Performant\SeoTitleTesting\Mail\Finished;
use Performant\SeoTitleTesting\Pages\Finder;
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
		add_filter( 'rest_pre_dispatch', array( self::class, 'refuse_when_cleaned' ), 10, 3 );
	}

	/**
	 * After `cleanup --network` every route answers 409 (SPEC §14), once the permission check passes.
	 *
	 * @param mixed           $result  Short-circuit value.
	 * @param WP_REST_Server  $server  Server.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function refuse_when_cleaned( $result, $server, $request ) {
		unset( $server );
		if ( null !== $result || ! Lifecycle::cleaned() || 0 !== strpos( (string) $request->get_route(), '/' . self::NAMESPACE . '/' ) ) {
			return $result;
		}
		if ( ! self::allowed() ) {
			return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.', 'performant-seo-title-testing' ), array( 'status' => rest_authorization_required_code() ) );
		}
		return new WP_Error( 'perftitle_cleaned', Lifecycle::cleaned_text(), array( 'status' => 409 ) );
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
		$kind  = array(
			'type'    => 'string',
			'enum'    => array( 'title', 'description' ),
			'default' => 'title',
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
					'kind'  => $kind,
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/pages/find',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'pages_find' ),
				'permission_callback' => array( self::class, 'allowed' ),
			)
		);
		self::google_routes();
		self::check_routes();
		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'settings' ),
				'permission_callback' => array( self::class, 'allowed' ),
				'args'                => array(
					'keep_data'      => array(
						'type'     => 'boolean',
						'required' => false,
					),
					'email_finished' => array(
						'type'     => 'boolean',
						'required' => false,
					),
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
			'/tests/(?P<id>\\d+)/chart',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'chart' ),
				'permission_callback' => array( self::class, 'allowed' ),
				'args'                => array( 'id' => $id ),
			)
		);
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
	 * The four Google routes (SPEC §9).
	 */
	private static function google_routes(): void {
		$routes = array(
			array( '/google/key', WP_REST_Server::CREATABLE, 'google_key', array() ),
			array( '/google/key', WP_REST_Server::DELETABLE, 'google_disconnect', array() ),
			array( '/google/properties', WP_REST_Server::READABLE, 'google_properties', array() ),
			array(
				'/google/property',
				WP_REST_Server::CREATABLE,
				'google_property',
				array(
					'siteUrl' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			),
		);
		foreach ( $routes as $route ) {
			register_rest_route(
				self::NAMESPACE,
				$route[0],
				array(
					'methods'             => $route[1],
					'callback'            => array( self::class, $route[2] ),
					'permission_callback' => array( self::class, 'allowed' ),
					'args'                => $route[3],
				)
			);
		}
	}

	/**
	 * The daily check's routes (SPEC §9).
	 */
	private static function check_routes(): void {
		$routes = array(
			array( '/check', WP_REST_Server::CREATABLE, 'check' ),
			array( '/check/cancel', WP_REST_Server::CREATABLE, 'check_cancel' ),
			array( '/status', WP_REST_Server::READABLE, 'status' ),
		);
		foreach ( $routes as $route ) {
			register_rest_route(
				self::NAMESPACE,
				$route[0],
				array(
					'methods'             => $route[1],
					'callback'            => array( self::class, $route[2] ),
					'permission_callback' => array( self::class, 'allowed' ),
				)
			);
		}
	}

	/**
	 * POST /pages/find: F10, nothing stored.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function pages_find() {
		if ( ! Lifecycle::ensure() ) {
			return self::no_table();
		}
		if ( ! Property::is_connected() ) {
			return self::refusal( 'perftitle_not_connected', __( 'Connect Search Console first', 'performant-seo-title-testing' ), 409 );
		}
		$found = Finder::find();
		if ( is_wp_error( $found ) ) {
			return self::refusal(
				'perftitle_numbers_unavailable',
				/* translators: %s: the reason. */
				sprintf( __( 'Search Console numbers unavailable: %s', 'performant-seo-title-testing' ), Google\Client::numbers_reason( $found ) ),
				502
			);
		}
		return new WP_REST_Response( $found, 200 );
	}

	/**
	 * POST /tests/<id>/chart: F11, the daily numbers of a finished test. Nothing is stored.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function chart( WP_REST_Request $request ) {
		if ( ! Lifecycle::ensure() ) {
			return self::no_table();
		}
		$test = Tests::get( (int) $request['id'] );
		if ( ! $test ) {
			return self::refusal( 'perftitle_not_found', 'There is no such test.', 404 );
		}
		if ( Tests::FINISHED !== $test['state'] ) {
			return self::refusal( 'perftitle_not_finished', __( 'Daily numbers are shown for a finished test only.', 'performant-seo-title-testing' ), 409 );
		}
		if ( ! Property::is_connected() ) {
			return self::refusal( 'perftitle_not_connected', Chart::not_connected_text(), 409 );
		}
		$client   = new Client();
		$property = (string) get_option( Property::PROPERTY_OPTION );
		$days     = array();
		foreach ( array( false, true ) as $rest ) {
			$days[ (int) $rest ] = $client->daily( $property, (string) $test['url'], (string) $test['baseline_start'], (string) $test['test_end'], $rest );
			if ( is_wp_error( $days[ (int) $rest ] ) ) {
				return self::refusal(
					'perftitle_numbers_unavailable',
					/* translators: %s: the reason. */
					sprintf( __( 'Search Console numbers unavailable: %s', 'performant-seo-title-testing' ), Client::numbers_reason( $days[ (int) $rest ] ) ),
					502
				);
			}
		}
		return new WP_REST_Response( Chart::series( $test, $days[0], $days[1] ), 200 );
	}

	/**
	 * POST /check: start a check now.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function check() {
		if ( ! Lifecycle::ensure() ) {
			return self::no_table();
		}
		$started = DailyJob::start();
		if ( is_wp_error( $started ) ) {
			return $started;
		}
		return new WP_REST_Response( array( 'check' => Core\Jobs::status( DailyJob::JOB ) ), 202 );
	}

	/**
	 * POST /check/cancel: 200 even when none runs.
	 *
	 * @return WP_REST_Response
	 */
	public static function check_cancel() {
		return new WP_REST_Response( array( 'cancelled' => DailyJob::cancel() ), 200 );
	}

	/**
	 * GET /status.
	 *
	 * @return WP_REST_Response
	 */
	public static function status() {
		$header = Status::header();
		return new WP_REST_Response(
			array(
				'check'  => DailyJob::status(),
				'header' => array(
					'colour' => $header['colour'],
					'text'   => $header['text'],
				),
			),
			200
		);
	}

	/**
	 * POST /settings: the Keep data and email switches, each stored as '1' or '0', never autoloaded.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function settings( WP_REST_Request $request ) {
		$options = array(
			'keep_data'      => Lifecycle::KEEP_DATA_OPTION,
			'email_finished' => Finished::OPTION,
		);
		$given   = array_filter( array_keys( $options ), array( $request, 'has_param' ) );
		if ( array() === $given ) {
			return new WP_Error( 'perftitle_no_setting', __( 'No setting was given.', 'performant-seo-title-testing' ), array( 'status' => 400 ) );
		}
		foreach ( $given as $key ) {
			self::store_switch( $options[ $key ], (bool) $request[ $key ] );
		}
		return new WP_REST_Response(
			array(
				'keep_data'      => '1' === get_option( Lifecycle::KEEP_DATA_OPTION, '0' ),
				'email_finished' => Finished::enabled(),
			),
			200
		);
	}

	/**
	 * Store a switch as '1' or '0', autoload off.
	 *
	 * @param string $option Option name.
	 * @param bool   $on     Whether it is on.
	 */
	private static function store_switch( string $option, bool $on ): void {
		if ( false === get_option( $option, false ) ) {
			add_option( $option, $on ? '1' : '0', '', false );
		} else {
			update_option( $option, $on ? '1' : '0', false );
		}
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
			? Starter::start( (string) $request['page'], (string) $request['title'], (int) $request['days'], (string) $request['kind'] )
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
	 * POST /google/key: check, sign in, store, then step 4. The answer never holds the key or the token.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function google_key( WP_REST_Request $request ) {
		if ( ! Lifecycle::ensure() ) {
			return self::no_table();
		}
		if ( Property::has_key() ) {
			return self::refusal( 'perftitle_has_key', __( 'A key is already stored. Disconnect first.', 'performant-seo-title-testing' ), 409 );
		}
		if ( ! Credentials::openssl_available() ) {
			return self::refusal( 'perftitle_no_openssl', __( "PHP's openssl extension is missing, so this site can't sign in to Google", 'performant-seo-title-testing' ), 400 );
		}
		$key = Credentials::validate( self::key_text( $request ) );
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		$token = Token::request( $key );
		if ( is_wp_error( $token ) ) {
			return self::with_status( $token, 'perftitle_key_rejected' === $token->get_error_code() ? 400 : 502 );
		}
		Credentials::store( $key );
		Token::cache( $token );
		$step4 = Property::refresh();
		return new WP_REST_Response( self::google_state( $step4 ), 200 );
	}

	/**
	 * GET /google/properties: Retry step 4.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function google_properties() {
		if ( ! Lifecycle::ensure() ) {
			return self::no_table();
		}
		if ( ! Property::has_key() ) {
			return self::no_key();
		}
		$step4 = Property::refresh();
		if ( in_array( $step4['code'], array( 'api_disabled', 'unreachable' ), true ) ) {
			$message = 'api_disabled' === $step4['code']
				? __( 'The Search Console API is not switched on in your Google project', 'performant-seo-title-testing' )
				/* translators: %s: an error code or an HTTP status. */
				: sprintf( __( 'Could not reach Google: %s', 'performant-seo-title-testing' ), (string) ( $step4['error'] ?? '' ) );
			return self::refusal( 'perftitle_google_unreachable', $message, 502 );
		}
		return new WP_REST_Response( self::google_state( $step4 ), 200 );
	}

	/**
	 * POST /google/property: the owner's pick.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function google_property( WP_REST_Request $request ) {
		if ( ! Lifecycle::ensure() ) {
			return self::no_table();
		}
		if ( ! Property::has_key() ) {
			return self::no_key();
		}
		if ( Property::is_connected() ) {
			return self::refusal( 'perftitle_connected', __( 'Already connected. Disconnect first.', 'performant-seo-title-testing' ), 409 );
		}
		$chosen = Property::choose( (string) $request['siteUrl'] );
		if ( is_wp_error( $chosen ) ) {
			return self::with_status( $chosen, (int) ( $chosen->get_error_data()['status'] ?? 502 ) );
		}
		return new WP_REST_Response( self::google_state( Property::step4() ), 200 );
	}

	/**
	 * DELETE /google/key: Disconnect.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function google_disconnect() {
		if ( ! Lifecycle::ensure() ) {
			return self::no_table();
		}
		DailyJob::halt(); // A run under way gives way before the row is written (F1).
		$stopped = Property::disconnect();
		return new WP_REST_Response(
			array(
				'state'   => 'no_key',
				'stopped' => $stopped,
			),
			200
		);
	}

	/**
	 * The connection as the Google tab needs it. No key, no token.
	 *
	 * @param array<string, mixed>|null $step4 Outcome of step 4.
	 * @return array<string, mixed>
	 */
	private static function google_state( ?array $step4 ): array {
		return array(
			'state'    => Property::state(),
			'email'    => Credentials::email(),
			'property' => (string) get_option( Property::PROPERTY_OPTION, '' ),
			'step4'    => $step4,
		);
	}

	/**
	 * The key file's text: the `key` field, or an uploaded `key_file`. Read no more than the cap plus one byte.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	private static function key_text( WP_REST_Request $request ): string {
		$files = $request->get_file_params();
		$path  = $files['key_file']['tmp_name'] ?? '';
		if ( is_string( $path ) && '' !== $path && is_readable( $path ) ) {
			return (string) file_get_contents( $path, false, null, 0, 16385 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local upload.
		}
		return substr( (string) $request['key'], 0, 16385 );
	}

	/**
	 * A refusal with its status.
	 *
	 * @param string $code    Error code.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 */
	private static function refusal( string $code, string $message, int $status ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}

	/**
	 * The same error with a status.
	 *
	 * @param WP_Error $error  Error.
	 * @param int      $status HTTP status.
	 */
	private static function with_status( WP_Error $error, int $status ): WP_Error {
		return new WP_Error( (string) $error->get_error_code(), $error->get_error_message(), array( 'status' => $status ) );
	}

	/**
	 * The 409 for a route that needs a key.
	 */
	private static function no_key(): WP_Error {
		return self::refusal( 'perftitle_no_key', __( 'No key is stored.', 'performant-seo-title-testing' ), 409 );
	}

	/**
	 * The 503 for a missing table, with the database's reason.
	 */
	private static function no_table(): WP_Error {
		return new WP_Error( 'perftitle_no_table', Lifecycle::table_error_text(), array( 'status' => 503 ) );
	}
}

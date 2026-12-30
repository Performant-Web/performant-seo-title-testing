<?php
/**
 * The table per site: create, version, verify, and the activation hooks (SPEC §9, §11, §14).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting;

use Performant\SeoTitleTesting\Core\Jobs;
use Performant\SeoTitleTesting\Core\Privacy;
use Performant\SeoTitleTesting\Jobs\DailyJob;
use Performant\SeoTitleTesting\Title\Store;
use WP_Site;

/**
 * Creates and migrates `{prefix}perftitle_tests` on each site. Never runs on a front-end request.
 */
final class Lifecycle {

	public const DB_VERSION         = 2;
	public const VERSION_OPTION     = 'perftitle_db_version';
	public const STATE_OPTION       = 'perftitle_state';
	public const KEEP_DATA_OPTION   = 'perftitle_keep_data';
	public const CLEANED_OPTION     = 'perftitle_cleaned';
	public const DEACTIVATED_OPTION = 'perftitle_deactivated_at';
	private const TABLE_NAME_SUFFIX = 'perftitle_tests';
	private const V03_COLUMNS       = array(
		'object_type' => "ADD COLUMN object_type VARCHAR(8) NOT NULL DEFAULT 'post' AFTER post_id",
		'kind'        => "ADD COLUMN kind VARCHAR(12) NOT NULL DEFAULT 'title' AFTER object_type",
	);
	private const KEPT_OPTIONS      = array( Store::APPLIED_OPTION, self::VERSION_OPTION, 'perftitle_events' );

	/**
	 * Hook the per-site table to new and removed sites of a network.
	 */
	public static function register(): void {
		add_action( 'wp_initialize_site', array( self::class, 'on_new_site' ), 900 );
		add_action( 'wp_uninitialize_site', array( self::class, 'on_removed_site' ), 10 );
		Privacy::register( 'Performant SEO Title Testing', array( self::class, 'privacy_text' ) );
	}

	/**
	 * The privacy-policy text (SPEC §13): no personal data stored; Google Search Console the one outside service.
	 */
	public static function privacy_text(): string {
		$paragraphs = array(
			__( 'This plugin stores no personal data about your visitors or users. It records no user with a title test or a log entry.', 'performant-seo-title-testing' ),
			__( "If you connect Google Search Console with your own service-account key, the site sends Google, when you save the key, check a page for a test, and while a title test you started runs: the address of the page being tested, the name of your Search Console property and the dates being compared. Google returns counts of clicks and impressions, average positions and the time it last crawled the page. See Google's privacy policy: https://policies.google.com/privacy.", 'performant-seo-title-testing' ),
			__( "Nothing is sent to the plugin's authors.", 'performant-seo-title-testing' ),
		);
		return implode( "\n\n", $paragraphs );
	}

	/**
	 * The current site's table name.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_NAME_SUFFIX;
	}

	/**
	 * Activation. A network activation loops over nothing: each site gets its table in ensure().
	 *
	 * @param bool $network_wide Whether activated for the whole network.
	 */
	public static function activate( bool $network_wide = false ): void {
		if ( $network_wide ) {
			delete_site_option( self::CLEANED_OPTION );
			return;
		}
		delete_site_option( self::CLEANED_OPTION );
		self::ensure();
		self::recount_and_stop();
	}

	/**
	 * Recount the applied titles; a test found running is stopped as `deactivated`. The post meta stays
	 * as it is: the title stays until the owner chooses (Must never 3).
	 */
	private static function recount_and_stop(): void {
		Store::recount();
		$test = Tests::running();
		if ( ! $test ) {
			return;
		}
		$stopped = Tests::transition(
			(int) $test['id'],
			array( Tests::UNCONFIRMED, Tests::WAITING, Tests::MEASURING ),
			array(
				'state'       => Tests::STOPPED,
				'stop_reason' => Tests::STOP_DEACTIVATED,
				'finished_at' => Periods::now()->format( 'Y-m-d H:i:s' ),
			)
		);
		if ( $stopped ) {
			DailyJob::halt();
			$title = (string) $test['test_title'];
			Store::log( (int) $test['id'], (int) $test['post_id'], 'stopped', $title, $title, Tests::STOP_DEACTIVATED );
		}
	}

	/**
	 * Deactivation stops the daily check and removes its schedule (§14). A network deactivation
	 * visits no other site: it stores the time, and each site catches up when it next looks.
	 *
	 * @param bool $network_wide Whether deactivated for the whole network.
	 */
	public static function deactivate( bool $network_wide = false ): void {
		Jobs::cancel( DailyJob::JOB );
		Jobs::unschedule( DailyJob::HOOK );
		if ( $network_wide ) {
			update_site_option( self::DEACTIVATED_OPTION, Periods::now()->format( 'Y-m-d H:i:s' ) );
		}
	}

	/**
	 * On this site, do what activation does once per network deactivation newer than this site's mark.
	 * Called from our screen, our WP-CLI commands and the daily-check hook; never from a front-end request.
	 */
	public static function catch_up(): void {
		if ( ! is_multisite() || self::cleaned() ) {
			return;
		}
		$at = (string) get_site_option( self::DEACTIVATED_OPTION, '' );
		if ( '' === $at ) {
			return;
		}
		$state = json_decode( (string) get_option( self::STATE_OPTION, '' ), true );
		$mark  = is_array( $state ) && isset( $state['caught_up_at'] ) ? (string) $state['caught_up_at'] : '';
		if ( $at <= $mark ) {
			return;
		}
		if ( self::table_exists() ) {
			self::recount_and_stop();
		}
		Jobs::unschedule( DailyJob::HOOK );
		self::set_state( 'caught_up_at', $at );
	}

	/**
	 * Whether `cleanup --network` removed this network's data (SPEC §14).
	 */
	public static function cleaned(): bool {
		return is_multisite() && (bool) get_site_option( self::CLEANED_OPTION );
	}

	/**
	 * The line shown where the plugin has nothing to do because its data was removed.
	 */
	public static function cleaned_text(): string {
		return "This plugin's data was removed from the network. Delete the plugin, or deactivate and activate it to start again";
	}

	/**
	 * Make sure this site has its table at the current version.
	 *
	 * @return bool False when the table is missing after trying; the reason is in `perftitle_state`.
	 */
	public static function ensure(): bool {
		if ( self::cleaned() ) {
			return false;
		}
		return self::table_ready() || self::migrate();
	}

	/**
	 * Whether the table is built and at the current schema version. No query: a stored version that is
	 * behind means the upgrade has not run, so ensure() must migrate rather than trust the table.
	 */
	public static function table_ready(): bool {
		return (int) get_option( self::VERSION_OPTION, 0 ) >= self::DB_VERSION;
	}

	/**
	 * Run each numbered step above the stored version, in order. Running it again changes nothing.
	 *
	 * @return bool Whether the table exists afterwards.
	 */
	public static function migrate(): bool {
		$stored = (int) get_option( self::VERSION_OPTION, 0 );
		if ( $stored >= self::DB_VERSION && self::table_exists() ) {
			return true;
		}
		// The stored version says done but the table is gone: start again.
		$from = self::table_exists() ? $stored : 0;
		for ( $step = $from + 1; $step <= self::DB_VERSION; $step++ ) {
			if ( ! self::run_step( $step ) ) {
				return false;
			}
			update_option( self::VERSION_OPTION, $step, true );
		}
		self::set_state( 'table_error', null );
		return true;
	}

	/**
	 * Create the table on a site added to the network.
	 *
	 * @param WP_Site $site The new site.
	 */
	public static function on_new_site( WP_Site $site ): void {
		if ( self::cleaned() ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		self::ensure();
		restore_current_blog();
	}

	/**
	 * Drop the table of a site being deleted.
	 *
	 * @param WP_Site $site The site.
	 */
	public static function on_removed_site( WP_Site $site ): void {
		global $wpdb;
		switch_to_blog( (int) $site->blog_id );
		$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( self::table() ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our own table name.
		Tests::forget();
		restore_current_blog();
	}

	/**
	 * Uninstall: this site, or every site of a network 100 at a time. With `perftitle_cleaned` set,
	 * `cleanup --network` already did the walk. No time limit of our own (SPEC §14).
	 */
	public static function uninstall(): void {
		if ( ! is_multisite() ) {
			self::uninstall_site();
			return;
		}
		if ( ! get_site_option( self::CLEANED_OPTION ) ) {
			for ( $offset = 0; ; $offset += 100 ) {
				$ids = get_sites(
					array(
						'fields' => 'ids',
						'number' => 100,
						'offset' => $offset,
					)
				);
				if ( ! $ids ) {
					break;
				}
				foreach ( $ids as $id ) {
					switch_to_blog( (int) $id );
					self::uninstall_site();
					restore_current_blog();
				}
			}
		}
		delete_site_option( self::CLEANED_OPTION );
		delete_site_option( 'perftitle_deactivated_at' );
	}

	/**
	 * Remove this site's data. The Google key, its token and the schedule go always; with "Keep data"
	 * the table, the post and term meta (titles and descriptions) and the options in KEPT_OPTIONS stay (SPEC §9, §14; Must never 8).
	 */
	public static function uninstall_site(): void {
		global $wpdb;
		$keep = (bool) get_option( self::KEEP_DATA_OPTION );
		foreach ( array( 'perftitle_google_key', 'perftitle_google_property', self::STATE_OPTION, self::KEEP_DATA_OPTION ) as $option ) {
			delete_option( $option );
		}
		delete_transient( 'perftitle_google_token' );
		wp_unschedule_hook( 'perftitle_daily_check' );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), 'perftitle' );
		}
		Jobs::forget_group();
		if ( ! $keep ) {
			$quiet = $wpdb->suppress_errors( true );
			$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( self::table() ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our own table name.
			Tests::forget();
			$wpdb->suppress_errors( $quiet );
			delete_post_meta_by_key( Store::META_KEY );
			delete_post_meta_by_key( Store::DESCRIPTION_KEY );
			delete_metadata( 'term', 0, Store::META_KEY, '', true );
		}
		$kept = $keep ? self::KEPT_OPTIONS : array();
		foreach ( array( 'perftitle_', '_transient_perftitle_', '_transient_timeout_perftitle_' ) as $prefix ) {
			self::delete_options_starting( $prefix, $kept );
		}
	}

	/**
	 * Delete every option of this site whose name starts with the prefix, except the listed ones. Each
	 * goes through delete_option so a persistent object cache forgets it too.
	 *
	 * @param string   $prefix Name prefix.
	 * @param string[] $except Names to keep.
	 */
	private static function delete_options_starting( string $prefix, array $except ): void {
		global $wpdb;
		$sql   = $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' );
		$names = $wpdb->get_col( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Prepared above; uninstall only.
		foreach ( array_diff( (array) $names, $except ) as $name ) {
			delete_option( (string) $name );
		}
	}

	/**
	 * Whether this site's table can be read.
	 */
	public static function table_exists(): bool {
		return Tests::memo( 'table ' . self::table(), array( self::class, 'probe_table' ) );
	}

	/**
	 * The query behind table_exists(), run once a request (Tests::forget() clears it).
	 */
	public static function probe_table(): bool {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		// SHOW TABLES would miss the temporary tables the test suite uses.
		$result = $wpdb->query( 'SELECT 1 FROM `' . esc_sql( self::table() ) . '` LIMIT 0' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our own table name.
		$wpdb->suppress_errors( $quiet );
		return false !== $result;
	}

	/**
	 * One migration step.
	 *
	 * @param int $step Step number.
	 */
	private static function run_step( int $step ): bool {
		if ( 1 === $step ) {
			return self::create_table();
		}
		if ( 2 === $step ) {
			return self::add_columns();
		}
		return true;
	}

	/**
	 * Step 2, the v0.3 columns: add each one the table lacks (a fresh step 1 already has them all).
	 * Existing rows take the column's default.
	 */
	private static function add_columns(): bool {
		global $wpdb;
		$table = esc_sql( self::table() );
		foreach ( self::V03_COLUMNS as $name => $add ) {
			$quiet = $wpdb->suppress_errors( true );
			$found = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM `{$table}` LIKE %s", $wpdb->esc_like( $name ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table name.
			$added = null !== $found || false !== $wpdb->query( "ALTER TABLE `{$table}` " . $add ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Our own table; the SQL is the constant above.
			$error = is_string( $wpdb->last_error ) ? $wpdb->last_error : '';
			$wpdb->suppress_errors( $quiet );
			if ( ! $added ) {
				self::record_table_error( '' !== $error ? $error : 'The table could not be upgraded.' );
				return false;
			}
		}
		return true;
	}

	/**
	 * Store why the table could not be created or upgraded, for the F8 notice.
	 *
	 * @param string $message The database's reason.
	 */
	private static function record_table_error( string $message ): void {
		self::set_state(
			'table_error',
			array(
				'message' => $message,
				'time'    => Periods::now()->format( 'Y-m-d H:i:s' ),
			)
		);
	}

	/**
	 * Step 1: create the table with dbDelta and check it is there.
	 */
	private static function create_table(): bool {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$quiet = $wpdb->suppress_errors( true );
		$wpdb->flush();
		dbDelta( self::schema() );
		Tests::forget();
		$error = is_string( $wpdb->last_error ) ? $wpdb->last_error : '';
		$wpdb->suppress_errors( $quiet );

		if ( self::table_exists() ) {
			return true;
		}
		self::record_table_error( '' !== $error ? $error : 'The table could not be created.' );
		return false;
	}

	/**
	 * The F8 text for a table that could not be created, with the database's reason.
	 */
	public static function table_error_text(): string {
		$state = json_decode( (string) get_option( self::STATE_OPTION, '' ), true );
		$why   = is_array( $state ) && isset( $state['table_error']['message'] ) ? (string) $state['table_error']['message'] : '';
		return "The plugin's table could not be created: " . $why;
	}

	/**
	 * The CREATE TABLE statement (SPEC §9), in dbDelta's format.
	 */
	private static function schema(): string {
		global $wpdb;
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		return "CREATE TABLE {$table} (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  post_id BIGINT UNSIGNED NOT NULL,
  object_type VARCHAR(8) NOT NULL DEFAULT 'post',
  kind VARCHAR(12) NOT NULL DEFAULT 'title',
  url TEXT NOT NULL,
  original_title TEXT NOT NULL,
  test_title VARCHAR(255) NOT NULL,
  prior_test_id BIGINT UNSIGNED NULL DEFAULT NULL,
  length_days TINYINT UNSIGNED NOT NULL,
  state VARCHAR(12) NOT NULL,
  stop_reason VARCHAR(12) NULL DEFAULT NULL,
  decision VARCHAR(8) NOT NULL DEFAULT '',
  applied TINYINT(1) NOT NULL DEFAULT 0,
  verdict VARCHAR(16) NULL DEFAULT NULL,
  started_at DATETIME NOT NULL,
  seen_at DATETIME NULL DEFAULT NULL,
  crawl_at DATETIME NULL DEFAULT NULL,
  finished_at DATETIME NULL DEFAULT NULL,
  decided_at DATETIME NULL DEFAULT NULL,
  last_checked DATETIME NULL DEFAULT NULL,
  baseline_start DATE NOT NULL,
  baseline_end DATE NOT NULL,
  test_start DATE NULL DEFAULT NULL,
  test_end DATE NULL DEFAULT NULL,
  page_base_clicks INT UNSIGNED NULL DEFAULT NULL,
  page_base_impr INT UNSIGNED NULL DEFAULT NULL,
  page_test_clicks INT UNSIGNED NULL DEFAULT NULL,
  page_test_impr INT UNSIGNED NULL DEFAULT NULL,
  rest_base_clicks BIGINT UNSIGNED NULL DEFAULT NULL,
  rest_base_impr BIGINT UNSIGNED NULL DEFAULT NULL,
  rest_test_clicks BIGINT UNSIGNED NULL DEFAULT NULL,
  rest_test_impr BIGINT UNSIGNED NULL DEFAULT NULL,
  page_base_pos DECIMAL(6,2) NULL DEFAULT NULL,
  page_test_pos DECIMAL(6,2) NULL DEFAULT NULL,
  diff DECIMAL(7,4) NULL DEFAULT NULL,
  diff_low DECIMAL(7,4) NULL DEFAULT NULL,
  diff_high DECIMAL(7,4) NULL DEFAULT NULL,
  inspect_link TEXT NULL DEFAULT NULL,
  found_title TEXT NULL DEFAULT NULL,
  last_error VARCHAR(255) NULL DEFAULT NULL,
  fail_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY state (state),
  KEY post_id (post_id),
  KEY decision (decision),
  KEY applied (applied),
  KEY started_at (started_at)
) {$charset};";
	}

	/**
	 * Set or (with null) remove one key of the run-state option, a JSON object kept out of autoload.
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Value, or null to remove.
	 */
	public static function set_state( string $key, $value ): void {
		$state = json_decode( (string) get_option( self::STATE_OPTION, '' ), true );
		$state = is_array( $state ) ? $state : array();
		if ( null === $value ) {
			if ( ! array_key_exists( $key, $state ) ) {
				return;
			}
			unset( $state[ $key ] );
		} else {
			$state[ $key ] = $value;
		}
		update_option( self::STATE_OPTION, wp_json_encode( (object) $state ), false );
	}
}

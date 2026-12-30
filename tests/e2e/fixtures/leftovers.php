<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user, post and term meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\SeoTitleTesting
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perftitle_like  = '%' . $wpdb->esc_like( 'perftitle' ) . '%';
$perftitle_found = array();
$perftitle_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perftitle_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perftitle_found[] = $where . ':' . $name;
	}
};

$perftitle_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perftitle_sites as $perftitle_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perftitle_site );
	}
	$perftitle_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perftitle_like ) );
	$perftitle_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perftitle_like ) );
	$perftitle_scan( 'termmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $perftitle_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perftitle_hooks ) {
		foreach ( array_keys( (array) $perftitle_hooks ) as $perftitle_hook ) {
			if ( false !== strpos( (string) $perftitle_hook, 'perftitle' ) ) {
				$perftitle_found[] = 'cron:' . $perftitle_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perftitle_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perftitle' ) . '%' ) );
	$perftitle_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perftitle_groups ) ) ) ) {
		$perftitle_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perftitle_groups} WHERE slug LIKE %s", $perftitle_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perftitle_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perftitle_like ) );
}
$perftitle_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perftitle_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perftitle*' ) as $perftitle_path ) {
	$perftitle_found[] = 'uploads:' . basename( (string) $perftitle_path );
}

$perftitle_found = array_values( array_unique( $perftitle_found ) );
sort( $perftitle_found );
echo wp_json_encode( $perftitle_found );

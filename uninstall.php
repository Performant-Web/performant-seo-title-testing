<?php
/**
 * Uninstall: drops the table, the log, every option and transient, the post meta `_perftitle_title`
 * and the scheduled jobs, on every site (SPEC §14). The "Keep data" choice arrives with its screen (F8).
 *
 * @package Performant\SeoTitleTesting
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! function_exists( 'perftitle_uninstall_site' ) ) {
	/**
	 * Remove what the plugin stored on the current site. Every step can be repeated harmlessly.
	 *
	 * @return void
	 */
	function perftitle_uninstall_site() {
		global $wpdb;

		$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $wpdb->prefix . 'perftitle_tests' ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Our own table.

		// Options, locks and transients (and their timeouts): all start with our prefix.
		$names = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Uninstall, once.
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( 'perftitle_' ) . '%',
				$wpdb->esc_like( '_transient_perftitle_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_perftitle_' ) . '%'
			)
		);
		foreach ( (array) $names as $name ) {
			delete_option( $name );
		}

		delete_post_meta_by_key( '_perftitle_title' );

		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), 'perftitle' );
		}
		wp_cache_delete( 'cron', 'options' );
		foreach ( (array) _get_cron_array() as $hooks ) {
			foreach ( array_keys( (array) $hooks ) as $hook ) {
				if ( 0 === strpos( (string) $hook, 'perftitle' ) ) {
					wp_unschedule_hook( $hook );
				}
			}
		}
	}
}

if ( is_multisite() ) {
	// 100 sites at a time; nothing here changes the list, so the offset is safe.
	$perftitle_offset = 0;
	$perftitle_more   = true;
	while ( $perftitle_more ) {
		$perftitle_sites = get_sites(
			array(
				'fields' => 'ids',
				'number' => 100,
				'offset' => $perftitle_offset,
			)
		);
		foreach ( $perftitle_sites as $perftitle_site ) {
			switch_to_blog( (int) $perftitle_site );
			perftitle_uninstall_site();
			restore_current_blog();
		}
		$perftitle_offset += 100;
		$perftitle_more    = 100 === count( $perftitle_sites );
	}

	delete_site_option( 'perftitle_deactivated_at' );
	delete_site_option( 'perftitle_cleaned' );
} else {
	perftitle_uninstall_site();
}

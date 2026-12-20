<?php
/**
 * Uninstall: remove the plugin's data on this site, or on every site of a network, honouring each
 * site's "Keep data" (SPEC §14). The work is in Lifecycle::uninstall().
 *
 * @package Performant\SeoTitleTesting
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// The plugin never ran below PHP 8.0, so it stored nothing there.
if ( version_compare( PHP_VERSION, '8.0', '<' ) ) {
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\SeoTitleTesting\Autoloader::register( __DIR__ . '/src' );

// The plugin's files are going: a failure is not retried and shows nothing (SPEC §14).
try {
	Performant\SeoTitleTesting\Lifecycle::uninstall();
} catch ( Throwable $perftitle_error ) {
	unset( $perftitle_error );
}

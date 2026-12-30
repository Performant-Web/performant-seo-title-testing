<?php
/**
 * Plugin entry point.
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * The capability that may use the plugin.
	 */
	public static function capability(): string {
		return (string) apply_filters( 'perftitle_capability', 'manage_options' );
	}

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		Lifecycle::register();
		Title\Override::register();
		Core\Jobs::register_hooks();
		Jobs\DailyJob::register();
		Mail\Finished::register();
		Rest::register();
		Admin\Screen::register();
		if ( is_admin() ) {
			add_filter( 'debug_information', array( Status::class, 'site_health' ) );
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'performant-title', Cli::class );
		}
		add_action( 'deleted_post', array( Tests::class, 'on_deleted_post' ) );
		add_action( 'delete_term', array( Tests::class, 'on_delete_term' ), 10, 1 );

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perftitle_loaded' );
	}
}

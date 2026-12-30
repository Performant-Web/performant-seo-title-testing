<?php
/**
 * Tools → SEO Title Testing: the Tests and Google tabs (SPEC §8 F8, F1, §9).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Admin;

use Performant\SeoTitleTesting\ChangeLog;
use Performant\SeoTitleTesting\Google\Credentials;
use Performant\SeoTitleTesting\Google\Property;
use Performant\SeoTitleTesting\Lifecycle;
use Performant\SeoTitleTesting\Mail\Finished;
use Performant\SeoTitleTesting\Plugin;
use Performant\SeoTitleTesting\Status;
use Performant\SeoTitleTesting\Tests;

/**
 * The one submenu, with two tabs: Tests (the New test form, the list, a test's panel) and Google (F1).
 * Everything is rendered by the server from stored data; the script only calls the REST routes and reloads.
 */
final class Screen {

	public const SLUG = 'performant-seo-title-testing';

	/**
	 * The screen's hook suffix, once the menu is added.
	 *
	 * @var string
	 */
	private static string $hook = '';

	/**
	 * Hook the menu and the assets.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Add Tools → SEO Title Testing.
	 */
	public static function menu(): void {
		$hook       = add_management_page(
			__( 'SEO Title Testing', 'performant-seo-title-testing' ),
			__( 'SEO Title Testing', 'performant-seo-title-testing' ),
			Plugin::capability(),
			self::SLUG,
			array( self::class, 'render' )
		);
		self::$hook = (string) $hook;
	}

	/**
	 * The screen's address.
	 *
	 * @param array<string, scalar> $args Query arguments to add.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( $args, admin_url( 'tools.php?page=' . self::SLUG ) );
	}

	/**
	 * Script and style, on our screen only.
	 *
	 * @param string $hook The admin page's hook suffix.
	 */
	public static function enqueue( $hook ): void {
		if ( '' === self::$hook || self::$hook !== $hook ) {
			return;
		}
		wp_enqueue_style( 'perftitle-screen', plugins_url( 'assets/css/screen.css', PERFTITLE_FILE ), array(), PERFTITLE_VERSION );
		wp_enqueue_script( 'perftitle-screen', plugins_url( 'assets/js/screen.js', PERFTITLE_FILE ), array( 'wp-api-fetch' ), PERFTITLE_VERSION, true );
		wp_enqueue_script( 'perftitle-chart', plugins_url( 'assets/js/chart.js', PERFTITLE_FILE ), array( 'wp-api-fetch', 'perftitle-screen' ), PERFTITLE_VERSION, true );
		$config = array(
			'listUrl'   => self::url(),
			'googleUrl' => self::url( array( 'tab' => 'google' ) ),
			'tooBig'    => __( 'The key file is larger than 16 KB', 'performant-seo-title-testing' ),
			'error'     => __( 'Something went wrong. Try again.', 'performant-seo-title-testing' ),
			'copied'    => __( 'Copied', 'performant-seo-title-testing' ),
			/* translators: 1: 14 or 28, 2: a number of clicks, 3: a number of impressions. */
			'last'      => __( 'Last %1$d days: %2$s clicks, %3$s impressions', 'performant-seo-title-testing' ),
			/* translators: %s: the reason. */
			'noNums'    => __( 'Search Console numbers unavailable: %s', 'performant-seo-title-testing' ),
			/* translators: 1: a number of clicks, 2: 14 or 28. */
			'unlikely'  => __( 'This page had %1$s clicks in the last %2$d days. A result needs at least 10 clicks in each period, so this test is unlikely to say anything.', 'performant-seo-title-testing' ),
			'looking'   => __( 'Looking…', 'performant-seo-title-testing' ),
			'findPages' => __( 'Find pages', 'performant-seo-title-testing' ),
			'findIntro' => __( 'The pages of this site with the most clicks in the last 28 days, as Search Console reports them. This is not a list of pages to change.', 'performant-seo-title-testing' ),
			'findNone'  => __( 'Search Console has no page numbers for the last 28 days.', 'performant-seo-title-testing' ),
			/* translators: %d: how many pages Search Console listed. */
			'findSome'  => __( 'None of the %d pages Search Console listed is a published post or page this plugin can test.', 'performant-seo-title-testing' ),
			'colPage'   => __( 'Page', 'performant-seo-title-testing' ),
			'colClicks' => __( 'Clicks', 'performant-seo-title-testing' ),
			'colImpr'   => __( 'Impressions', 'performant-seo-title-testing' ),
			'usePage'   => __( 'Use this page', 'performant-seo-title-testing' ),
		);
		wp_add_inline_script( 'perftitle-screen', 'window.perftitleScreen = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * Draw the screen.
	 */
	public static function render(): void {
		self::prime_options();
		Lifecycle::catch_up();
		echo '<div class="wrap perftitle-wrap"><h1>' . esc_html__( 'SEO Title Testing', 'performant-seo-title-testing' ) . '</h1>';
		if ( Lifecycle::cleaned() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( Lifecycle::cleaned_text() ) . '</p></div></div>';
			return;
		}
		self::render_body();
		self::render_foot();
		echo '</div>';
	}

	/**
	 * Load the options of ours that are not autoloaded in one query each (SPEC §10's budget).
	 *
	 * Missing ones are cached as missing, so a later get_option() costs nothing.
	 */
	private static function prime_options(): void {
		wp_prime_option_caches(
			array(
				Lifecycle::KEEP_DATA_OPTION,
				Finished::OPTION,
				\Performant\SeoTitleTesting\Core\Events::OPTION,
				Lifecycle::STATE_OPTION,
				Lifecycle::VERSION_OPTION,
				\Performant\SeoTitleTesting\Google\Property::KEY_OPTION,
				\Performant\SeoTitleTesting\Google\Property::PROPERTY_OPTION,
			)
		);
		if ( is_multisite() ) {
			wp_prime_network_option_caches( null, array( Lifecycle::CLEANED_OPTION, Lifecycle::DEACTIVATED_OPTION ) );
		}
	}

	/**
	 * The status header, the tabs and the tab's content.
	 */
	private static function render_body(): void {
		$ensured = Lifecycle::ensure();
		self::render_status();
		if ( ! $ensured ) {
			return;
		}
		$tab = self::tab();
		self::render_tabs( $tab );
		if ( 'google' === $tab ) {
			self::render_google();
			return;
		}
		if ( 'log' === $tab ) {
			self::render_log();
			return;
		}
		$id  = isset( $_GET['test'] ) ? absint( $_GET['test'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A read-only view.
		$row = $id ? Tests::get( $id ) : null;
		if ( $row ) {
			Panel::render( $row );
		} else {
			self::render_list();
		}
	}

	/**
	 * The foot of every tab: the Keep data box and Copy diagnostics (F8, CORE C8). Works without JavaScript but for saving the box.
	 */
	private static function render_foot(): void {
		?>
		<hr>
		<div class="perftitle-foot" data-perftitle-foot>
			<p>
				<label><input type="checkbox" data-perftitle-keep <?php checked( '1', (string) get_option( Lifecycle::KEEP_DATA_OPTION, '0' ) ); ?>> <?php esc_html_e( 'Keep data when the plugin is deleted', 'performant-seo-title-testing' ); ?></label>
				<span data-perftitle-saved hidden><?php esc_html_e( 'Saved.', 'performant-seo-title-testing' ); ?></span>
			</p>
			<p class="description"><?php esc_html_e( 'Deleting or deactivating the plugin removes its titles from your pages: each page goes back to the title your SEO plugin or WordPress gives it', 'performant-seo-title-testing' ); ?></p>
			<div class="notice notice-error inline" data-perftitle-foot-notice hidden><p></p></div>
			<h2><?php esc_html_e( 'Copy diagnostics', 'performant-seo-title-testing' ); ?></h2>
			<p>
				<label class="screen-reader-text" for="perftitle-diagnostics"><?php esc_html_e( 'Diagnostics', 'performant-seo-title-testing' ); ?></label>
				<textarea id="perftitle-diagnostics" class="large-text code" rows="12" readonly><?php echo esc_textarea( Status::diagnostics_text() ); ?></textarea>
			</p>
			<p><button type="button" class="button" data-perftitle-copy-field="perftitle-diagnostics"><?php esc_html_e( 'Copy', 'performant-seo-title-testing' ); ?></button></p>
		</div>
		<?php
	}

	/**
	 * The status header (F8), above the tabs: WordPress's own notice, one line.
	 */
	private static function render_status(): void {
		$header  = Status::header();
		$classes = array(
			'red'   => 'notice-error',
			'amber' => 'notice-warning',
			'green' => 'notice-success',
			'grey'  => '',
		);
		$text    = $header['empty']
			? wp_kses( Status::empty_text( '<span data-perftitle-days>14</span>' ), array( 'span' => array( 'data-perftitle-days' => true ) ) )
			: esc_html( $header['text'] );
		printf(
			'<div class="notice %1$s inline" data-perftitle-status="%2$s"><p>%3$s</p>%4$s</div>',
			esc_attr( $classes[ $header['colour'] ] ?? '' ),
			esc_attr( $header['condition'] ),
			$text, // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped above.
			self::status_action( $header ) // phpcs:ignore WordPress.Security.EscapeOutput -- Built with esc_*.
		);
	}

	/**
	 * The link or button that goes with a status line, or an empty string.
	 *
	 * @param array<string, mixed> $header Status::header().
	 */
	private static function status_action( array $header ): string {
		switch ( $header['condition'] ) {
			case 'google-403':
				return sprintf( '<p><a href="%s">%s</a></p>', esc_url( self::url( array( 'tab' => 'google' ) ) ), esc_html__( 'Open the Google tab', 'performant-seo-title-testing' ) );
			case 'stopped':
			case 'finished':
				return sprintf( '<p><a href="%s">%s</a></p>', esc_url( self::url( array( 'test' => (int) $header['test_id'] ) ) ), esc_html__( 'Open the test', 'performant-seo-title-testing' ) );
			case 'failing':
				return sprintf(
					'<p><button type="button" class="button" data-perftitle-check>%s</button> <span data-perftitle-checking hidden>%s <button type="button" class="button-link" data-perftitle-cancel>%s</button></span></p><div class="perftitle-error" data-perftitle-notice hidden><p></p></div>',
					esc_html__( 'Check now', 'performant-seo-title-testing' ),
					esc_html__( 'Checking…', 'performant-seo-title-testing' ),
					esc_html__( 'Cancel', 'performant-seo-title-testing' )
				);
		}
		return '';
	}

	/**
	 * The tab asked for: `google` or `log`, or `tests` for anything else.
	 */
	private static function tab(): string {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A read-only view.
		return in_array( $tab, array( 'google', 'log' ), true ) ? $tab : 'tests';
	}

	/**
	 * The tab bar.
	 *
	 * @param string $current The tab shown.
	 */
	private static function render_tabs( string $current ): void {
		$tabs = array(
			'tests'  => __( 'Tests', 'performant-seo-title-testing' ),
			'google' => __( 'Google', 'performant-seo-title-testing' ),
			'log'    => __( 'Log', 'performant-seo-title-testing' ),
		);
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $label ) {
			printf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
				esc_url( 'tests' === $key ? self::url() : self::url( array( 'tab' => $key ) ) ),
				$current === $key ? ' nav-tab-active' : '',
				$current === $key ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';
	}

	/**
	 * The Google tab (F1), read from stored data only: nothing here asks Google.
	 */
	private static function render_google(): void {
		$perftitle_view = array(
			'openssl'  => Credentials::openssl_available(),
			'state'    => Property::state(),
			'email'    => Credentials::email(),
			'property' => (string) get_option( Property::PROPERTY_OPTION, '' ),
			'step4'    => Property::step4(),
			'home'     => home_url(),
			'confirm'  => self::disconnect_confirm(),
		);
		require __DIR__ . '/views/google.php';
	}

	/**
	 * The Log tab (F7): the title changes, newest first, read from the event log only.
	 */
	private static function render_log(): void {
		$table = new ChangeLog();
		$table->prepare_items();
		$table->display();
	}

	/**
	 * The question Disconnect asks when a test is running, or an empty string.
	 */
	private static function disconnect_confirm(): string {
		$test = Tests::running();
		if ( ! $test ) {
			return '';
		}
		return sprintf(
			/* translators: 1: a test's number, 2: a page address. */
			__( 'Disconnect Google? Test #%1$d on %2$s stops now, and its test title stays on the page until you keep it or restore the original.', 'performant-seo-title-testing' ),
			(int) $test['id'],
			(string) $test['url']
		);
	}

	/**
	 * The empty state or the list, with the form above.
	 */
	private static function render_list(): void {
		$table = new TestsTable();
		$table->prepare_items();
		self::render_form();
		self::render_email();
		if ( $table->has_any() ) {
			$table->views();
			$table->display();
		}
	}

	/**
	 * The New test form (F2). It needs JavaScript: the REST routes are the only way to start.
	 */
	private static function render_form(): void {
		?>
		<h2><?php esc_html_e( 'New test', 'performant-seo-title-testing' ); ?></h2>
		<noscript><p><?php esc_html_e( 'This form needs JavaScript.', 'performant-seo-title-testing' ); ?></p></noscript>
		<form id="perftitle-form" class="perftitle-form" method="post" action="" hidden>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="perftitle-page"><?php esc_html_e( 'Page address or post ID', 'performant-seo-title-testing' ); ?></label></th>
					<td><input type="text" id="perftitle-page" class="regular-text" autocomplete="off"></td>
				</tr>
				<tr>
					<th scope="row"><label for="perftitle-title"><?php esc_html_e( 'Test title', 'performant-seo-title-testing' ); ?></label></th>
					<td><input type="text" id="perftitle-title" class="large-text" maxlength="255" autocomplete="off"></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Length', 'performant-seo-title-testing' ); ?></th>
					<td>
						<label><input type="radio" name="perftitle-days" value="14" checked> <?php esc_html_e( '14 days', 'performant-seo-title-testing' ); ?></label>
						<label><input type="radio" name="perftitle-days" value="28"> <?php esc_html_e( '28 days', 'performant-seo-title-testing' ); ?></label>
					</td>
				</tr>
			</table>
			<p>
				<button type="button" class="button" data-perftitle-check><?php esc_html_e( 'Check page', 'performant-seo-title-testing' ); ?></button>
				<?php if ( Property::is_connected() ) : ?>
					<button type="button" class="button button-primary" data-perftitle-start hidden><?php esc_html_e( 'Start test', 'performant-seo-title-testing' ); ?></button>
				<?php else : ?>
					<span class="perftitle-connect" data-perftitle-start-blocked hidden><a href="<?php echo esc_url( self::url( array( 'tab' => 'google' ) ) ); ?>"><?php esc_html_e( 'Connect Search Console first', 'performant-seo-title-testing' ); ?></a></span>
				<?php endif; ?>
			</p>
			<p data-perftitle-original hidden></p>
			<p data-perftitle-numbers hidden></p>
			<p data-perftitle-unlikely hidden></p>
			<div class="notice notice-error inline" data-perftitle-notice hidden><p></p></div>
		</form>
		<?php
		self::render_find();
	}

	/**
	 * The "Email me when a test finishes" box (SPEC §7, v0.3), off by default. Saving it needs JavaScript, like Keep data.
	 */
	private static function render_email(): void {
		$to = (string) get_option( 'admin_email', '' );
		?>
		<div class="perftitle-email">
			<p>
				<label><input type="checkbox" data-perftitle-email <?php checked( Finished::enabled() ); ?>> <?php esc_html_e( 'Email me when a test finishes', 'performant-seo-title-testing' ); ?></label>
				<span data-perftitle-email-saved hidden><?php esc_html_e( 'Saved.', 'performant-seo-title-testing' ); ?></span>
			</p>
			<p class="description">
				<?php
				if ( '' === $to ) {
					esc_html_e( 'Your site has no administrator email address, so no email can be sent.', 'performant-seo-title-testing' );
				} else {
					/* translators: %s: the site's administrator email address. */
					echo esc_html( sprintf( __( 'Sent to %s when a result is ready: the verdict and a link, nothing else.', 'performant-seo-title-testing' ), $to ) );
				}
				?>
			</p>
			<div class="notice notice-error inline" data-perftitle-email-notice hidden><p></p></div>
		</div>
		<?php
	}

	/**
	 * The Find pages block (F10), only when connected. Hidden until the script shows it, like the form.
	 */
	private static function render_find(): void {
		if ( ! Property::is_connected() ) {
			return;
		}
		?>
		<div class="perftitle-find" data-perftitle-find hidden>
			<p><button type="button" class="button" data-perftitle-find-button><?php esc_html_e( 'Find pages', 'performant-seo-title-testing' ); ?></button></p>
			<div class="notice notice-error inline" data-perftitle-find-notice hidden><p></p></div>
			<div data-perftitle-find-result></div>
		</div>
		<?php
	}
}

<?php
/**
 * The Google tab's markup (SPEC §8 F1). Markup only: `Screen::render_google()` gathers `$perftitle_view`
 * from stored data. The key, the private key and the token are never here; the only identity is client_email.
 *
 * @package Performant\SeoTitleTesting
 *
 * @var array{openssl: bool, state: string, email: string, property: string, step4: array<string, mixed>|null, home: string, confirm: string} $perftitle_view
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$perftitle_step4 = is_array( $perftitle_view['step4'] ) ? $perftitle_view['step4'] : array();
$perftitle_code  = (string) ( $perftitle_step4['code'] ?? '' );
?>
<div class="perftitle-google" data-perftitle-google>
<?php if ( ! $perftitle_view['openssl'] ) : ?>
	<p><?php esc_html_e( "PHP's openssl extension is missing, so this site can't sign in to Google. Ask your host to enable it.", 'performant-seo-title-testing' ); ?></p>
<?php elseif ( 'no_key' === $perftitle_view['state'] ) : ?>
	<h2><?php esc_html_e( 'Connect Search Console', 'performant-seo-title-testing' ); ?></h2>
	<ol>
		<li><?php esc_html_e( 'In the Google Cloud console, create a project or choose one.', 'performant-seo-title-testing' ); ?></li>
		<li><?php esc_html_e( 'APIs & Services → Library: find Google Search Console API and press Enable.', 'performant-seo-title-testing' ); ?></li>
		<li><?php esc_html_e( 'IAM & Admin → Service accounts → Create service account. No roles are needed.', 'performant-seo-title-testing' ); ?></li>
		<li><?php esc_html_e( 'Open the new account → Keys → Add key → Create new key → JSON. A file downloads.', 'performant-seo-title-testing' ); ?></li>
		<li><?php esc_html_e( "In Search Console, open your property → Settings → Users and permissions → Add user: paste the account's address (it ends in .iam.gserviceaccount.com) and choose Full.", 'performant-seo-title-testing' ); ?></li>
		<li><?php esc_html_e( "Paste the file's contents below, or choose the file, and press Connect.", 'performant-seo-title-testing' ); ?></li>
	</ol>
	<noscript><p><?php esc_html_e( 'This form needs JavaScript.', 'performant-seo-title-testing' ); ?></p></noscript>
	<form class="perftitle-key-form" data-perftitle-key-form method="post" action="">
		<p>
			<label for="perftitle-key"><?php esc_html_e( 'Key file contents', 'performant-seo-title-testing' ); ?></label><br>
			<textarea id="perftitle-key" class="large-text code" rows="8" autocomplete="off" spellcheck="false"></textarea>
		</p>
		<p>
			<label for="perftitle-key-file"><?php esc_html_e( 'Or choose the key file', 'performant-seo-title-testing' ); ?></label><br>
			<input type="file" id="perftitle-key-file" accept=".json,application/json">
		</p>
		<p>
			<button type="button" class="button button-primary" data-perftitle-connect><?php esc_html_e( 'Connect', 'performant-seo-title-testing' ); ?></button>
			<span class="perftitle-google-error" data-perftitle-google-error role="alert"></span>
		</p>
	</form>
<?php else : ?>
	<?php if ( 'connected' === $perftitle_view['state'] ) : ?>
		<p>
			<?php
			/* translators: 1: the service account's address, 2: a Search Console property. */
			echo esc_html( sprintf( __( 'Connected as %1$s to %2$s', 'performant-seo-title-testing' ), $perftitle_view['email'], $perftitle_view['property'] ) );
			?>
		</p>
	<?php else : ?>
		<p>
			<?php
			/* translators: %s: the service account's address. */
			echo esc_html( sprintf( __( 'Key saved for %s.', 'performant-seo-title-testing' ), $perftitle_view['email'] ) );
			?>
		</p>
		<?php if ( 'none' === $perftitle_code ) : ?>
			<p>
				<?php
				/* translators: 1: the site's home URL, 2: the service account's address. */
				echo esc_html( sprintf( __( "This key can't see a Search Console property for %1\$s. In Search Console → Settings → Users and permissions, add %2\$s.", 'performant-seo-title-testing' ), (string) ( $perftitle_step4['home'] ?? $perftitle_view['home'] ), $perftitle_view['email'] ) );
				?>
			</p>
		<?php elseif ( 'api_disabled' === $perftitle_code ) : ?>
			<p><?php esc_html_e( 'The Search Console API is not switched on in your Google project', 'performant-seo-title-testing' ); ?></p>
		<?php elseif ( 'unreachable' === $perftitle_code ) : ?>
			<p>
				<?php
				/* translators: %s: an error code or an HTTP status. */
				echo esc_html( sprintf( __( 'Could not reach Google: %s', 'performant-seo-title-testing' ), (string) ( $perftitle_step4['error'] ?? '' ) ) );
				?>
			</p>
		<?php elseif ( 'pick' === $perftitle_code ) : ?>
			<fieldset data-perftitle-pick>
				<legend><?php esc_html_e( 'More than one Search Console property matches this site. Choose one:', 'performant-seo-title-testing' ); ?></legend>
				<?php foreach ( (array) ( $perftitle_step4['properties'] ?? array() ) as $perftitle_site ) : ?>
					<label class="perftitle-pick"><input type="radio" name="perftitle-site" value="<?php echo esc_attr( (string) $perftitle_site ); ?>"> <?php echo esc_html( (string) $perftitle_site ); ?></label><br>
				<?php endforeach; ?>
				<p><button type="button" class="button button-primary" data-perftitle-use><?php esc_html_e( 'Use this property', 'performant-seo-title-testing' ); ?></button></p>
			</fieldset>
		<?php endif; ?>
	<?php endif; ?>
	<p>
		<?php if ( 'key_saved' === $perftitle_view['state'] ) : ?>
			<button type="button" class="button" data-perftitle-retry><?php esc_html_e( 'Retry', 'performant-seo-title-testing' ); ?></button>
		<?php endif; ?>
		<button type="button" class="button" data-perftitle-disconnect<?php echo '' !== $perftitle_view['confirm'] ? ' data-confirm="' . esc_attr( $perftitle_view['confirm'] ) . '"' : ''; ?>><?php esc_html_e( 'Disconnect', 'performant-seo-title-testing' ); ?></button>
		<span class="perftitle-google-error" data-perftitle-google-error role="alert"></span>
	</p>
<?php endif; ?>
</div>

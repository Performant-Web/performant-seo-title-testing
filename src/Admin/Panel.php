<?php
/**
 * A test's panel on the screen (SPEC §8 F8, F6).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Admin;

use Performant\SeoTitleTesting\Tests;

/**
 * Server-rendered view of one test: its state, both titles and the buttons its row allows.
 */
final class Panel {

	/**
	 * Draw the panel.
	 *
	 * @param array<string, mixed> $row A test row.
	 */
	public static function render( array $row ): void {
		$id       = (int) $row['id'];
		$headline = Labels::headline( $row );
		printf(
			'<p><a href="%s">&larr; %s</a></p><h2>%s</h2>',
			esc_url( Screen::url() ),
			esc_html__( 'Back to tests', 'performant-seo-title-testing' ),
			/* translators: %d: test id. */
			esc_html( sprintf( __( 'Test #%d', 'performant-seo-title-testing' ), $id ) )
		);
		printf( '<p><strong>%s</strong> %s</p>', esc_html__( 'State:', 'performant-seo-title-testing' ), esc_html( Labels::state( $row ) ) );
		if ( Tests::UNCONFIRMED === $row['state'] ) {
			printf(
				'<p>%s</p>',
				esc_html(
					sprintf(
						/* translators: %s: the title the page shows now. */
						__( "The page still shows '%s'. Either a page cache is serving an old copy (clear the cache for this page), or the theme or another plugin sets the title after this plugin does. Press Check title when it is fixed, or Restore to give up.", 'performant-seo-title-testing' ),
						(string) $row['found_title']
					)
				)
			);
		}
		printf(
			'<table class="widefat striped perftitle-titles"><tbody><tr><th scope="row">%s</th><td>%s</td></tr><tr><th scope="row">%s</th><td>%s</td></tr><tr><th scope="row">%s</th><td>%s</td></tr></tbody></table>',
			esc_html__( 'Page', 'performant-seo-title-testing' ),
			esc_html( $headline ),
			esc_html__( 'Original title', 'performant-seo-title-testing' ),
			esc_html( (string) $row['original_title'] ),
			esc_html__( 'Test title', 'performant-seo-title-testing' ),
			esc_html( (string) $row['test_title'] )
		);
		if ( Tests::KEPT === $row['decision'] && (int) $row['applied'] ) {
			self::kept_note( $row );
		}
		self::buttons( $row, $headline );
	}

	/**
	 * F6's note under a kept title, with Copy and a link to edit the post.
	 *
	 * @param array<string, mixed> $row A test row.
	 */
	private static function kept_note( array $row ): void {
		$edit = get_edit_post_link( (int) $row['post_id'], 'raw' );
		printf(
			'<div class="perftitle-kept"><p>%s</p><p><button type="button" class="button" data-perftitle-copy="%s">%s</button>%s</p></div>',
			esc_html__( "This title is shown while the plugin is active. To make it permanent, copy it into your SEO plugin's title field for this page, then press Stop applying this title.", 'performant-seo-title-testing' ),
			esc_attr( (string) $row['test_title'] ),
			esc_html__( 'Copy', 'performant-seo-title-testing' ),
			$edit ? ' <a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit the page', 'performant-seo-title-testing' ) . '</a>' : ''
		);
	}

	/**
	 * The buttons the row allows (F6), each with the confirmation naming the page and the title it will show.
	 *
	 * @param array<string, mixed> $row      A test row.
	 * @param string               $headline The page's headline.
	 */
	private static function buttons( array $row, string $headline ): void {
		$id       = (int) $row['id'];
		$applied  = (int) $row['applied'];
		$buttons  = array();
		$finished = in_array( $row['state'], array( Tests::FINISHED, Tests::STOPPED ), true );
		if ( $finished && '' === (string) $row['decision'] && $applied ) {
			$buttons[] = array(
				'keep',
				__( 'Keep the test title', 'performant-seo-title-testing' ),
				/* translators: 1: page headline, 2: title. */
				sprintf( __( 'Keep the test title on %1$s? The page keeps showing "%2$s".', 'performant-seo-title-testing' ), $headline, $row['test_title'] ),
			);
		}
		if ( $applied ) {
			$after     = self::title_after_restore( $row );
			$kept      = Tests::KEPT === $row['decision'];
			$buttons[] = array(
				'restore',
				$kept ? __( 'Stop applying this title', 'performant-seo-title-testing' ) : __( 'Restore the original title', 'performant-seo-title-testing' ),
				/* translators: 1: page headline, 2: title. */
				sprintf( __( 'Put the previous title back on %1$s? The page will show "%2$s".', 'performant-seo-title-testing' ), $headline, $after ),
			);
		}
		if ( Tests::can_delete( $row ) ) {
			/* translators: %d: test id. */
			$buttons[] = array( 'delete', __( 'Delete', 'performant-seo-title-testing' ), sprintf( __( "Delete test #%d? Its row is removed; the page's title doesn't change.", 'performant-seo-title-testing' ), $id ) );
		}
		echo '<p class="perftitle-buttons">';
		foreach ( $buttons as $button ) {
			printf(
				'<button type="button" class="button%s" data-perftitle-action="%s" data-id="%d" data-confirm="%s">%s</button> ',
				'delete' === $button[0] ? ' button-link-delete' : '',
				esc_attr( $button[0] ),
				$id, // phpcs:ignore WordPress.Security.EscapeOutput -- An integer, formatted by %d.
				esc_attr( $button[2] ),
				esc_html( $button[1] )
			);
		}
		echo '</p><div class="notice notice-error inline" data-perftitle-notice hidden><p></p></div>';
	}

	/**
	 * The title the page shows once this test stops applying its own (F6).
	 *
	 * @param array<string, mixed> $row A test row.
	 */
	private static function title_after_restore( array $row ): string {
		$prior = $row['prior_test_id'] ? Tests::get( (int) $row['prior_test_id'] ) : null;
		return (string) ( $prior ? $prior['test_title'] : $row['original_title'] );
	}
}

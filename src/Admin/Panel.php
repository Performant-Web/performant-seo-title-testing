<?php
/**
 * A test's panel on the screen (SPEC §8 F8, F6).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Admin;

use Performant\SeoTitleTesting\Periods;
use Performant\SeoTitleTesting\Status;
use Performant\SeoTitleTesting\Tests;
use Performant\SeoTitleTesting\Verdict;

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
		self::state_lines( $row );
		if ( Tests::FINISHED === $row['state'] && '' !== (string) $row['verdict'] ) {
			$perftitle_row = $row;
			include __DIR__ . '/views/result.php';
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
		if ( Tests::FINISHED === $row['state'] && '' !== (string) $row['verdict'] ) {
			printf( '<p class="perftitle-limits">%s</p>', esc_html( Verdict::limits() ) );
		}
		if ( Tests::FINISHED === $row['state'] ) {
			Chart::area( $id );
		}
		if ( Tests::KEPT === $row['decision'] && (int) $row['applied'] ) {
			self::kept_note( $row );
		}
		self::buttons( $row, $headline );
	}

	/**
	 * The line for the row's state (F4), and why the last check failed.
	 *
	 * @param array<string, mixed> $row A test row.
	 */
	private static function state_lines( array $row ): void {
		if ( Tests::UNCONFIRMED === $row['state'] ) {
			printf(
				'<p>%s</p>',
				esc_html( Status::unconfirmed_text( (string) $row['found_title'] ) )
			);
		} elseif ( Tests::WAITING === $row['state'] ) {
			self::waiting_line( $row );
		} elseif ( Tests::MEASURING === $row['state'] ) {
			printf(
				'<p>%s</p>',
				esc_html(
					sprintf(
						/* translators: 1: the day Google re-read the page, 2: first day measured, 3: last day measured. */
						__( "Google re-read the page on %1\$s. Measuring %2\$s to %3\$s; the result follows a few days later, when Search Console's numbers are final.", 'performant-seo-title-testing' ),
						Verdict::date( Periods::day( (string) $row['crawl_at'] ) ),
						Verdict::date( (string) $row['test_start'] ),
						Verdict::date( (string) $row['test_end'] )
					)
				)
			);
		}
		if ( self::is_running( $row ) && (int) $row['fail_count'] > 0 && '' !== (string) $row['last_error'] ) {
			printf(
				'<p>%s</p>',
				esc_html(
					sprintf(
						/* translators: %s: the reason. */
						__( 'The last check failed: %s', 'performant-seo-title-testing' ),
						(string) $row['last_error']
					)
				)
			);
		}
	}

	/**
	 * F4's waiting line, with the Search Console link once it is known.
	 *
	 * @param array<string, mixed> $row A test row.
	 */
	private static function waiting_line( array $row ): void {
		$days = (int) ( new \DateTimeImmutable( Periods::day( (string) $row['seen_at'] ) ) )->diff( new \DateTimeImmutable( Periods::today() ) )->days;
		$link = (string) $row['inspect_link'];
		/* translators: %d: whole days since the new title was first seen. */
		$head = sprintf( __( 'Waiting for Google to re-read the page (%d days). Google says this may take a few days to a few weeks.', 'performant-seo-title-testing' ), $days );
		if ( '' === $link ) {
			$tail = esc_html__( "You can ask for it sooner in Search Console: inspect the page's address, then Request indexing.", 'performant-seo-title-testing' );
		} else {
			$tail = sprintf(
				/* translators: 1: opening link tag, 2: closing link tag. */
				esc_html__( 'You can ask for it sooner: %1$sOpen in Search Console%2$s, then Request indexing.', 'performant-seo-title-testing' ),
				'<a href="' . esc_url( $link ) . '" target="_blank" rel="noopener noreferrer">',
				'</a>'
			);
		}
		printf( '<p>%s %s</p>', esc_html( $head ), $tail ); // phpcs:ignore WordPress.Security.EscapeOutput -- Both parts are escaped above.
	}

	/**
	 * Whether the row is a running test.
	 *
	 * @param array<string, mixed> $row A test row.
	 */
	private static function is_running( array $row ): bool {
		return in_array( $row['state'], array( Tests::UNCONFIRMED, Tests::WAITING, Tests::MEASURING ), true );
	}

	/**
	 * F6's note under a kept title, with Copy and a link to edit the post, or the term for an archive.
	 *
	 * @param array<string, mixed> $row A test row.
	 */
	private static function kept_note( array $row ): void {
		$edit = self::edit_link( $row );
		printf(
			'<div class="perftitle-kept"><p>%s</p><p><button type="button" class="button" data-perftitle-copy="%s">%s</button>%s</p></div>',
			esc_html__( "This title is shown while the plugin is active. To make it permanent, copy it into your SEO plugin's title field for this page, then press Stop applying this title.", 'performant-seo-title-testing' ),
			esc_attr( (string) $row['test_title'] ),
			esc_html__( 'Copy', 'performant-seo-title-testing' ),
			$edit ? ' <a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit the page', 'performant-seo-title-testing' ) . '</a>' : ''
		);
	}

	/**
	 * Where the owner edits the page's title: the post's edit screen, or the term's (where an SEO plugin sets an archive's title).
	 *
	 * @param array<string, mixed> $row A test row.
	 */
	private static function edit_link( array $row ): string {
		$id = (int) $row['post_id'];
		if ( 'term' !== ( $row['object_type'] ?? 'post' ) ) {
			return (string) get_edit_post_link( $id, 'raw' );
		}
		$term = get_term( $id );
		return $term instanceof \WP_Term ? (string) get_edit_term_link( $term, $term->taxonomy ) : '';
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
		if ( self::is_running( $row ) ) {
			$check = Tests::UNCONFIRMED === $row['state'] ? __( 'Check title', 'performant-seo-title-testing' ) : __( 'Check now', 'performant-seo-title-testing' );
			printf(
				'<button type="button" class="button" data-perftitle-check>%s</button> <span data-perftitle-checking hidden>%s <button type="button" class="button-link" data-perftitle-cancel>%s</button></span> ',
				esc_html( $check ),
				esc_html__( 'Checking…', 'performant-seo-title-testing' ),
				esc_html__( 'Cancel', 'performant-seo-title-testing' )
			);
		}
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
	public static function title_after_restore( array $row ): string {
		$prior = $row['prior_test_id'] ? Tests::get( (int) $row['prior_test_id'] ) : null;
		return (string) ( $prior ? $prior['test_title'] : $row['original_title'] );
	}
}

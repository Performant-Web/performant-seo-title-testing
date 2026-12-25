<?php
/**
 * The result block of a finished test (SPEC §8 F5). Markup only: `Panel::render()` sets `$perftitle_row`.
 * Nothing but `Verdict::text()` speaks of a difference.
 *
 * @package Performant\SeoTitleTesting
 *
 * @var array<string, mixed> $perftitle_row
 */

use Performant\SeoTitleTesting\Verdict;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$perftitle_r      = $perftitle_row;
$perftitle_rate   = static function ( $clicks, $impr ): string {
	return (int) $impr > 0 ? number_format_i18n( 100 * (int) $clicks / (int) $impr, 1 ) . '%' : '—';
};
$perftitle_pos    = static function ( $pos ): string {
	return null === $pos ? '—' : sprintf( '%.1F', $pos );
};
$perftitle_groups = array(
	array( __( 'This page', 'performant-seo-title-testing' ), 'page', true ),
	array( __( 'Rest of the site', 'performant-seo-title-testing' ), 'rest', false ),
);
$perftitle_left   = (int) ( new DateTimeImmutable( (string) $perftitle_r['baseline_end'] ) )->diff( new DateTimeImmutable( (string) $perftitle_r['test_start'] ) )->days - 1;
$perftitle_heads  = array(
	__( 'Clicks before', 'performant-seo-title-testing' ),
	__( 'Impressions before', 'performant-seo-title-testing' ),
	__( 'Click-through rate before', 'performant-seo-title-testing' ),
	__( 'Clicks after', 'performant-seo-title-testing' ),
	__( 'Impressions after', 'performant-seo-title-testing' ),
	__( 'Click-through rate after', 'performant-seo-title-testing' ),
	__( 'Average position before', 'performant-seo-title-testing' ),
	__( 'Average position after', 'performant-seo-title-testing' ),
);
?>
<div class="perftitle-result">
	<h3><?php echo esc_html( Verdict::label( (string) $perftitle_r['verdict'] ) ); ?></h3>
	<p><?php echo esc_html( Verdict::text( $perftitle_r ) ); ?></p>
	<div class="perftitle-numbers">
	<table class="widefat striped">
		<thead><tr><td></td>
		<?php foreach ( $perftitle_heads as $perftitle_head ) : ?>
			<th scope="col"><?php echo esc_html( $perftitle_head ); ?></th>
		<?php endforeach; ?>
		</tr></thead>
		<tbody>
		<?php foreach ( $perftitle_groups as $perftitle_g ) : ?>
			<?php
			$perftitle_k = $perftitle_g[1];
			$perftitle_c = array( 'base', 'test' );
			?>
			<tr>
				<th scope="row"><?php echo esc_html( $perftitle_g[0] ); ?></th>
				<?php foreach ( $perftitle_c as $perftitle_p ) : ?>
					<td><?php echo esc_html( number_format_i18n( (int) $perftitle_r[ "{$perftitle_k}_{$perftitle_p}_clicks" ] ) ); ?></td>
					<td><?php echo esc_html( number_format_i18n( (int) $perftitle_r[ "{$perftitle_k}_{$perftitle_p}_impr" ] ) ); ?></td>
					<td><?php echo esc_html( $perftitle_rate( $perftitle_r[ "{$perftitle_k}_{$perftitle_p}_clicks" ], $perftitle_r[ "{$perftitle_k}_{$perftitle_p}_impr" ] ) ); ?></td>
				<?php endforeach; ?>
				<td><?php echo esc_html( $perftitle_g[2] ? $perftitle_pos( $perftitle_r['page_base_pos'] ) : '—' ); ?></td>
				<td><?php echo esc_html( $perftitle_g[2] ? $perftitle_pos( $perftitle_r['page_test_pos'] ) : '—' ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	</div>
	<p>
	<?php
	echo esc_html(
		sprintf(
			/* translators: 1: before start, 2: before end, 3: after start, 4: after end, 5: days left out, 6: first left-out day, 7: last left-out day. */
			_n(
				'Before: %1$s to %2$s. After: %3$s to %4$s. Left out: %5$d day (%6$s to %7$s), while the new title waited for Google.',
				'Before: %1$s to %2$s. After: %3$s to %4$s. Left out: %5$d days (%6$s to %7$s), while the new title waited for Google.',
				$perftitle_left,
				'performant-seo-title-testing'
			),
			Verdict::date( (string) $perftitle_r['baseline_start'] ),
			Verdict::date( (string) $perftitle_r['baseline_end'] ),
			Verdict::date( (string) $perftitle_r['test_start'] ),
			Verdict::date( (string) $perftitle_r['test_end'] ),
			$perftitle_left,
			Verdict::date( ( new DateTimeImmutable( (string) $perftitle_r['baseline_end'] ) )->modify( '+1 day' )->format( 'Y-m-d' ) ),
			Verdict::date( ( new DateTimeImmutable( (string) $perftitle_r['test_start'] ) )->modify( '-1 day' )->format( 'Y-m-d' ) )
		)
	);
	?>
	</p>
</div>

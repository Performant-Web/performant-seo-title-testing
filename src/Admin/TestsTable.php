<?php
/**
 * The list of tests (SPEC §8 F8, CORE C3's list table).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Performant\SeoTitleTesting\Tests;
use Performant\SeoTitleTesting\Verdict;
use WP_List_Table;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Newest first, 20 a page, filtered by state. At most six queries of ours: the counts, the page, its total,
 * the pages' posts and the replacing tests.
 */
final class TestsTable extends WP_List_Table {

	/**
	 * Test id => the id of the test that replaced it.
	 *
	 * @var array<int, int>
	 */
	private array $successors = array();

	/**
	 * Tests in each state.
	 *
	 * @var array<string, int>
	 */
	private array $counts = array();

	/**
	 * Set the table's labels.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'test',
				'plural'   => 'tests',
				'ajax'     => false,
			)
		);
	}

	/**
	 * The state filter in the address.
	 */
	private function state(): string {
		$state = isset( $_GET['state'] ) ? sanitize_key( wp_unslash( $_GET['state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A read-only filter.
		return in_array( $state, array( Tests::UNCONFIRMED, Tests::WAITING, Tests::MEASURING, Tests::FINISHED, Tests::STOPPED ), true ) ? $state : '';
	}

	/**
	 * Whether any test exists at all, whatever the filter.
	 */
	public function has_any(): bool {
		return array_sum( $this->counts ) > 0;
	}

	/**
	 * Load the page of rows.
	 */
	public function prepare_items(): void {
		$this->counts = Tests::counts();
		$paged        = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A read-only page number.
		$list         = Tests::list(
			array(
				'state' => $this->state(),
				'page'  => $paged,
			)
		);
		$this->items  = $list['rows'];
		$ids          = array_map( 'intval', wp_list_pluck( $this->items, 'id' ) );
		$terms        = wp_list_filter( $this->items, array( 'object_type' => 'term' ) );
		_prime_post_caches( array_map( 'intval', wp_list_pluck( wp_list_filter( $this->items, array( 'object_type' => 'term' ), 'NOT' ), 'post_id' ) ), false, false );
		_prime_term_caches( array_map( 'intval', wp_list_pluck( $terms, 'post_id' ) ), false );
		$this->successors = Tests::successors( $ids );
		$this->set_pagination_args(
			array(
				'total_items' => $list['total'],
				'per_page'    => Tests::PER_PAGE,
			)
		);
		$this->_column_headers = array( $this->get_columns(), array(), array(), 'page' );
	}

	/**
	 * Links to All and each state, with counts.
	 *
	 * @return array<string, string>
	 */
	protected function get_views(): array {
		$current = $this->state();
		$views   = array();
		$all     = array_merge( array( '' => __( 'All', 'performant-seo-title-testing' ) ), $this->state_names() );
		foreach ( $all as $state => $name ) {
			$count = '' === $state ? array_sum( $this->counts ) : ( $this->counts[ $state ] ?? 0 );
			$key   = '' === $state ? 'all' : $state;

			$views[ $key ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
				esc_url( Screen::url( '' === $state ? array() : array( 'state' => $state ) ) ),
				$current === $state ? ' class="current" aria-current="page"' : '',
				esc_html( $name ),
				$count
			);
		}
		return $views;
	}

	/**
	 * State => label for the five states.
	 *
	 * @return array<string, string>
	 */
	private function state_names(): array {
		$names = array();
		foreach ( array( Tests::UNCONFIRMED, Tests::WAITING, Tests::MEASURING, Tests::FINISHED, Tests::STOPPED ) as $state ) {
			$names[ $state ] = Labels::state_name( $state );
		}
		return $names;
	}

	/**
	 * The columns.
	 *
	 * @return array<string, string>
	 */
	public function get_columns(): array {
		return array(
			'page'       => __( 'Page', 'performant-seo-title-testing' ),
			'test_title' => __( 'Test title', 'performant-seo-title-testing' ),
			'state'      => __( 'State', 'performant-seo-title-testing' ),
			'verdict'    => __( 'Verdict', 'performant-seo-title-testing' ),
			'on_page'    => __( 'On the page now', 'performant-seo-title-testing' ),
			'started'    => __( 'Started', 'performant-seo-title-testing' ),
		);
	}

	/**
	 * The page: its headline linked to its address, the address below. A deleted post or term shows the stored address only.
	 *
	 * @param array<string, mixed> $item A test row.
	 */
	protected function column_page( $item ): string {
		$url    = esc_html( (string) $item['url'] );
		$exists = 'term' === ( $item['object_type'] ?? 'post' ) ? get_term( (int) $item['post_id'] ) instanceof \WP_Term : (bool) get_post( (int) $item['post_id'] );
		if ( ! $exists ) {
			return $url;
		}
		return sprintf( '<a href="%s">%s</a><br><span class="perftitle-url">%s</span>', esc_url( (string) $item['url'] ), esc_html( Labels::headline( $item ) ), $url );
	}

	/**
	 * The test title, opening the panel.
	 *
	 * @param array<string, mixed> $item A test row.
	 */
	protected function column_test_title( $item ): string {
		return sprintf( '<a href="%s">%s</a>', esc_url( Screen::url( array( 'test' => (int) $item['id'] ) ) ), esc_html( (string) $item['test_title'] ) );
	}

	/**
	 * The state, with the stop reason for a stopped test.
	 *
	 * @param array<string, mixed> $item A test row.
	 */
	protected function column_state( $item ): string {
		return esc_html( Labels::state( $item ) );
	}

	/**
	 * The verdict's label.
	 *
	 * @param array<string, mixed> $item A test row.
	 */
	protected function column_verdict( $item ): string {
		return '' === (string) $item['verdict'] ? '—' : esc_html( Verdict::label( (string) $item['verdict'] ) );
	}

	/**
	 * Which title the page shows now.
	 *
	 * @param array<string, mixed> $item A test row.
	 */
	protected function column_on_page( $item ): string {
		if ( (int) $item['applied'] ) {
			return esc_html__( 'Test title', 'performant-seo-title-testing' );
		}
		$later = Tests::KEPT === $item['decision'] ? ( $this->successors[ (int) $item['id'] ] ?? 0 ) : 0;
		/* translators: %d: test id. */
		return $later ? esc_html( sprintf( __( 'Replaced by test #%d', 'performant-seo-title-testing' ), $later ) ) : esc_html__( 'Original title', 'performant-seo-title-testing' );
	}

	/**
	 * When the test started, in the site's time and format.
	 *
	 * @param array<string, mixed> $item A test row.
	 */
	protected function column_started( $item ): string {
		return esc_html( (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $item['started_at'] . ' UTC' ) ) );
	}

	/**
	 * Any column without its own method.
	 *
	 * @param array<string, mixed> $item        A test row.
	 * @param string               $column_name Column.
	 */
	protected function column_default( $item, $column_name ): string {
		return esc_html( (string) ( $item[ $column_name ] ?? '' ) );
	}

	/**
	 * Shown when a filter matches nothing.
	 */
	public function no_items(): void {
		esc_html_e( 'No tests in this state.', 'performant-seo-title-testing' );
	}
}

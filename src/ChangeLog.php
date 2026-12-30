<?php
/**
 * The Log tab: the title_change entries, newest first, 50 a page (SPEC §8 F7, §9, CORE C3).
 *
 * @package Performant\SeoTitleTesting
 */

namespace Performant\SeoTitleTesting;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Performant\SeoTitleTesting\Admin\Labels;
use Performant\SeoTitleTesting\Admin\Screen;
use Performant\SeoTitleTesting\Core\Events;
use WP_List_Table;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * A read-only view of the event log's title changes. It writes nothing: every entry is written by Title\Store::log().
 * Cost on this screen: one option read, plus one lookup per distinct test, post and term on the page (SPEC §10).
 */
final class ChangeLog extends WP_List_Table {

	public const PER_PAGE = 50;

	/**
	 * Post IDs on the page => the post, or null when it is gone.
	 *
	 * @var array<int, \WP_Post|null>
	 */
	private array $posts = array();

	/**
	 * Term IDs on the page => the term, or null when it is gone.
	 *
	 * @var array<int, \WP_Term|null>
	 */
	private array $terms = array();

	/**
	 * Test IDs on the page => the test's row, or null when it is gone.
	 *
	 * @var array<int, array<string, mixed>|null>
	 */
	private array $tests = array();

	/**
	 * Set the table's labels.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'change',
				'plural'   => 'changes',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Load the page of entries, flattened into rows for the columns.
	 */
	public function prepare_items(): void {
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A read-only page number.
		$total = Events::count( 'title_change' );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => self::PER_PAGE,
			)
		);

		$this->items           = array_map( array( $this, 'row' ), Events::list( 'title_change', $paged, self::PER_PAGE ) );
		$this->_column_headers = array( $this->get_columns(), array(), array() );
	}

	/**
	 * One entry as a row, with its test and post or term looked up once per page.
	 *
	 * @param array{time: string, kind: string, data: array<string, mixed>} $entry An event entry.
	 * @return array<string, mixed>
	 */
	private function row( array $entry ): array {
		$data    = $entry['data'];
		$test_id = (int) ( $data['test_id'] ?? 0 );
		$post_id = (int) ( $data['post_id'] ?? 0 );
		$is_term = 'term' === ( $data['object_type'] ?? 'post' );
		if ( ! array_key_exists( $test_id, $this->tests ) ) {
			$this->tests[ $test_id ] = Tests::get( $test_id );
		}
		if ( $is_term && ! array_key_exists( $post_id, $this->terms ) ) {
			$term                    = get_term( $post_id );
			$this->terms[ $post_id ] = $term instanceof \WP_Term ? $term : null;
		} elseif ( ! $is_term && ! array_key_exists( $post_id, $this->posts ) ) {
			$this->posts[ $post_id ] = get_post( $post_id );
		}

		return array(
			'time'    => (string) $entry['time'],
			'test_id' => $test_id,
			'post_id' => $post_id,
			'is_term' => $is_term,
			'noun'    => Labels::noun( $data ),
			'action'  => (string) ( $data['action'] ?? '' ),
			'reason'  => (string) ( $data['reason'] ?? '' ),
			'before'  => (string) ( $data['before'] ?? '' ),
			'after'   => (string) ( $data['after'] ?? '' ),
		);
	}

	/**
	 * The columns, in order.
	 *
	 * @return array<string, string>
	 */
	public function get_columns(): array {
		return array(
			'when'   => __( 'When', 'performant-seo-title-testing' ),
			'test'   => __( 'Test', 'performant-seo-title-testing' ),
			'page'   => __( 'Page', 'performant-seo-title-testing' ),
			'change' => __( 'Change', 'performant-seo-title-testing' ),
			'before' => __( 'Title before', 'performant-seo-title-testing' ),
			'after'  => __( 'Title after', 'performant-seo-title-testing' ),
		);
	}

	/**
	 * The entry's time, in the site's format.
	 *
	 * @param array<string, mixed> $item A row.
	 */
	protected function column_when( $item ): string {
		return esc_html( (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $item['time'] . ' UTC' ) ) );
	}

	/**
	 * The test's number, linked to its panel when the test still exists.
	 *
	 * @param array<string, mixed> $item A row.
	 */
	protected function column_test( $item ): string {
		$id = (int) $item['test_id'];
		if ( empty( $this->tests[ $id ] ) ) {
			return esc_html( '#' . $id );
		}
		return sprintf( '<a href="%s">%s</a>', esc_url( Screen::url( array( 'test' => $id ) ) ), esc_html( '#' . $id ) );
	}

	/**
	 * The post's headline or the term archive's label, or a note that it has been deleted.
	 *
	 * @param array<string, mixed> $item A row.
	 */
	protected function column_page( $item ): string {
		if ( $item['is_term'] ) {
			$term = $this->terms[ (int) $item['post_id'] ] ?? null;
			/* translators: %d: a term ID. */
			return esc_html( $term ? Labels::term_label( $term ) : sprintf( __( 'Deleted archive #%d', 'performant-seo-title-testing' ), (int) $item['post_id'] ) );
		}
		$post = $this->posts[ (int) $item['post_id'] ] ?? null;
		if ( ! $post ) {
			/* translators: %d: a post ID. */
			return esc_html( sprintf( __( 'Deleted post #%d', 'performant-seo-title-testing' ), (int) $item['post_id'] ) );
		}
		return esc_html( get_the_title( $post ) );
	}

	/**
	 * What happened: applied, restored, kept, or the stop reason.
	 *
	 * @param array<string, mixed> $item A row.
	 */
	protected function column_change( $item ): string {
		if ( 'description' === $item['noun'] ) {
			return $this->description_change( $item );
		}
		switch ( $item['action'] ) {
			case 'applied':
				return esc_html__( 'Applied', 'performant-seo-title-testing' );
			case 'restored':
				return esc_html__( 'Restored', 'performant-seo-title-testing' );
			case 'kept':
				return esc_html__( 'Kept', 'performant-seo-title-testing' );
			case 'stopped':
				$label = Labels::stop_reason( $item['reason'], $item['time'] );
				return esc_html( '' === $label ? __( 'Stopped', 'performant-seo-title-testing' ) : $label );
		}
		return esc_html( (string) $item['action'] );
	}

	/**
	 * A description entry's change (F13 item 8): its stop label names the description too.
	 *
	 * @param array<string, mixed> $item A row.
	 */
	private function description_change( array $item ): string {
		switch ( $item['action'] ) {
			case 'applied':
				return esc_html__( 'Description applied', 'performant-seo-title-testing' );
			case 'restored':
				return esc_html__( 'Description removed', 'performant-seo-title-testing' );
			case 'kept':
				return esc_html__( 'Description kept', 'performant-seo-title-testing' );
			case 'stopped':
				$label = Labels::stop_reason( $item['reason'], $item['time'], 'description' );
				return esc_html( '' === $label ? __( 'Stopped', 'performant-seo-title-testing' ) : $label );
		}
		return esc_html( (string) $item['action'] );
	}

	/**
	 * The title before the change.
	 *
	 * @param array<string, mixed> $item A row.
	 */
	protected function column_before( $item ): string {
		return esc_html( (string) $item['before'] );
	}

	/**
	 * The title after the change; a dash when there is none (the post was deleted).
	 *
	 * @param array<string, mixed> $item A row.
	 */
	protected function column_after( $item ): string {
		return esc_html( '' === $item['after'] ? '—' : (string) $item['after'] );
	}

	/**
	 * The empty state.
	 */
	public function no_items(): void {
		esc_html_e( 'No title has been changed yet.', 'performant-seo-title-testing' );
	}
}

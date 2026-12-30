<?php
/**
 * A stand-in for WooCommerce's wc_get_page_id(), for StarterTest's shop page case.
 *
 * It stands in for WooCommerce, which the dev stack does not always have. It reads the
 * same option WooCommerce stores the shop page under, so the test sets that option.
 *
 * @package Performant\SeoTitleTesting
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

function wc_get_page_id( $page ) {
	return 'shop' === $page ? (int) get_option( 'woocommerce_shop_page_id', -1 ) : -1;
}

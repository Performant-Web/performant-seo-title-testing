<?php
/**
 * Minimal Action Scheduler stubs that record their calls, for JobsActionSchedulerTest.
 *
 * @package Performant\SeoTitleTesting
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

function as_enqueue_async_action( $hook, $args = array(), $group = '' ) {
	$GLOBALS['perftitle_as_calls'][] = array(
		'fn'    => __FUNCTION__,
		'group' => $group,
		'call'  => array( $hook, $args ),
	);
	return 1;
}

function as_schedule_recurring_action( $timestamp, $interval, $hook, $args = array(), $group = '' ) {
	$GLOBALS['perftitle_as_calls'][] = array(
		'fn'       => __FUNCTION__,
		'group'    => $group,
		'interval' => $interval,
		'call'     => array( $timestamp, $hook, $args ),
	);
	return 2;
}

function as_unschedule_all_actions( $hook, $args = array(), $group = '' ) {
	$GLOBALS['perftitle_as_calls'][] = array(
		'fn'    => __FUNCTION__,
		'group' => $group,
		'call'  => array( $hook, $args ),
	);
}

<?php
/**
 * One-time correction for the mislinked Traditional Chinese pricing and careers pages.
 */

namespace CSVOPrep\Site;

defined( 'ABSPATH' ) || exit;

add_action( 'wp', static function () {
	if ( ! is_page( 3926 ) || ! function_exists( 'pll_save_post_translations' ) || 'csvoprep.com' !== wp_parse_url( site_url(), PHP_URL_HOST ) ) {
		return;
	}

	$prices = array( 'zh' => 22, 'en' => 3923, 'zh-tw' => 3926 );
	$jobs   = array( 'zh' => 987, 'en' => 3928, 'zh-tw' => 3931 );
	$before = array();
	foreach ( array( 'price' => $prices, 'join-us' => $jobs ) as $slug => $ids ) {
		foreach ( $ids as $lang => $id ) {
			$page = get_post( $id );
			$path = ( 'zh' === $lang ? '/' : "/$lang/" ) . $slug . '/';
			if ( ! $page || 'page' !== $page->post_type || 'publish' !== $page->post_status ||
				$path !== wp_parse_url( get_permalink( $id ), PHP_URL_PATH ) || $lang !== pll_get_post_language( $id ) ) {
				return;
			}
			$before[ $id ] = pll_get_post_translations( $id );
		}
	}
	// Only migrate the exact original groups. Keep a non-autoloaded snapshot and lock.
	$old_prices = array( 'zh' => 22, 'en' => 3923, 'zh-tw' => 3931 );
	$old_jobs   = array( 'zh' => 987, 'en' => 3928 );
	if ( $before[22] != $old_prices || $before[3923] != $old_prices || $before[3931] != $old_prices ||
		$before[987] != $old_jobs || $before[3928] != $old_jobs || array_diff( $before[3926], array( 3926 ) ) ||
		! add_option( 'csvoprep_page_groups_before_20261215', $before, '', false ) ) {
		return;
	}

	// Detach 3931 first so Polylang cannot merge the two sets.
	pll_save_post_translations( array( 'zh' => 22, 'en' => 3923 ) );
	pll_save_post_translations( $prices );
	pll_save_post_translations( $jobs );
	if ( has_action( 'litespeed_purge' ) ) {
		do_action( 'litespeed_purge', array( 'page' ) );
	}
}, 1 );

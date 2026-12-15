<?php
/** Correct the one Chinese OA article still assigned to the English default term. */
namespace CSVOPrep\Site;
defined( 'ABSPATH' ) || exit;

add_action( 'wp', static function () {
	if ( ! is_single( 3229 ) || 'csvoprep.com' !== wp_parse_url( site_url(), PHP_URL_HOST ) ||
		! function_exists( 'pll_get_post_language' ) || 'zh' !== pll_get_post_language( 3229 ) ||
		'zh' !== pll_get_term_language( 16 ) || 'oa' !== get_term_field( 'slug', 16, 'category' ) ||
		! str_contains( get_post_field( 'post_title', 3229 ), 'TikTok OA' ) ) {
		return;
	}
	$original = wp_get_post_categories( 3229 );
	if ( is_wp_error( $original ) || array( 1 ) !== array_map( 'intval', $original ) ||
		! add_option( 'csvoprep_3229_original_category', $original, '', false ) ) {
		return;
	}
	$result = wp_set_post_categories( 3229, array( 16 ) );
	if ( ! is_wp_error( $result ) ) {
		clean_post_cache( 3229 );
		do_action( 'litespeed_purge', array( 'post', 'page', 'category' ) );
	}
}, 1 );

<?php
/**
 * Temporary, single-use repair of public links. Only run against the audited site.
 */
namespace CSVOPrep\Site;
defined( 'ABSPATH' ) || exit;

add_action( 'wp', static function () {
	if ( ! is_page( 2907 ) || 'csvoprep.com' !== wp_parse_url( site_url(), PHP_URL_HOST ) ||
		! class_exists( 'Permalink_Manager_URI_Functions' ) || ! function_exists( 'pll_get_post_language' ) ) {
		return;
	}
	$old = 'oa/tiktok-oa-codesignal';
	$new = 'oa/tiktok-oa-codesignal-interview';
	$uris = \Permalink_Manager_URI_Functions::get_all_uris();
	if ( $old === trim( $uris[3229] ?? '', '/' ) && $old === trim( $uris[3194] ?? '', '/' ) &&
		'publish' === get_post_status( 3229 ) && 'publish' === get_post_status( 3194 ) &&
		! in_array( $new, $uris, true ) && add_option( 'csvoprep_uri_3229_original', $uris[3229], '', false ) ) {
		\Permalink_Manager_URI_Functions::save_single_uri( 3229, $new, false, true );
	}
	if ( get_option( 'csvoprep_links_snapshot_1' ) ) {
		return;
	}
	$updates = array();
	foreach ( array( 4060, 4052, 4048, 4034, 4030, 4026, 4007, 4005, 4003, 3975, 3916, 3931, 3928, 20, 987, 4004 ) as $id ) {
		$post = get_post( $id );
		if ( ! $post || 'publish' !== $post->post_status ) {
			continue;
		}
		$before = $post->post_content;
		$after = $before;
		$lang = pll_get_post_language( $id );
		if ( 'zh-tw' === $lang && 'post' === $post->post_type ) {
			$after = preg_replace_callback( '~<a\b[^>]*href="https://csvoprep\.com/zh-tw/join-us/"[^>]*>.*?</a>~is', static function ( $match ) {
				$text = trim( wp_strip_all_tags( $match[0] ) );
				$target = str_contains( $text, '團隊' ) ? 'contact_us' : 'price';
				return str_replace( '/zh-tw/join-us/', '/zh-tw/' . $target . '/', $match[0] );
			}, $before );
		} elseif ( 'page' === $post->post_type && in_array( $lang, array( 'zh-tw', 'en', 'zh' ), true ) ) {
			$contact = 'https://csvoprep.com/' . ( 'zh' === $lang ? '' : $lang . '/' ) . 'contact_us/';
			$after = str_replace( array( 'https://csvoprep.com/contact/?utm_source=chatgpt.com', 'https://csvoprep.com/contact/' ), $contact, $before );
		} elseif ( 4004 === $id && 'en' === $lang ) {
			$after = str_replace( '总运费 = （配送基础费用 + 所有增值服务费用之和）× 包装箱价格系数', 'Total shipping cost = (base delivery fee + sum of add-on fees) × box price multiplier', $before );
		}
		if ( $after && $before !== $after ) {
			$updates[ $id ] = array( $before, $after );
		}
	}
	if ( ! $updates || ! add_option( 'csvoprep_links_snapshot_1', array_map( static fn( $pair ) => $pair[0], $updates ), '', false ) ) {
		return;
	}
	// Compare before writing. Preserve Gutenberg markup, publication dates and concurrent edits.
	global $wpdb;
	foreach ( $updates as $id => list( $before, $after ) ) {
		if ( $wpdb->update( $wpdb->posts, array( 'post_content' => $after ), array( 'ID' => $id, 'post_content' => $before ) ) ) {
			clean_post_cache( $id );
		}
	}
	do_action( 'litespeed_purge', array( 'page', 'post' ) );
}, 1 );

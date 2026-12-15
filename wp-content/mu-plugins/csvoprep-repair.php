<?php
/**
 * One-time provisioning of the requested multilingual landing pages.
 */
namespace CSVOPrep\Site;
defined( 'ABSPATH' ) || exit;

add_action( 'wp', static function () {
	if ( ! is_page( 2907 ) || 'csvoprep.com' !== wp_parse_url( site_url(), PHP_URL_HOST ) ||
		! class_exists( 'Permalink_Manager_URI_Functions' ) || ! function_exists( 'pll_save_post_translations' ) ||
		! function_exists( __NAMESPACE__ . '\\companies' ) || ! function_exists( __NAMESPACE__ . '\\company_intro' ) ||
		array_diff( array( 'zh', 'zh-tw', 'en' ), pll_languages_list() ) || ! add_option( 'csvoprep_guides_installed_1', time(), '', false ) ) {
		return;
	}
	$ids = array();
	$author = (int) get_post_field( 'post_author', 2907 );
	$titles = array( 'zh' => ' 笔试与面试专题', 'zh-tw' => ' 筆試與面試專題', 'en' => ' interview and assessment guide' );
	foreach ( companies() as $key => $brand ) {
		$path = 'company/' . $key;
		if ( get_page_by_path( $path ) || \Permalink_Manager_URI_Functions::find_uri( $path ) ) {
			continue;
		}
		$group = array();
		foreach ( $titles as $code => $suffix ) {
			$intro = company_intro( $key, 'zh-tw' === $code ? 'tw' : $code );
			$id = wp_insert_post( wp_slash( array(
				'post_type'    => 'page',
				'post_author'  => $author,
				'post_status'  => 'draft',
				'post_name'    => 'company-' . $key . '-' . $code,
				'post_title'   => $brand . $suffix,
				'post_content' => '<!-- wp:paragraph --><p>' . esc_html( $intro ) . '</p><!-- /wp:paragraph -->',
				'post_excerpt' => $intro,
				'meta_input'   => array( '_csvoprep_company' => $key ),
			) ), true );
			if ( is_wp_error( $id ) ) {
				continue;
			}
			pll_set_post_language( $id, $code );
			if ( $code === pll_get_post_language( $id ) ) {
				$group[ $code ] = $id;
			}
		}
		if ( count( $group ) !== 3 ) {
			continue;
		}
		pll_save_post_translations( $group );
		foreach ( $group as $code => $id ) {
			wp_publish_post( $id );
			\Permalink_Manager_URI_Functions::save_single_uri( $id, $path, false, true );
			clean_post_cache( $id );
		}
		$ids[ $key ] = array( 'en' => $group['en'], 'tw' => $group['zh-tw'], 'zh' => $group['zh'] );
		update_option( 'csvoprep_company_guides', $ids, false );
	}
	do_action( 'litespeed_purge', array( 'page', 'post' ) );
}, 2 );

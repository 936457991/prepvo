<?php
/**
 * Plugin Name: CSVOPrep multilingual directory pages
 */
namespace CSVOPrep\Site;

use Permalink_Manager_URI_Functions as URIs;

defined( 'ABSPATH' ) || exit;

// Create ordinary Pages with a shared permalink, just like the existing guides.
// Only adopt our own drafts on retry. Leave unrelated routes and editor changes alone.
function install_directory_pages( $author ) {
	$copy = array(
		'zh' => array( '公司面试与笔试目录', '按公司查找在线笔试、技术面试和招聘动态。公司名称旁的数字是简体中文案例数。' ),
		'zh-tw' => array( '公司面試與筆試目錄', '依公司瀏覽線上筆試、技術面試心得與徵才動態。公司名稱旁的數字是繁體中文案例數。' ),
		'en' => array( 'Company interview directory', 'Explore assessments, interviews and hiring news by company. Each count shows the number of articles available in English.' ),
	);
	$ids = get_option( 'csvoprep_directory_pending', array() );
	$route = URIs::find_uri( 'companies' );
	if ( get_page_by_path( 'companies' ) || ( $route && ! in_array( (int) $route, $ids, true ) ) ) {
		return;
	}
	foreach ( $copy as $lang => list( $title, $intro ) ) {
		if ( ! isset( $ids[ $lang ] ) ) {
			$id = wp_insert_post( wp_slash( array(
				'post_type' => 'page', 'post_status' => 'draft', 'post_author' => $author,
				'post_name' => 'companies-' . $lang, 'post_title' => $title, 'post_excerpt' => $intro,
				'post_content' => "<!-- wp:paragraph -->\n<p>" . esc_html( $intro ) . "</p>\n<!-- /wp:paragraph -->",
				'meta_input' => array( '_csvoprep_directory' => $lang ),
			) ), true );
			if ( ! $id || is_wp_error( $id ) ) {
				return;
			}
			$ids[ $lang ] = $id;
			update_option( 'csvoprep_directory_pending', $ids, false );
		}
		$id = $ids[ $lang ];
		if ( $lang !== get_post_meta( $id, '_csvoprep_directory', true ) ||
			! in_array( get_post_status( $id ), array( 'draft', 'publish' ), true ) ) {
			return;
		}
		pll_set_post_language( $id, $lang );
	}
	pll_save_post_translations( $ids );
	foreach ( $ids as $lang => $id ) {
		if ( $id !== (int) pll_get_post( $ids['zh'], $lang ) || pll_get_post_language( $id ) !== $lang ) {
			return;
		}
	}
	foreach ( $ids as $id ) {
		// A status-only publish leaves draft GMT timestamps at zero.
		if ( 'draft' === get_post_status( $id ) && ! wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) ) ) {
			return;
		}
		URIs::save_single_uri( $id, 'companies', false, true );
		update_post_meta( $id, 'auto_update_uri', -1 );
		clean_post_cache( $id );
	}
	update_option( 'csvoprep_directory_pages', array( 'zh' => $ids['zh'], 'tw' => $ids['zh-tw'], 'en' => $ids['en'] ) );
	delete_option( 'csvoprep_directory_pending' );
	refresh_company_pages();
}

add_action( 'wp', static function () {
	if ( get_option( 'csvoprep_directory_pages' ) || is_admin() || is_preview() || wp_is_json_request() ||
		'csvoprep.com' !== wp_parse_url( site_url(), PHP_URL_HOST ) || ! class_exists( URIs::class ) ||
		! function_exists( 'pll_save_post_translations' ) || array_diff( array( 'zh', 'zh-tw', 'en' ), pll_languages_list() ) ||
		! ( is_singular( array( 'post', 'page' ) ) || is_category() ) || is_feed() ) {
		return;
	}
	$lock = 'csvoprep_directory_installing';
	if ( ! company_setup_lock( $lock ) ) {
		return;
	}
	try {
		install_directory_pages( (int) get_post_field( 'post_author', 2907 ) );
	} finally {
		delete_option( $lock );
	}
}, 2 );

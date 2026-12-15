<?php
/**
 * Plugin Name: CSVOPrep public bylines and locale labels
 */
namespace CSVOPrep\Site;

defined( 'ABSPATH' ) || exit;

function public_byline( $name ) {
	return is_string( $name ) && is_email( trim( $name ) ) ? 'CSVOPrep' : $name;
}

add_action( 'wp', static function () {
	if ( is_admin() || wp_is_json_request() ) {
		return;
	}
	add_filter( 'the_author', __NAMESPACE__ . '\\public_byline', 30 );
	add_filter( 'get_the_author_display_name', __NAMESPACE__ . '\\public_byline', 30 );
	add_filter( 'aioseo_schema_output', static function ( $nodes ) {
		foreach ( $nodes as &$node ) {
			if ( is_array( $node ) && isset( $node['name'] ) && 'Person' === ( $node['@type'] ?? '' ) && is_email( $node['name'] ) ) {
				$node['name'] = 'CSVOPrep';
				$node['@type'] = 'Organization';
				unset( $node['email'], $node['givenName'], $node['familyName'] );
			}
		}
		return $nodes;
	} );
	if ( is_author() && is_email( get_queried_object()->display_name ) ) {
		add_filter( 'aioseo_title', static fn() => local_text( 'CSVOPrep 编辑团队的文章', 'CSVOPrep 編輯團隊的文章', 'Articles by CSVOPrep' ) );
		add_filter( 'generate_before_main_content', static function () {
			echo '<h1 class="cs-byline-title">' . esc_html( local_text( 'CSVOPrep 编辑团队', 'CSVOPrep 編輯團隊', 'CSVOPrep editorial team' ) ) . '</h1>';
		}, 2 );
	}
	if ( 'en' !== language() ) {
		add_filter( 'option_date_format', static fn() => 'Y年n月j日' );
		add_filter( 'nav_menu_item_title', static function ( $label ) {
			return 'Blog' === $label ? '案例分享' : $label;
		}, 50 );
	}
	if ( is_singular( 'post' ) ) {
		if ( is_single( 4016 ) && 'tw' === language() ) {
			page_meta( get_post_field( 'post_title', 4016 ), 'Google SWE Intern 線上筆試的兩道陣列題，涵蓋成績分級、按章節閱讀、貪婪演算法與邊界測試。' );
		}
		add_filter( 'generate_post_date_output', static function () {
			$published = get_the_date( 'Y-m-d' );
			$updated   = get_the_modified_date( 'Y-m-d' );
			$label     = $updated > $published ? local_text( '更新于 ', '更新於 ', 'Updated ' ) . $updated : $published;
			return '<span class="posted-on"><time datetime="' . esc_attr( max( $updated, $published ) ) . '">' . esc_html( $label ) . '</time></span> ';
		} );
		add_filter( 'generate_post_author_output', static function () {
			$name = public_byline( get_the_author() );
			$url = 'CSVOPrep' === $name ? local_url( 'about_us/' ) : get_author_posts_url( get_the_author_meta( 'ID' ) );
			return '<span class="byline"> · <a class="author-name" rel="author" href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a></span>';
		} );
	}
} );

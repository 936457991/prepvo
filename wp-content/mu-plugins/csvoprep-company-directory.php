<?php
/**
 * Plugin Name: CSVOPrep searchable company directory
 */
namespace CSVOPrep\Site;

defined( 'ABSPATH' ) || exit;

function company_noindex() {
	add_filter( 'aioseo_robots_meta', static fn( $meta ) => array_merge( $meta, array( 'noindex' => 'noindex' ) ) );
	add_filter( 'wp_robots', 'wp_robots_no_robots' );
}

function directory_url() {
	$pages = get_option( 'csvoprep_directory_pages', array() );
	$id = $pages[ language() ] ?? 0;
	return $id && 'publish' === get_post_status( $id ) ? get_permalink( $id ) : local_url( 'companies/' );
}

function directory_entries() {
	static $items, $generation;
	$current = did_action( 'csvoprep_company_index_changed' );
	if ( isset( $items ) && $generation === $current ) {
		return $items;
	}
	$generation = $current;
	do_action( 'litespeed_tag_add', array( 'cs-catalog', 'cs-lists-' . language() ) );
	$items = array();
	foreach ( company_membership()['companies'] as $key => $ids ) {
		$item = company_catalog()[ $key ];
		$item['count'] = count( $ids );
		$item['url'] = guide_link( $key );
		if ( $item['url'] ) {
			$items[ $key ] = $item;
		}
	}
	uasort( $items, static fn( $a, $b ) => strnatcasecmp( $a['name'], $b['name'] ) );
	return $items;
}

function popular_companies( $active ) {
	$items = directory_entries();
	uasort( $items, static function ( $a, $b ) {
		return ( $a['priority'] ?: PHP_INT_MAX ) <=> ( $b['priority'] ?: PHP_INT_MAX )
			?: $b['count'] <=> $a['count'];
	} );
	$keys = array_keys( $items );
	// Narrow screens and English labels leave room for only three company links.
	if ( isset( $items[ $active ] ) && ! in_array( $active, array_slice( $keys, 0, 3 ), true ) ) {
		$keys = array_values( array_diff( $keys, array( $active ) ) );
		array_splice( $keys, 2, 0, array( $active ) );
	}
	return array_slice( $keys, 0, 6 );
}

function selected_company() {
	if ( ! is_page() ) {
		return '';
	}
	return get_query_var( 'cs_company_template', '' ) ?: company_page_key( get_queried_object_id() );
}

function company_pills( $active ) {
	$items = directory_entries();
	$html = '';
	foreach ( popular_companies( $active ) as $key ) {
		$current = $active === $key ? ' aria-current="page"' : '';
		$html .= '<a href="' . esc_url( $items[ $key ]['url'] ) . '"' . $current . '>' . esc_html( $items[ $key ]['name'] ) . '</a>';
	}
	return $html;
}

function company_script() {
	wp_enqueue_script( 'csvoprep-directory', plugins_url( 'csvoprep-directory.js', __FILE__ ),
		array(), filemtime( __DIR__ . '/csvoprep-directory.js' ), true );
}

function company_row() {
	if ( ! directory_entries() ) {
		return '';
	}
	company_script();
	add_action( 'wp_footer', __NAMESPACE__ . '\company_dialog', 9 );
	return '<div class="cs-topic-row cs-company-row">' . company_pills( selected_company() ) .
		'<a class="cs-company-more" href="' . esc_url( directory_url() ) . '">' .
		local_text( '更多公司', '更多公司', 'More companies' ) . '<span aria-hidden="true">⌄</span></a></div>';
}

function company_browser( $active = '', $picker = false ) {
	$groups = array();
	foreach ( directory_entries() as $key => $item ) {
		$letter = preg_match( '/^[a-z]/i', $item['name'], $m ) ? strtoupper( $m[0] ) : '#';
		$groups[ $letter ][ $key ] = $item;
	}
	$search = local_text( '搜索公司名称或别名', '搜尋公司名稱或別名', 'Search names or aliases' );
	$html = '<div class="cs-browser"><div class="cs-browser-tools" hidden><input type="search" autocomplete="off" aria-label="' .
		esc_attr( $search ) . '" placeholder="' . esc_attr( $search ) . '">';
	// The picker selects one initial. The full directory is a searchable list.
	if ( $picker ) {
		$html .= '<div class="cs-letters" role="group" aria-label="' . esc_attr( local_text( '首字母', '首字母', 'Initial letter' ) ) . '">';
		foreach ( array_keys( $groups ) as $letter ) {
			$html .= '<button type="button" data-letter="' . $letter . '" aria-pressed="false">' . $letter . '</button>';
		}
		$html .= '</div>';
	}
	$html .= '</div><div class="cs-browser-list"><div class="cs-match-count" role="status" data-template="' .
		esc_attr( local_text( '找到 %d 家公司', '找到 %d 家公司', 'Matching companies: %d' ) ) . '"></div>';
	if ( $picker ) {
		$html .= '<p class="cs-letter-hint">' .
			local_text( '选择首字母查看公司，或直接搜索公司名称。', '選擇首字母查看公司，或直接搜尋公司名稱。', 'Choose an initial or search by company name.' ) . '</p>';
	}
	foreach ( $groups as $letter => $items ) {
		$html .= '<section data-initial="' . $letter . '"' . ( $picker ? ' hidden' : '' ) . '><h2>' . $letter . '</h2><div class="cs-company-grid">';
		foreach ( $items as $key => $item ) {
			$current = $active === $key ? ' aria-current="page"' : '';
			$count = $item['count'];
			$unit = local_text( ' 篇', ' 篇', 1 === $count ? ' article' : ' articles' );
			$html .= '<a href="' . esc_url( $item['url'] ) . '" data-aliases="' . esc_attr( implode( '|', $item['aliases'] ) ) . '"' . $current . '>' .
				'<span>' . esc_html( $item['name'] ) . '</span><small>' . $count . '<span class="screen-reader-text">' . $unit . '</span></small></a>';
		}
		$html .= '</div></section>';
	}
	return $html . '<p class="cs-no-results" role="status"' . ( $groups ? ' hidden' : '' ) . '>' .
		local_text( '没有匹配的公司，请尝试其他名称。', '沒有符合的公司，請嘗試其他名稱。', 'No companies found. Try another name.' ) . '</p></div></div>';
}

function company_dialog() {
	echo '<dialog class="cs-company-dialog" aria-labelledby="cs-company-title"><div class="cs-browser-head"><h2 id="cs-company-title">' .
		local_text( '选择公司', '選擇公司', 'Choose a company' ) . '</h2><button type="button" aria-label="' .
		esc_attr( local_text( '关闭', '關閉', 'Close' ) ) . '">×</button></div>' . company_browser( selected_company(), true ) .
		'<a class="cs-directory-link" href="' . esc_url( directory_url() ) . '">' .
		local_text( '查看全部公司', '查看所有公司', 'View all companies' ) . ' →</a></dialog>';
}

add_action( 'wp', static function () {
	if ( ! is_page() || is_admin() || is_feed() || wp_is_json_request() ||
		! in_array( get_queried_object_id(), get_option( 'csvoprep_directory_pages', array() ), true ) || post_password_required() ) {
		return;
	}
	if ( selected_company() ) {
		return;
	}
	$page = get_queried_object();
	page_meta( $page->post_title, wp_strip_all_tags( $page->post_content ) );
	add_filter( 'generate_show_title', '__return_true', 30 );
	add_filter( 'the_content', static function ( $html ) {
		if ( ! in_the_loop() || ! is_main_query() || get_the_ID() !== get_queried_object_id() ) {
			return $html;
		}
		company_script();
		return $html . company_browser();
	}, 30 );
} );

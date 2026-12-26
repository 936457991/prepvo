<?php
/**
 * Plugin Name: CSVOPrep editable discovery blocks and company page setup
 * Description: One-time, site-specific installation. No frontend content overrides.
 */
namespace CSVOPrep\Site;

use Permalink_Manager_URI_Functions as URIs;

defined( 'ABSPATH' ) || exit;

function discovery_home_content( $source, $lang ) {
	if ( str_contains( $source, '[csvoprep_latest]' ) ) {
		return null;
	}
	// Locate the exact end of the outer hero without reserializing unrelated blocks.
	$parser = new \WP_Block_Parser();
	$parser->document = $source;
	$parser->offset = 0;
	$parser->stack = $parser->output = array();
	$end = 0;
	while ( $parser->proceed() ) {
		if ( ! $parser->stack && $parser->output ) {
			$block = end( $parser->output );
			if ( '0639ac5f' === ( $block['attrs']['uniqueId'] ?? '' ) ) {
				$end = $parser->offset;
				break;
			}
		}
	}
	if ( ! $end ) {
		return null;
	}
	$hero = substr( $source, 0, $end );
	$copy = array(
		'zh' => array( '来自硅谷的靠谱面试辅助服务', '30分钟免费语音咨询', '给你最优质的海外求职辅助', '海外软件工程师面试辅导与 OA 笔试准备', '按公司看面经', '服务与价格' ),
		'zh-tw' => array( '來自矽谷的靠譜面試輔助服務', '30分鐘免費語音諮詢', '給你最優質的海外求職輔助', '海外軟體工程師面試輔導與 OA 筆試準備', '依公司看面試心得', '服務與價格' ),
		'en' => array( 'Reliable Interview Assistance from Silicon Valley', 'Free 30-Minute Voice Consultation', 'The Highest-Quality Assistance for Your Overseas Job Search', 'Software engineering interview and coding assessment coaching', 'Company guides', 'Services and pricing' ),
	);
	list( $old, $consult, $last, $heading, $cases, $prices ) = $copy[ $lang ];
	$br = '\s*<br\s*/?>\s*';
	$pattern = '~(<h1\b[^>]*\bgb-text-e24a13ba\b[^>]*>)\s*' . preg_quote( $old, '~' ) . $br . preg_quote( $consult, '~' ) . $br . preg_quote( $last, '~' ) . '\s*</h1>~u';
	$hero = preg_replace( $pattern, '$1' . esc_html( $heading ) . '</h1>', $hero, 1, $changed );
	if ( ! $changed || 1 !== substr_count( $hero, '<!-- /wp:buttons -->' ) ) {
		return null;
	}
	// Keep the existing consultation text, outside the page heading.
	$hero = preg_replace( '~(<p\b[^>]*\bgb-text-169e8bed\b[^>]*>)~', '${1}' . esc_html( $consult ) . '<br>', $hero, 1, $changed );
	if ( ! $changed ) {
		return null;
	}
	$buttons = '';
	foreach ( array( 'blog/' => $cases, 'price/' => $prices ) as $path => $label ) {
		$buttons .= '<!-- wp:button {"className":"is-style-outline"} -->' . "\n" .
			'<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="' .
			esc_url( trailingslashit( pll_home_url( $lang ) ) . $path ) . '">' . esc_html( $label ) . '</a></div>' .
			"\n<!-- /wp:button -->\n";
	}
	$hero = preg_replace( '~(</div>\s*<!-- /wp:buttons -->)~', $buttons . '$1', $hero, 1, $changed );
	return $changed ? $hero . "\n\n<!-- wp:shortcode -->\n[csvoprep_latest]\n<!-- /wp:shortcode -->\n\n" . substr( $source, $end ) : null;
}

function setup_home_discovery( $id, $lang ) {
	global $wpdb;
	$post = get_post( $id );
	$backup = 'csvoprep_before_discovery_' . $id;
	if ( ! $post || 'page' !== $post->post_type || 'publish' !== $post->post_status ||
		$lang !== pll_get_post_language( $id ) || (int) pll_get_post( 2756, $lang ) !== $id ||
		(int) get_post_meta( $id, '_edit_lock', true ) > time() - 150 || get_option( $backup ) ) {
		return;
	}
	$updated = discovery_home_content( $post->post_content, $lang );
	if ( ! $updated ) {
		return;
	}
	$before = array( 'ID' => $id, 'post_status' => 'publish', 'post_modified' => $post->post_modified, 'post_content' => $post->post_content );
	if ( ! add_option( $backup, $before, '', false ) ) {
		return;
	}
	// Compare the original again at write time and preserve the saved block markup byte for byte.
	$written = $wpdb->update( $wpdb->posts, array(
		'post_content' => $updated,
		'post_modified' => current_time( 'mysql' ),
		'post_modified_gmt' => current_time( 'mysql', true ),
	), $before );
	if ( 1 === $written ) {
		clean_post_cache( $id );
		do_action( 'litespeed_purge_post', $id );
	} else {
		delete_option( $backup );
	}
}

function setup_company_guide( $key, $titles ) {
	$ids = get_option( 'csvoprep_company_guides', array() );
	$path = 'company/' . $key;
	if ( isset( $ids[ $key ] ) || get_page_by_path( $path ) || URIs::find_uri( $path ) ) {
		return;
	}
	$group = array();
	foreach ( $titles as $lang => $title ) {
		$intro = company_intro( $key, 'zh-tw' === $lang ? 'tw' : $lang );
		$id = wp_insert_post( wp_slash( array(
			'post_type' => 'page', 'post_status' => 'draft', 'post_author' => (int) get_post_field( 'post_author', 2907 ),
			'post_name' => 'company-' . $key . '-' . $lang,
			'post_title' => $title, 'post_excerpt' => $intro,
			'post_content' => "<!-- wp:paragraph -->\n<p>" . esc_html( $intro ) . "</p>\n<!-- /wp:paragraph -->",
			'meta_input' => array( '_csvoprep_company' => $key ),
		) ), true );
		if ( ! $id || is_wp_error( $id ) ) {
			return;
		}
		pll_set_post_language( $id, $lang );
		if ( $lang !== pll_get_post_language( $id ) ) {
			return;
		}
		$group[ $lang ] = $id;
	}
	pll_save_post_translations( $group );
	foreach ( $group as $lang => $id ) {
		if ( $id !== (int) pll_get_post( $group['zh'], $lang ) ) {
			return;
		}
	}
	foreach ( $group as $lang => $id ) {
		wp_publish_post( $id );
		URIs::save_single_uri( $id, $path, false, true );
		update_post_meta( $id, 'auto_update_uri', -1 );
		clean_post_cache( $id );
	}
	$ids[ $key ] = array( 'zh' => $group['zh'], 'tw' => $group['zh-tw'], 'en' => $group['en'] );
	update_option( 'csvoprep_company_guides', $ids, false );
}

// Run once on the original blog, where Polylang and Permalink Manager are ready.
add_action( 'wp', static function () {
	if ( ! is_page( 2907 ) || is_preview() || wp_is_json_request() ||
		'csvoprep.com' !== wp_parse_url( site_url(), PHP_URL_HOST ) ||
		! class_exists( URIs::class ) || ! function_exists( 'pll_save_post_translations' ) ||
		! shortcode_exists( 'csvoprep_latest' ) || ! isset( companies()['roblox'] ) ||
		array_diff( array( 'zh', 'zh-tw', 'en' ), pll_languages_list() ) ||
		! add_option( 'csvoprep_discovery_setup_v1', time(), '', false ) ) {
		return;
	}
	setup_company_guide( 'anthropic', array(
		'zh' => 'Anthropic 笔试与技术面试专题', 'zh-tw' => 'Anthropic 筆試與技術面試專題', 'en' => 'Anthropic assessment and interview guide',
	) );
	setup_company_guide( 'roblox', array(
		'zh' => 'Roblox OA 笔试与游戏测评专题', 'zh-tw' => 'Roblox OA 筆試與遊戲測驗專題', 'en' => 'Roblox OA and game assessment guide',
	) );
	foreach ( array( 2756 => 'zh', 3891 => 'en', 3893 => 'zh-tw' ) as $id => $lang ) {
		setup_home_discovery( $id, $lang );
	}
	do_action( 'litespeed_purge', array( 'F', 'page', 'post', 'category' ) );
}, 2 );

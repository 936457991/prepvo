<?php
/**
 * Plugin Name: CSVOPrep company taxonomy
 */
namespace CSVOPrep\Site;

defined( 'ABSPATH' ) || exit;

const COMPANY_TAX = 'cs_company';

// Company identities are shared by translations. Only their published posts
// and editorial guides are language-specific.
add_action( 'init', static function () {
	register_taxonomy( COMPANY_TAX, 'post', array(
		'labels' => array(
			'name' => '公司', 'singular_name' => '公司', 'menu_name' => '公司',
			'add_new_item' => '添加公司', 'edit_item' => '编辑公司', 'search_items' => '搜索公司',
			'all_items' => '全部公司', 'not_found' => '未找到公司',
		),
		'hierarchical' => true, 'public' => false, 'rewrite' => false, 'query_var' => false,
		'show_ui' => true, 'show_in_rest' => true, 'show_admin_column' => true,
		'show_in_quick_edit' => true,
	) );
}, 5 );

add_filter( 'pll_get_taxonomies', static function ( $taxonomies ) {
	unset( $taxonomies[ COMPANY_TAX ] );
	return $taxonomies;
}, 30 );

// WP counts persisted assignments, including those created during publication.
add_filter( 'manage_edit-' . COMPANY_TAX . '_columns', static function ( $columns ) {
	$columns['posts'] = '已关联文章';
	return $columns;
} );
add_action( 'after-' . COMPANY_TAX . '-table', static function () {
	echo '<p>发布文章时会自动识别公司。这里统计已保存的关联，前台还会按语言展示匹配的历史文章。</p>';
} );

// Initial vocabulary for existing articles. Subsequent additions, aliases
// and priorities are managed in Posts > Companies, not synced from this list.
function company_seed() {
	return array(
		'amazon' => 'Amazon|亚马逊|亞馬遜', 'google' => 'Google|谷歌',
		'stripe' => 'Stripe', 'tiktok' => 'TikTok|Tik Tok|ByteDance|字节跳动|字節跳動',
		'microsoft' => 'Microsoft|微软|微軟', 'anthropic' => 'Anthropic', 'roblox' => 'Roblox',
		'ibm' => 'IBM|International Business Machines', 'openai' => 'OpenAI|Open AI',
		'scale-ai' => 'Scale AI|ScaleAI', 'apple' => 'Apple|苹果|蘋果',
		'harvey' => 'Harvey', 'doordash' => 'DoorDash|Door Dash',
		'mckinsey' => 'McKinsey|麦肯锡|麥肯錫', 'tsmc' => 'TSMC|台积电|台積電|臺積電',
		'uber' => 'Uber', 'hrt' => 'Hudson River Trading|HRT', 'citadel' => 'Citadel',
		'meta' => 'Meta|Facebook', 'capital-one' => 'Capital One|Captital One|CapitalOne|C1',
		'walmart' => 'Walmart|沃尔玛|沃爾瑪', 'two-sigma' => 'Two Sigma|TwoSigma',
		'coinbase' => 'Coinbase', 'linkedin' => 'LinkedIn|领英|領英',
		'akuna' => 'Akuna Capital|Akuna', 'susquehanna' => 'Susquehanna|SIG',
		'airbnb' => 'Airbnb', 'pinterest' => 'Pinterest', 'imc' => 'IMC',
		'ramp' => 'Ramp', 'optiver' => 'Optiver', 'databricks' => 'Databricks',
		'hsbc' => 'HSBC|汇丰|滙豐|匯豐', 'temu' => 'Temu',
	);
}

function company_setup_lock( $option ) {
	$started = (int) get_option( $option );
	if ( $started && $started < time() - 300 ) {
		delete_option( $option );
	}
	return add_option( $option, time(), '', false );
}

add_action( 'init', static function () {
	if ( get_option( 'csvoprep_company_terms_v1' ) || ! company_setup_lock( 'csvoprep_seeding_companies' ) ) {
		return;
	}
	try {
		foreach ( company_seed() as $slug => $entry ) {
			$names = explode( '|', $entry );
			$name = array_shift( $names );
			if ( get_term_by( 'slug', $slug, COMPANY_TAX ) ) {
				continue;
			}
			$term = wp_insert_term( $name, COMPANY_TAX, array( 'slug' => $slug ) );
			if ( is_wp_error( $term ) ) {
				return;
			}
			if ( $names ) {
				update_term_meta( $term['term_id'], 'cs_aliases', implode( ', ', $names ) );
			}
			if ( isset( get_option( 'csvoprep_company_guides', array() )[ $slug ] ) ) {
				update_term_meta( $term['term_id'], 'cs_original_guide', $slug );
			}
		}
		update_option( 'csvoprep_company_terms_v1', 1 );
	} finally {
		delete_option( 'csvoprep_seeding_companies' );
	}
}, 30 );

function company_settings() {
	return array(
		'cs_aliases' => array( '匹配别名', '用逗号分隔，标题和公司搜索均支持别名。文章中手动勾选的公司优先。' ),
		'cs_priority' => array( '置顶顺序', '0 为自动排序，1 最优先。相同顺序按当前语言的公开文章数排列。' ),
		'cs_intro_zh' => array( '专题简介（简体）', '可选。发布关联文章后，系统自动生成专题，无需新建页面。已有专题保留原页面正文。' ),
		'cs_intro_tw' => array( '專題簡介（繁體）', '選填。留空時會自動顯示案例摘要。' ),
		'cs_intro_en' => array( 'Guide introduction (English)', 'Optional. Leave blank to use the article summary.' ),
		'cs_practice_zh' => array( '自测练习（简体）', '选填，留空时使用已有的默认练习。' ),
		'cs_practice_tw' => array( '自我練習（繁體）', '選填，留空時使用既有的預設練習。' ),
		'cs_practice_en' => array( 'Practice exercise (English)', 'Optional. Leave blank to use the default exercise if available.' ),
	);
}

function company_fields( $term = null ) {
	$editing = $term instanceof \WP_Term;
	wp_nonce_field( 'cs_company_settings', 'cs_company_nonce' );
	foreach ( company_settings() as $key => list( $label, $help ) ) {
		$value = $editing ? get_term_meta( $term->term_id, $key, true ) : '';
		echo $editing ? '<tr class="form-field"><th scope="row">' : '<div class="form-field">';
		echo '<label for="' . $key . '">' . esc_html( $label ) . '</label>';
		echo $editing ? '</th><td>' : '';
		$type = 'cs_priority' === $key ? 'type="number" min="0"' : 'type="text"';
		if ( str_starts_with( $key, 'cs_practice_' ) ) {
			echo '<textarea rows="4" id="' . $key . '" name="' . $key . '">' . esc_textarea( $value ) . '</textarea>';
		} else {
			echo '<input ' . $type . ' id="' . $key . '" name="' . $key . '" value="' . esc_attr( $value ) . '">';
		}
		echo '<p class="description">' . esc_html( $help ) . '</p>';
		echo $editing ? '</td></tr>' : '</div>';
	}
}
add_action( COMPANY_TAX . '_add_form_fields', __NAMESPACE__ . '\company_fields' );
add_action( COMPANY_TAX . '_edit_form_fields', __NAMESPACE__ . '\company_fields' );

function save_company_fields( $id ) {
	if ( ! current_user_can( 'manage_categories' ) || ! isset( $_POST['cs_company_nonce'] ) ||
		! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cs_company_nonce'] ) ), 'cs_company_settings' ) ) {
		return;
	}
	foreach ( array_keys( company_settings() ) as $key ) {
		if ( ! isset( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) {
			continue;
		}
		$value = sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
		if ( 'cs_priority' === $key ) {
			$value = max( 0, (int) $value );
		}
		if ( (string) $value === get_term_meta( $id, $key, true ) ) {
			continue;
		}
		if ( update_term_meta( $id, $key, $value ) && preg_match( '/^cs_(intro|practice)_(zh|tw|en)$/', $key, $match ) ) {
			update_term_meta( $id, 'cs_guide_updated_' . $match[2], time() );
		}
	}
}
add_action( 'created_' . COMPANY_TAX, __NAMESPACE__ . '\save_company_fields' );
add_action( 'edited_' . COMPANY_TAX, __NAMESPACE__ . '\save_company_fields' );

// Purge the cached lists once per change request, including REST editor saves.
function refresh_company_pages() {
	do_action( 'csvoprep_company_index_changed' );
	if ( ! has_action( 'shutdown', __NAMESPACE__ . '\purge_company_pages' ) ) {
		add_action( 'shutdown', __NAMESPACE__ . '\purge_company_pages' );
	}
}
function purge_company_pages() {
	do_action( 'litespeed_purge', array( 'F', 'page', 'category', 'H', 'post' ) );
}
foreach ( array( 'created_', 'edited_', 'delete_' ) as $prefix ) {
	add_action( $prefix . COMPANY_TAX, static function () {
		do_action( 'csvoprep_company_catalog_changed' );
		refresh_company_pages();
	} );
}
add_action( 'set_object_terms', static function ( $id, $terms, $ids, $taxonomy ) {
	if ( COMPANY_TAX === $taxonomy ) {
		refresh_company_pages();
	}
}, 10, 4 );
add_action( 'transition_post_status', static function ( $new, $old, $post ) {
	if ( 'post' === $post->post_type && in_array( 'publish', array( $old, $new ), true ) ) {
		refresh_company_pages();
	}
}, 10, 3 );

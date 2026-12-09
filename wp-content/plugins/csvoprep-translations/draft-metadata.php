<?php
namespace CSVOPrep\Translations;

use Permalink_Manager_URI_Functions as URIs;
use Permalink_Manager_Permastructure_Functions as Bases;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

function translated_category( $term, $lang, $source_lang, $ancestors = array() ) {
	$mapped = pll_get_term( $term->term_id, $lang );
	if ( $mapped ) {
		return (int) $mapped;
	}
	if ( in_array( $term->term_id, $ancestors, true ) ) {
		throw new RuntimeException( '原文分类的上级关系存在循环。' );
	}
	$parent = 0;
	if ( $term->parent ) {
		$ancestor = get_term( $term->parent, 'category' );
		if ( ! $ancestor instanceof \WP_Term ) {
			throw new RuntimeException( '找不到原文的上级分类。' );
		}
		$ancestors[] = $term->term_id;
		$parent = translated_category( $ancestor, $lang, $source_lang, $ancestors );
	}
	if ( ! pll_get_term_language( $term->term_id ) ) {
		pll_set_term_language( $term->term_id, $source_lang );
	}
	$group = pll_get_term_translations( $term->term_id );
	$group[ pll_get_term_language( $term->term_id ) ] = $term->term_id;
	$candidates = get_terms( array(
		'taxonomy' => 'category', 'lang' => $lang, 'parent' => $parent, 'name' => $term->name, 'hide_empty' => false,
	) );
	if ( is_wp_error( $candidates ) ) {
		throw new RuntimeException( $candidates->get_error_message() );
	}
	foreach ( $candidates as $candidate ) {
		if ( pll_get_term_language( $candidate->term_id ) !== $lang ) {
			continue;
		}
		$related = pll_get_term_translations( $candidate->term_id );
		if ( array_diff_key( $related, array( $lang => true ) ) ) {
			continue;
		}
		$mapped = (int) $candidate->term_id;
		$group[ $lang ] = $mapped;
		pll_save_term_translations( $group );
		break;
	}
	if ( ! $mapped ) {
		if ( ! function_exists( 'pll_insert_term' ) ) {
			throw new RuntimeException( '请更新 Polylang 至 3.7 或更高版本以创建译文分类。' );
		}
		$result = pll_insert_term( wp_slash( $term->name ), 'category', $lang, array(
			'parent' => $parent, 'slug' => $term->slug . '-' . $lang, 'translations' => $group,
		) );
		if ( is_wp_error( $result ) ) {
			throw new RuntimeException( $result->get_error_message() );
		}
		$mapped = (int) $result['term_id'];
	}
	if ( (int) pll_get_term( $term->term_id, $lang ) !== $mapped || pll_get_term_language( $mapped ) !== $lang ) {
		throw new RuntimeException( '无法关联分类 ' . $term->name );
	}
	return $mapped;
}

function sync_categories( $post, $id, $lang ) {
	$terms = wp_get_object_terms( $post->ID, 'category', array( 'lang' => '' ) );
	if ( is_wp_error( $terms ) ) {
		throw new RuntimeException( $terms->get_error_message() );
	}
	$expected = array();
	foreach ( $terms as $term ) {
		$expected[] = pll_is_translated_taxonomy( 'category' )
			? translated_category( $term, $lang, pll_get_post_language( $post->ID ) )
			: (int) $term->term_id;
	}
	$saved = wp_set_object_terms( $id, $expected, 'category' );
	if ( is_wp_error( $saved ) ) {
		throw new RuntimeException( $saved->get_error_message() );
	}
	$actual = wp_get_object_terms( $id, 'category', array( 'fields' => 'ids', 'lang' => '' ) );
	if ( is_wp_error( $actual ) || array_diff( $expected, $actual ) || array_diff( $actual, $expected ) ) {
		throw new RuntimeException( '译文分类保存后核对失败。' );
	}
}

function source_uri( $post ) {
	$uri = URIs::get_single_uri( $post, false, true );
	if ( '' !== $uri ) {
		return $uri;
	}
	$base = trailingslashit( Bases::get_permalink_base( $post ) );
	$link = get_permalink( $post );
	if ( ! $link || 0 !== strpos( $link, $base ) || strpbrk( $link, '?#' ) !== false ) {
		throw new RuntimeException( '无法从原文固定链接取得路径，请检查 Permalink Manager 设置。' );
	}
	return trim( substr( $link, strlen( $base ) ), '/' );
}

function sync_permalink( $post, $id, $lang ) {
	if ( ! class_exists( URIs::class ) || ! class_exists( Bases::class ) ) {
		throw new RuntimeException( '请启用 Permalink Manager 后重新导入。' );
	}
	$base = untrailingslashit( Bases::get_permalink_base( get_post( $id ) ) );
	if ( $base !== untrailingslashit( get_option( 'home' ) ) . '/' . $lang ) {
		throw new RuntimeException( '请确认 Polylang 使用语言目录，且 Permalink Manager 已启用多语言支持。' );
	}
	$uri = source_uri( $post );
	if ( '' === $uri || URIs::is_uri_duplicated( $uri, $id ) ) {
		throw new RuntimeException( "目标语言的固定链接为空或已被占用：$uri" );
	}
	if ( URIs::get_single_uri( $id, false, true ) !== $uri ) {
		// Copy the approved source URI verbatim. Re-sanitizing a legacy custom URI
		// with today's settings could change its case, punctuation or accents.
		global $permalink_manager_uris;
		$permalink_manager_uris[ $id ] = $uri;
		URIs::save_all_uris();
	}
	$stored = get_option( 'permalink-manager-uris', array() );
	if ( ( $stored[ $id ] ?? '' ) !== $uri ) {
		throw new RuntimeException( 'Permalink Manager 保存的路径与原文不一致。' );
	}
	update_post_meta( $id, 'auto_update_uri', -1 );
	update_post_meta( $id, '_csvoprep_uri_source', $post->ID );
}

// Permalink Manager initially looks up a shared URI without its language directory.
// Select the right sibling before its draft/public checks, including for a native source URI.
add_filter( 'permalink_manager_detected_element_id', static function ( $id, $parts ) {
	if ( ! is_numeric( $id ) || empty( $parts['lang'] ) || ! function_exists( 'pll_get_post' ) ) {
		return $id;
	}
	$target = (int) pll_get_post( $id, $parts['lang'] );
	if ( ! $target || $target === (int) $id ) {
		return $id;
	}
	$source = (int) get_post_meta( $id, '_csvoprep_uri_source', true );
	$sibling_source = (int) get_post_meta( $target, '_csvoprep_uri_source', true );
	$same_group = $source && ( $target === $source || $source === $sibling_source );
	if ( ! $same_group && $sibling_source !== (int) $id ) {
		return $id;
	}
	try {
		return source_uri( get_post( $target ) ) === URIs::get_single_uri( $id, false, true ) ? $target : $id;
	} catch ( RuntimeException $e ) {
		return $id;
	}
}, 8, 2 );

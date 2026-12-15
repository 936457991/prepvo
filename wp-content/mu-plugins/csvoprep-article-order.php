<?php
/**
 * Plugin Name: CSVOPrep article publication order
 * Description: Orders public article lists by the original Simplified Chinese publication date.
 */

namespace CSVOPrep\Site;

defined( 'ABSPATH' ) || exit;

function article_translation_source() {
	static $source = null;
	if ( ! $source && function_exists( 'pll_languages_list' ) ) {
		foreach ( pll_languages_list( array( 'fields' => '' ) ) as $language ) {
			if ( 'zh_CN' === $language->locale ) {
				$source = $language;
				break;
			}
		}
	}
	return $source && pll_current_language() !== $source->slug ? $source : null;
}

function article_date_post( $post ) {
	$post = get_post( $post );
	$lang = article_translation_source();
	if ( ! $post || ! $lang ) {
		return $post;
	}
	$id = pll_get_post( $post->ID, $lang->slug );
	$source = $id ? get_post( $id ) : null;
	return $source && 'post' === $source->post_type && 'publish' === $source->post_status ? $source : $post;
}

// The case directory is a paginated GenerateBlocks query on a static page.
add_filter( 'generateblocks_query_wp_query_args', static function ( $args, $attributes ) {
	if ( 'b12f6a3a' === ( $attributes['uniqueId'] ?? '' ) ) {
		$args['csvoprep_article_list'] = true;
	}
	return $args;
}, 20, 2 );

add_action( 'pre_get_posts', static function ( $query ) {
	if ( is_admin() || $query->is_feed() || $query->is_search() || wp_is_json_request() ) {
		return;
	}
	$type = $query->get( 'post_type' );
	if ( $type && array( 'post' ) !== (array) $type ) {
		return;
	}
	$archive = $query->is_main_query() && ( $query->is_home() || $query->is_category() || $query->is_tag() || $query->is_author() || $query->is_date() );
	if ( ! $archive && ! $query->get( 'csvoprep_article_list' ) ) {
		return;
	}
	$query->set( 'csvoprep_publication_order', true );
	$query->set( 'ignore_sticky_posts', true );
	$query->set( 'orderby', array( 'date' => 'DESC', 'ID' => 'DESC' ) );
} );

// Match Polylang translation groups before LIMIT. An orphan keeps its own
// publication date, and the source ID breaks ties identically across languages.
add_filter( 'posts_clauses', static function ( $clauses, $query ) {
	global $wpdb;
	if ( ! $query->get( 'csvoprep_publication_order' ) ) {
		return $clauses;
	}
	$lang = article_translation_source();
	if ( ! $lang ) {
		return $clauses;
	}
	$clauses['join'] .= $wpdb->prepare(
		" LEFT JOIN (
			SELECT tr.object_id, MAX(original.object_id) AS source_id
			FROM {$wpdb->term_taxonomy} AS groups_tt
			JOIN {$wpdb->term_relationships} AS tr ON tr.term_taxonomy_id = groups_tt.term_taxonomy_id
			JOIN {$wpdb->term_relationships} AS original ON original.term_taxonomy_id = groups_tt.term_taxonomy_id
			JOIN {$wpdb->term_relationships} AS lang ON lang.object_id = original.object_id AND lang.term_taxonomy_id = %d
			WHERE groups_tt.taxonomy = 'post_translations'
			GROUP BY tr.object_id
		) AS cs_map ON cs_map.object_id = {$wpdb->posts}.ID
		LEFT JOIN {$wpdb->posts} AS cs_source ON cs_source.ID = cs_map.source_id
			AND cs_source.post_type = 'post' AND cs_source.post_status = 'publish' ",
		$lang->get_tax_prop( 'language', 'term_taxonomy_id' )
	);
	$clauses['orderby'] = "COALESCE(cs_source.post_date, {$wpdb->posts}.post_date) DESC,
		COALESCE(cs_source.ID, {$wpdb->posts}.ID) DESC, {$wpdb->posts}.ID DESC";
	return $clauses;
}, 20, 2 );

// Load the originals for the visible page together, without their terms or metadata.
add_filter( 'the_posts', static function ( $posts, $query ) {
	if ( ! $posts || ! $query->get( 'csvoprep_publication_order' ) ) {
		return $posts;
	}
	$lang = article_translation_source();
	if ( $lang ) {
		$ids = array_map( static fn( $post ) => pll_get_post( $post->ID, $lang->slug ), $posts );
		_prime_post_caches( array_filter( $ids ), false, false );
	}
	return $posts;
}, 10, 2 );

// GeneratePress renders the native archive loop, outside our custom cards.
add_filter( 'get_the_date', static function ( $date, $format, $post ) {
	global $wp_query;
	if ( 'post' !== $post->post_type || ! in_the_loop() || ! $wp_query->get( 'csvoprep_publication_order' ) || get_the_ID() !== $post->ID ) {
		return $date;
	}
	$source = article_date_post( $post );
	return $source->ID === $post->ID ? $date : get_post_time( $format ?: get_option( 'date_format' ), false, $source, true );
}, 10, 3 );

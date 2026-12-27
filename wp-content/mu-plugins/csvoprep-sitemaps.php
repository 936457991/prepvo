<?php
/**
 * Plugin Name: CSVOPrep multilingual AIOSEO sitemaps
 */
namespace CSVOPrep\Site;

defined( 'ABSPATH' ) || exit;

// Status-only publication can leave the UTC fields at MySQL's zero date.
// Convert the corresponding local field in the site timezone, never the server timezone.
function sitemap_post_time( $post ) {
	$latest = 0;
	foreach ( array( 'post_date', 'post_modified' ) as $field ) {
		$gmt = $post->{ $field . '_gmt' } ?? '';
		if ( $gmt <= '1970-01-01 00:00:00' && ( $post->$field ?? '' ) > '1970-01-01 00:00:00' ) {
			$gmt = get_gmt_from_date( $post->$field );
		}
		$time = $gmt > '1970-01-01 00:00:00' ? strtotime( $gmt . ' UTC' ) : 0;
		if ( $time > $latest && $time <= time() ) {
			$latest = $time;
		}
	}
	return $latest;
}

function sitemap_date( $timestamp ) {
	// AIOSEO skips empty lastmod fields. Don't invent a date for unknown content.
	return $timestamp ? gmdate( DATE_W3C, $timestamp ) : '';
}

add_filter( 'aioseo_sitemap_post', static function ( $entry, $id, $type ) {
	if ( in_array( $type, array( 'page', 'post' ), true ) && ( $entry['lastmod'] ?? '' ) < '1971-' ) {
		$entry['lastmod'] = sitemap_date( sitemap_post_time( get_post( $id ) ) );
	}
	return $entry;
}, 20, 3 );

// Use the same language-specific public membership as the rendered guides.
// Existing editorial Pages remain subject to AIOSEO's own inclusion rules.
function sitemap_company_pages( $entries, $type ) {
	if ( 'page' !== $type || ! get_option( 'blog_public' ) || ! function_exists( 'pll_home_url' ) ) {
		return $entries;
	}
	$directories = get_option( 'csvoprep_directory_pages', array() );
	$guides = get_option( 'csvoprep_company_guides', array() );
	$catalog = company_catalog();
	$positions = array();
	foreach ( $entries as $position => $entry ) {
		if ( ! empty( $entry['loc'] ) ) {
			$positions[ $entry['loc'] ] = $position;
		}
	}
	$extra = array();
	foreach ( array( 'zh' => 'zh', 'tw' => 'zh-tw', 'en' => 'en' ) as $locale => $lang ) {
		$directory = $directories[ $locale ] ?? 0;
		$url = $directory ? get_permalink( $directory ) : '';
		// Anchor virtual guides to the sitemap chunk containing their directory.
		$include = $url && isset( $positions[ $url ] ) && 'publish' === get_post_status( $directory )
			&& '' === get_post_field( 'post_password', $directory, 'raw' ) && pll_get_post_language( $directory ) === $lang;
		$groups = company_membership( $lang )['companies'];
		$articles = article_index( $lang );
		$directory_time = $include ? sitemap_post_time( get_post( $directory ) ) : 0;
		foreach ( $catalog as $key => $company ) {
			$ids = $groups[ $key ] ?? array();
			$latest = 0;
			foreach ( $ids as $id ) {
				$latest = max( $latest, sitemap_post_time( $articles[ $id ] ) );
			}
			$directory_time = max( $directory_time, $latest );
			$updated = (int) get_term_meta( $company['id'], 'cs_guide_updated_' . $locale, true );
			if ( $updated <= time() ) {
				$latest = max( $latest, $updated );
			}
			$page = $guides[ $company['guide_key'] ][ $locale ] ?? 0;
			if ( $page ) {
				$link = get_permalink( $page );
				if ( ! isset( $positions[ $link ] ) ) {
					continue;
				}
				$position = $positions[ $link ];
				if ( ! company_is_indexable( $ids ) ) {
					unset( $entries[ $position ] );
					continue;
				}
				$entries[ $position ]['lastmod'] = sitemap_date( max( $latest, sitemap_post_time( get_post( $page ) ) ) );
			} elseif ( $include && company_is_indexable( $ids ) ) {
				$link = company_template_url( $key, $lang );
				if ( ! isset( $positions[ $link ] ) ) {
					$extra[ $link ] = array(
						'loc' => $link, 'lastmod' => sitemap_date( $latest ), 'changefreq' => 'weekly', 'priority' => 0.7,
					);
				}
			}
		}
		if ( $include ) {
			$entries[ $positions[ $url ] ]['lastmod'] = sitemap_date( $directory_time );
		}
	}
	return array_merge( array_values( $entries ), array_values( $extra ) );
}
add_filter( 'aioseo_sitemap_posts', __NAMESPACE__ . '\sitemap_company_pages', 20, 2 );

// The root index normally tracks only Page edits. An article update can also
// change page-sitemap.xml, even if no WordPress Page has been saved.
add_filter( 'aioseo_sitemap_indexes', static function ( $indexes ) {
	$sitemap = aioseo()->sitemap;
	foreach ( $indexes as $i => $index ) {
		$path = wp_parse_url( $index['loc'], PHP_URL_PATH );
		if ( ! $path || basename( $path ) !== 'page-' . $sitemap->filename . '.xml' ) {
			continue;
		}
		$pages = $sitemap->content->posts( 'page' );
		if ( $pages ) {
			$indexes[ $i ]['count'] = count( $pages );
			$dates = array_filter( array_column( $pages, 'lastmod' ) );
			$indexes[ $i ]['lastmod'] = $dates ? max( $dates ) : '';
		}
	}
	return $indexes;
}, 20 );

// Resolve all terms of one taxonomy together instead of querying posts per URL.
function sitemap_term_times( $taxonomy ) {
	global $wpdb;
	static $times = array();
	$version = wp_cache_get_last_changed( 'posts' ) . wp_cache_get_last_changed( 'terms' );
	if ( ( $times[ $taxonomy ]['version'] ?? '' ) === $version ) {
		return $times[ $taxonomy ]['dates'];
	}
	$rows = $wpdb->get_results( $wpdb->prepare(
		"SELECT tt.term_id, p.post_date, p.post_date_gmt, p.post_modified, p.post_modified_gmt
		 FROM $wpdb->term_taxonomy tt
		 JOIN $wpdb->term_relationships tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
		 JOIN $wpdb->posts p ON p.ID = tr.object_id
		 WHERE tt.taxonomy = %s AND p.post_type = 'post' AND p.post_status = 'publish' AND p.post_password = ''",
		$taxonomy
	) );
	$dates = array();
	foreach ( $rows as $row ) {
		$dates[ $row->term_id ] = max( $dates[ $row->term_id ] ?? 0, sitemap_post_time( $row ) );
	}
	$times[ $taxonomy ] = array( 'version' => $version, 'dates' => $dates );
	return $dates;
}

add_filter( 'aioseo_sitemap_term', static function ( $entry, $id, $taxonomy ) {
	if ( ! in_array( $taxonomy, array( 'category', 'language' ), true ) ) {
		return $entry;
	}
	$times = sitemap_term_times( $taxonomy );
	$latest = $times[ $id ] ?? 0;
	if ( 'category' === $taxonomy ) {
		foreach ( get_term_children( $id, $taxonomy ) as $child ) {
			$latest = max( $latest, $times[ $child ] ?? 0 );
		}
	}
	$entry['lastmod'] = sitemap_date( $latest );
	return $entry;
}, 20, 3 );

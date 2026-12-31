<?php
/**
 * Plugin Name: CSVOPrep company page cache dependencies
 */
namespace CSVOPrep\Site;

defined( 'ABSPATH' ) || exit;

// LiteSpeed reads its "all pages" setting after this hook for each post.
// Scope the override to articles. Keep Page saves and explicit purges intact.
function keep_static_pages() {
	remove_filter( 'litespeed_conf_load_option_purge-post_p', __NAMESPACE__ . '\keep_static_pages' );
	return false;
}
add_action( 'litespeed_api_purge_post', static function ( $id ) {
	remove_filter( 'litespeed_conf_load_option_purge-post_p', __NAMESPACE__ . '\keep_static_pages' );
	if ( 'post' === get_post_type( $id ) ) {
		add_filter( 'litespeed_conf_load_option_purge-post_p', __NAMESPACE__ . '\keep_static_pages' );
	}
} );

// Keep the HTML cache separate from the per-request title and company indexes.
// LiteSpeed deduplicates tags and sends headers at shutdown priority zero.
function refresh_company_pages( $id = 0, $membership = true ) {
	do_action( 'csvoprep_company_index_changed' );
	if ( ! has_action( 'litespeed_purge' ) ) {
		return;
	}
	if ( ! $id ) {
		do_action( 'litespeed_purge', 'cs-catalog' );
		return;
	}
	$lang = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $id ) : 'zh';
	$lang = 'zh-tw' === $lang ? 'tw' : $lang;
	$tags = array( 'cs-ref-' . $id );
	if ( ! $lang ) {
		// A REST insert may not yet have a language. Resolve it after Polylang.
		if ( ! doing_action( 'shutdown' ) ) {
			add_action( 'shutdown', static function () use ( $id, $membership ) {
				refresh_company_pages( $id, $membership );
			}, -1 );
			return;
		}
		$tags[] = 'cs-catalog';
	} else {
		$tags[] = 'cs-blog-' . $lang;
		if ( $membership ) {
			$tags[] = 'cs-lists-' . $lang;
			$tags[] = 'cs-fallback-' . $lang;
			$terms = wp_get_object_terms( $id, COMPANY_TAX, array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$tags[] = 'cs-peers-' . $lang . '-' . $term;
					$tags[] = 'cs-guide-' . $term;
				}
			}
		}
	}
	do_action( 'litespeed_purge', $tags );
}

add_action( 'wp', static function () {
	if ( is_admin() || is_feed() || wp_is_json_request() || ! has_action( 'litespeed_tag_add' ) ) {
		return;
	}
	$lang = language();
	if ( is_singular( 'post' ) ) {
		do_action( 'litespeed_tag_add', array( 'cs-catalog', 'cs-ref-' . get_queried_object_id() ) );
	} elseif ( is_page() && translated_page( 2907 ) ) {
		do_action( 'litespeed_tag_add', 'cs-blog-' . $lang );
	}
}, 20 );

add_action( 'set_object_terms', static function ( $id, $terms, $ids, $taxonomy, $append, $old ) {
	if ( in_array( $taxonomy, array( COMPANY_TAX, 'category', 'language', 'post_translations' ), true ) &&
		'post' === get_post_type( $id ) && 'publish' === get_post_status( $id ) &&
		( array_diff( $ids, $old ) || ( ! $append && array_diff( $old, $ids ) ) ) ) {
		refresh_company_pages( 'language' === $taxonomy && $old ? 0 : $id );
	}
}, 10, 6 );

// A removed company no longer appears in wp_get_object_terms(). Its other
// language guides may still link to a translation that has just disappeared.
add_action( 'deleted_term_relationships', static function ( $id, $tt_ids, $taxonomy ) {
	if ( COMPANY_TAX !== $taxonomy ) {
		return;
	}
	foreach ( $tt_ids as $tt_id ) {
		$term = get_term_by( 'term_taxonomy_id', $tt_id, COMPANY_TAX );
		if ( $term ) {
			do_action( 'litespeed_purge', 'cs-guide-' . $term->term_id );
		}
	}
}, 10, 3 );

foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $event ) {
	add_action( $event, static function ( $meta_id, $id, $key ) {
		if ( '_thumbnail_id' === $key && 'post' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ) {
			refresh_company_pages( $id );
		}
	}, 10, 3 );
}

// Translated cards use the source publication date for display and ordering.
function refresh_translation_dates( $id ) {
	if ( function_exists( 'pll_get_post_translations' ) && 'zh' === pll_get_post_language( $id ) ) {
		foreach ( pll_get_post_translations( $id ) as $translation ) {
			if ( (int) $translation !== (int) $id ) {
				refresh_company_pages( $translation );
			}
		}
	}
}

add_action( 'transition_post_status', static function ( $new, $old, $post ) {
	if ( 'post' !== $post->post_type || $new === $old || ! in_array( 'publish', array( $old, $new ), true ) ) {
		return;
	}
	refresh_company_pages( $post->ID );
	refresh_translation_dates( $post->ID );
}, 10, 3 );

// Permanent deletion can bypass the trash transition. Read terms before removal.
add_action( 'before_delete_post', static function ( $id, $post ) {
	if ( 'post' === $post->post_type && 'publish' === $post->post_status ) {
		refresh_company_pages( $id );
		refresh_translation_dates( $id );
	}
}, 10, 2 );

add_action( 'wp_after_insert_post', static function ( $id, $post, $update, $before ) {
	if ( 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
		return;
	}
	if ( $before && 'publish' === $before->post_status ) {
		// A body-only edit can change the blog excerpt but not every company list.
		$changed = $before->post_title !== $post->post_title || $before->post_date !== $post->post_date ||
			$before->post_name !== $post->post_name || $before->post_password !== $post->post_password;
		refresh_company_pages( $id, $changed );
		if ( $before->post_date !== $post->post_date ) {
			refresh_translation_dates( $id );
		}
		return;
	}
	if ( '' === $post->post_password && function_exists( 'pll_get_post_language' ) ) {
		schedule_list_warmup( pll_get_post_language( $id ) );
	}
}, 40, 4 );

// Coalesce releases and publications per language. Never wait for a loopback
// in the visitor's or editor's request.
function schedule_list_warmup( $lang ) {
	if ( defined( 'LITESPEED_ON' ) && $lang && ! wp_next_scheduled( 'csvoprep_warm_lists', array( $lang ) ) ) {
		wp_schedule_single_event( time() + 60, 'csvoprep_warm_lists', array( $lang ) );
	}
}

add_action( 'csvoprep_warm_lists', static function ( $lang ) {
	if ( ! defined( 'LITESPEED_ON' ) || ! function_exists( 'pll_home_url' ) || ! in_array( $lang, array( 'zh', 'zh-tw', 'en' ), true ) ) {
		return;
	}
	$home = pll_home_url( $lang );
	if ( ! $home || wp_parse_url( $home, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
		return;
	}
	$args = array( 'timeout' => 5, 'redirection' => 0, 'limit_response_size' => 512000 );
	if ( 'zh' === $lang ) {
		// LiteSpeed varies by both Mobile user agent and WebP support.
		wp_safe_remote_get( $home, $args + array(
			'user-agent' => 'CSVOPrep Mobile Cache Warmer',
			'headers'    => array( 'Accept' => 'text/html,image/webp' ),
		) );
	}
	foreach ( array( $home, trailingslashit( $home ) . 'blog/' ) as $url ) {
		wp_safe_remote_get( $url, $args );
	}
} );

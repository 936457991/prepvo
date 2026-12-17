<?php
/**
 * Plugin Name: CSVOPrep GeneratePress frontend
 * Description: Shared navigation, responsive layout and localized page metadata.
 */

namespace CSVOPrep\Site;

defined( 'ABSPATH' ) || exit;

// Forced guest optimizations remove dynamic menu rules. Keep the remaining
// HTML, asset and media optimizations available to LiteSpeed.
add_filter( 'litespeed_conf_load_option_guest_optm', '__return_false' );
add_filter( 'litespeed_conf_load_option_optm-ucss', '__return_false' );
// The versioned layout stylesheet must remain available through LiteSpeed rebuilds.
add_filter( 'litespeed_optimize_css_excludes', static function ( $files ) {
	$files[] = 'csvoprep-site.css';
	return $files;
} );

function language() {
	$locale = function_exists( 'pll_current_language' ) ? pll_current_language( 'locale' ) : get_locale();
	return 'zh_TW' === $locale ? 'tw' : ( str_starts_with( (string) $locale, 'en' ) ? 'en' : 'zh' );
}

function translated_page( $source_id ) {
	if ( ! is_page() ) {
		return false;
	}

	$id = function_exists( 'pll_get_post' ) ? pll_get_post( $source_id ) : $source_id;
	return is_page( $id ?: $source_id );
}

function page_meta( $title, $description ) {
	add_filter( 'aioseo_title', static function () use ( $title ) {
		return $title . ' - CSVOPrep';
	} );
	add_filter( 'aioseo_description', static function () use ( $description ) {
		return $description;
	} );
	add_filter( 'the_title', static function ( $current, $id = 0 ) use ( $title ) {
		return get_queried_object_id() === (int) $id ? $title : $current;
	}, 20, 2 );

	foreach ( array( 'aioseo_facebook_tags' => 'og:', 'aioseo_twitter_tags' => 'twitter:' ) as $hook => $prefix ) {
		add_filter( $hook, static function ( $tags ) use ( $prefix, $title, $description ) {
			$tags[ $prefix . 'title' ]       = $title . ' - CSVOPrep';
			$tags[ $prefix . 'description' ] = $description;
			return $tags;
		} );
	}
}

add_action( 'wp', static function () {
	if ( is_admin() || is_feed() || is_embed() || wp_is_json_request() ) {
		return;
	}

	add_filter( 'generate_logo', static function ( $url ) {
		$id = get_theme_mod( 'custom_logo' );
		$thumb = $id ? wp_get_attachment_image_src( $id, 'thumbnail' ) : false;
		return $thumb && $thumb[1] === $thumb[2] && $thumb[1] >= 90 ? $thumb[0] : $url;
	} );
	add_filter( 'litespeed_media_lazy_img_cls_excludes', static function ( $classes ) {
		$classes[] = 'is-logo-image';
		$classes[] = 'wp-image-3269'; // Sidebar WeChat code, visible above the fold on desktop.
		return $classes;
	} );

	add_filter( 'generate_mobile_menu_media_query', static function () {
		return '(max-width: 1100px)';
	}, 20 );

	add_action( 'wp_enqueue_scripts', static function () {
		wp_enqueue_style(
			'csvoprep-site',
			// Keep WordPress's filemtime version in the CDN cache key.
			plugins_url( 'csvoprep-site.css', __FILE__ ) . '?_litespeed_rm_qs=0',
			array( 'generate-style' ),
			filemtime( __DIR__ . '/csvoprep-site.css' )
		);
	}, 25 );

	// Refresh the front page for this stylesheet change, including older releases if skipped.
	$version = '16';
	$previous = get_option( 'csvoprep_site_layout_version' );
	if ( has_action( 'litespeed_purge' ) && $previous !== $version && update_option( 'csvoprep_site_layout_version', $version, false ) ) {
		$tags = array( 'F' );
		if ( '15' !== $previous ) {
			$tags = array_merge( $tags, array( 'page', 'category', 'H', 'post', 'tag', 'author', 'day', 'month', 'year' ) );
		}
		do_action( 'litespeed_purge', $tags );
	}
} );

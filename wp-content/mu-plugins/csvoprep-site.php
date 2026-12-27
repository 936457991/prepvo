<?php
/**
 * Plugin Name: CSVOPrep GeneratePress frontend
 * Description: Shared navigation, responsive layout and localized page metadata.
 */

namespace CSVOPrep\Site;

defined( 'ABSPATH' ) || exit;

// Do not send a temporary guest page that reloads after guest.vary.php.
// Ordinary page caching and its logged-in and mobile variants stay enabled.
add_filter( 'litespeed_conf_load_option_guest', '__return_false' );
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
		// Replace only the current Open Sans request. A future theme font
		// selection (including a second family) must still load normally.
		$fonts = wp_styles()->registered['generate-google-fonts']->src ?? '';
		wp_parse_str( (string) wp_parse_url( $fonts, PHP_URL_QUERY ), $args );
		if ( wp_style_is( 'generate-google-fonts' ) && preg_match( '/^Open Sans(?::[^|]*)?$/', $args['family'] ?? '' ) &&
			is_readable( __DIR__ . '/csvoprep-fonts/open-sans-latin-wght-normal.woff2' ) ) {
			wp_dequeue_style( 'generate-google-fonts' );
			$url = esc_url_raw( plugins_url( 'csvoprep-fonts/open-sans-latin-wght-normal.woff2', __FILE__ ) );
			wp_add_inline_style( 'csvoprep-site', "@font-face{font-family:'Open Sans';font-weight:300 800;font-display:swap;src:url('$url') format('woff2');unicode-range:U+0000-00FF,U+0131,U+0152-0153,U+2000-206F,U+20AC,U+2122}" );
		}
		// Let WordPress reject defer if another enqueued script needs synchronous jQuery.
		if ( ! is_user_logged_in() && ! is_customize_preview() ) {
			wp_script_add_data( 'jquery-core', 'strategy', 'defer' );
		}
	}, 25 );

	// Refresh cached directory, company, article and page markup once per release.
	$version = '23';
	$previous = get_option( 'csvoprep_site_layout_version' );
	if ( has_action( 'litespeed_purge' ) && $previous !== $version && update_option( 'csvoprep_site_layout_version', $version, false ) ) {
		do_action( 'litespeed_purge', array( 'F', 'page', 'category', 'H', 'post', 'tag', 'author', 'day', 'month', 'year' ) );
	}
} );

<?php
/**
 * Plugin Name: CSVOPrep blog layout
 * Description: Keeps the Chinese case list readable across desktop, tablet and phone widths.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'wp', static function () {
	if ( ! is_page( 2907 ) ) {
		return;
	}

	// LiteSpeed's guest CSS drops the GeneratePress dropdown rules on this page.
	if ( ! defined( 'LITESPEED_NO_PAGEOPTM' ) ) {
		define( 'LITESPEED_NO_PAGEOPTM', true );
	}

	// Invalidate cached variants of this list once when its layout changes.
	if ( has_action( 'litespeed_purge_url' ) && update_option( 'csvoprep_blog_layout_version', '1', false ) ) {
		do_action( 'litespeed_purge_url', get_permalink( 2907 ) );
	}

	add_filter( 'generate_mobile_menu_media_query', static function () {
		return '(max-width: 1024px)';
	}, 20 );

	// GenerateBlocks sets both filters at priority 100 for each card.
	add_filter( 'excerpt_length', static function () {
		return 55;
	}, 110 );
	add_filter( 'excerpt_more', static function () {
		return '…';
	}, 110 );
	add_filter( 'generateblocks_dynamic_tag_replacement', static function ( $value, $tag ) {
		if ( 'post_date' === $tag['tag'] && '52b92314' === ( $tag['block']['attrs']['uniqueId'] ?? '' ) ) {
			return get_the_date( 'Y-m-d', $tag['options']['id'] ?? get_the_ID() );
		}
		return $value;
	}, 20, 2 );

	add_action( 'wp_enqueue_scripts', static function () {
		wp_add_inline_style( 'generate-style', '
			.wp-block-search__label.screen-reader-text { width: 1px; }
			#latest-article .gb-element-733c2acb { padding-block: 24px 36px; }
			#latest-article .gb-loop-item {
				display: flex;
				flex-direction: column;
				overflow-wrap: anywhere;
			}
			#latest-article .gb-media-46f33b3d {
				object-fit: contain;
				background: white;
			}
			#latest-article .gb-element-8ba48021 { flex: 1; }
			#latest-article .gb-text-945867ce {
				margin-top: auto;
				padding-inline: 12px;
			}
			#latest-article .gb-query-loop-pagination,
			#latest-article .gb-query-loop-pagination nav { flex-wrap: wrap; }
			@media (max-width: 1100px) and (min-width: 601px) {
				#latest-article .gb-looper-e75fb7a3 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
			}
			@media (max-width: 600px) {
				#latest-article .gb-query-loop-pagination :is(.page-numbers, .gb-text) { padding: 10px; }
				#latest-article .gb-element-733c2acb { padding: 16px; }
			}
			@media (max-width: 360px) {
				#site-navigation .navigation-branding .main-title { font-size: 18px; }
				#site-navigation .menu-toggle { padding-inline: 10px; }
			}
		' );
	}, 20 );
} );

<?php
/**
 * Plugin Name: CSVOPrep blog layout
 * Description: Keeps the multilingual case list readable across desktop, tablet and phone widths.
 */

namespace CSVOPrep\Site;

defined( 'ABSPATH' ) || exit;

add_action( 'wp', static function () {
	if ( ! translated_page( 2907 ) ) {
		return;
	}

	$lang = language();
	$titles = array( 'zh' => '案例分享', 'tw' => '案例分享', 'en' => 'Interview Experiences' );
	$descriptions = array(
		'zh' => '浏览海外科技公司的笔试和面试经验，了解 OA 题型、技术面试流程、编程与系统设计的准备方法。',
		'tw' => '瀏覽海外科技公司的筆試與面試心得，了解 OA 題型、技術面試流程、程式設計與系統設計的準備方法。',
		'en' => 'Explore online assessments and interview experiences at technology companies, including coding rounds, system design and practical preparation tips.',
	);
	page_meta( $titles[ $lang ], $descriptions[ $lang ] );
	$page = filter_input( INPUT_GET, 'query-b12f6a3a-page', FILTER_VALIDATE_INT );
	if ( $page > 1 ) {
		$url = add_query_arg( 'query-b12f6a3a-page', $page, get_permalink( get_queried_object_id() ) );
		add_filter( 'aioseo_canonical_url', static fn() => $url, 30 );
		add_filter( 'aioseo_title', static fn() => $titles[ $lang ] . ' · ' . $page . ' - CSVOPrep', 30 );
	}
	add_filter( 'generate_show_title', '__return_true', 30 );
	add_filter( 'litespeed_media_lazy_img_cls_excludes', static function ( $classes ) {
		$classes[] = 'gb-media-46f33b3d';
		return $classes;
	} );

	add_filter( 'the_content', static function ( $html ) use ( $lang ) {
		if ( ! str_contains( $html, 'id="latest-article"' ) ) {
			return $html;
		}
		$labels = array(
			'zh' => array( '阅读更多', '上一页', '下一页' ),
			'tw' => array( '閱讀更多', '上一頁', '下一頁' ),
			'en' => array( 'Read more', 'Previous', 'Next' ),
		);
		$images = new \WP_HTML_Tag_Processor( $html );
		$count  = 0;
		while ( $images->next_tag( array( 'tag_name' => 'IMG', 'class_name' => 'gb-media-46f33b3d' ) ) ) {
			$images->set_attribute( 'loading', ++$count <= 3 ? 'eager' : 'lazy' );
			$images->set_attribute( 'sizes', '(max-width: 600px) 94vw, (max-width: 768px) 46vw, (max-width: 1100px) 32vw, 240px' );
		}
		return directory_links() . str_replace(
			array( '>阅读更多</a>', '>Previous</a>', '>Next</a>' ),
			array_map( static fn( $label ) => '>' . $label . '</a>', $labels[ $lang ] ),
			$images->get_updated_html()
		);
	}, 20 );

	// GenerateBlocks sets both filters at priority 100 for each card.
	add_filter( 'excerpt_length', static function () use ( $lang ) {
		return 'en' === $lang ? 24 : 55;
	}, 110 );
	add_filter( 'excerpt_more', static function () {
		return '…';
	}, 110 );
	add_filter( 'generateblocks_dynamic_tag_replacement', static function ( $value, $tag ) {
		if ( 'post_date' === $tag['tag'] && '52b92314' === ( $tag['block']['attrs']['uniqueId'] ?? '' ) ) {
			return get_the_date( 'Y-m-d', article_date_post( $tag['options']['id'] ?? get_the_ID() ) );
		}
		return $value;
	}, 20, 2 );

	add_action( 'wp_enqueue_scripts', static function () {
		wp_add_inline_style( 'generate-style', '
			#primary .inside-article { padding: 0; }
			.inside-article > .entry-header { padding: 22px 20px 0; }
			.inside-article > .entry-header .entry-title { font-size: clamp(24px, 3vw, 32px); }
			#primary .inside-article > .entry-content { margin-top: 0; }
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
			/* Override the two-line WPCode rules only in the case list. */
			#latest-article .gb-loop-item .length-limit {
				display: block !important;
				max-height: none !important;
				-webkit-line-clamp: unset !important;
				line-clamp: none !important;
				margin-bottom: 14px;
			}
			#latest-article .gb-loop-item p.expert {
				-webkit-line-clamp: 3 !important;
				line-clamp: 3 !important;
				max-height: 4.8em !important;
			}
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
		' );
	}, 20 );
} );

<?php
/**
 * Plugin Name: CSVOPrep blog layout
 * Description: Keeps the multilingual case list readable across desktop, tablet and phone widths.
 */

namespace CSVOPrep\Site;

defined( 'ABSPATH' ) || exit;

const BLOG_PAGE_KEY = 'query-b12f6a3a-page';

function case_search( $posts_only = true, $query = '' ) {
	$label = $posts_only ? local_text( '搜索全部案例', '搜尋全部案例', 'Search all experiences' ) : local_text( '搜索全站', '搜尋全站', 'Search the site' );
	$hint  = $posts_only ? local_text( '输入公司、岗位或题型', '輸入公司、職缺或題型', 'Company, role, topic' ) : $label;
	return sprintf(
		'<form class="cs-case-search" role="search" method="get" action="%s" aria-label="%s">
			%s<input type="search" name="s" aria-label="%s" placeholder="%s" value="%s" required>
			<button type="submit">%s</button>
		</form>',
		esc_url( local_url( '' ) ), esc_attr( $label ), $posts_only ? '<input type="hidden" name="post_type" value="post">' : '',
		esc_attr( $label ), esc_attr( $hint ), esc_attr( $query ),
		esc_html( local_text( '搜索', '搜尋', 'Search' ) )
	);
}

// The directory is a GenerateBlocks query on a static page, not a paged WP archive.
function blog_page_size() {
	$blocks = parse_blocks( get_queried_object()->post_content );
	while ( $blocks ) {
		$block = array_pop( $blocks );
		if ( 'generateblocks/query' === $block['blockName'] && 'b12f6a3a' === ( $block['attrs']['uniqueId'] ?? '' ) ) {
			return (int) ( $block['attrs']['query']['posts_per_page'] ?? get_option( 'posts_per_page' ) );
		}
		if ( ! empty( $block['innerBlocks'] ) ) {
			array_push( $blocks, ...$block['innerBlocks'] );
		}
	}
	return 0;
}

function paged_blog_links( $page, $title ) {
	$base = get_permalink( get_queried_object_id() );
	$size = blog_page_size();
	if ( $size > 0 && function_exists( 'pll_count_posts' ) && $page > ceil( pll_count_posts( pll_current_language() ) / $size ) ) {
		// The last page can disappear after a post is unpublished.
		add_action( 'template_redirect', static function () use ( $base ) {
			if ( wp_safe_redirect( $base, 302 ) ) {
				exit;
			}
		} );
		return;
	}
	$url  = add_query_arg( BLOG_PAGE_KEY, $page, $base );
	$name = $title . ' · ' . $page . ' - CSVOPrep';
	add_filter( 'aioseo_canonical_url', static fn() => $url, 30 );
	add_filter( 'aioseo_title', static fn() => $name, 30 );
	foreach ( array( 'aioseo_facebook_tags' => 'og:title', 'aioseo_twitter_tags' => 'twitter:title' ) as $hook => $key ) {
		add_filter( $hook, static function ( $tags ) use ( $key, $name ) {
			$tags[ $key ] = $name;
			return $tags;
		}, 30 );
	}
	add_filter( 'aioseo_schema_output', static function ( $nodes ) use ( $url, $base ) {
		foreach ( $nodes as &$node ) {
			if ( 'WebPage' === ( $node['@type'] ?? '' ) && $base === ( $node['url'] ?? '' ) ) {
				$node['url'] = $url;
				$node['@id'] = $url . '#webpage';
			}
		}
		return $nodes;
	} );

	// Polylang uses the same translation URL for the language menu and hreflang.
	// For a shorter translation, keep the menu usable but omit the false alternate.
	add_filter( 'pll_translation_url', static function ( $link, $slug ) use ( $page, $size ) {
		if ( ! $link || ( $size > 0 && $page > ceil( pll_count_posts( $slug ) / $size ) ) ) {
			return $link;
		}
		return add_query_arg( BLOG_PAGE_KEY, $page, $link );
	}, 20, 2 );
	add_filter( 'pll_rel_hreflang_attributes', static function ( $links ) use ( $page ) {
		$links = array_filter( $links, static function ( $link ) use ( $page ) {
			wp_parse_str( (string) wp_parse_url( $link, PHP_URL_QUERY ), $args );
			return (string) $page === ( $args[ BLOG_PAGE_KEY ] ?? '' );
		} );
		return count( $links ) > 1 ? $links : array();
	} );
}

add_action( 'wp', static function () {
	if ( is_admin() || wp_is_json_request() || is_feed() || ! translated_page( 2907 ) ) {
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
	$page = filter_input( INPUT_GET, BLOG_PAGE_KEY, FILTER_VALIDATE_INT );
	if ( $page > 1 ) {
		paged_blog_links( $page, $titles[ $lang ] );
	}
	add_filter( 'generate_show_title', '__return_true', 30 );
	// Offer one language-specific article search above the cards on all widths.
	add_filter( 'render_block_generateblocks/element', static function ( $html, $block ) {
		return 'ca749091' === ( $block['attrs']['uniqueId'] ?? '' ) && str_contains( $html, 'wp-block-search' ) ? '' : $html;
	}, 40, 2 );
	add_filter( 'litespeed_media_lazy_img_cls_excludes', static function ( $classes ) {
		$classes[] = 'gb-media-46f33b3d';
		return $classes;
	} );

	// Limit normalization to this pager. GenerateBlocks can copy tracking and cache
	// parameters into its numbered links, including the link back to page one.
	add_filter( 'render_block_generateblocks/element', static function ( $html, $block ) {
		if ( 'b384802b' !== ( $block['attrs']['uniqueId'] ?? '' ) ) {
			return $html;
		}
		$links = new \WP_HTML_Tag_Processor( $html );
		$base  = get_permalink( get_queried_object_id() );
		while ( $links->next_tag() ) {
			if ( 'NAV' === $links->get_tag() ) {
				$links->set_attribute( 'aria-label', local_text( '案例分页', '案例分頁', 'Case study pages' ) );
			}
			if ( 'A' !== $links->get_tag() ) {
				continue;
			}
			wp_parse_str( (string) wp_parse_url( (string) $links->get_attribute( 'href' ), PHP_URL_QUERY ), $args );
			if ( ! isset( $args[ BLOG_PAGE_KEY ] ) && ! $links->has_class( 'page-numbers' ) ) {
				continue;
			}
			$number = filter_var( $args[ BLOG_PAGE_KEY ] ?? 1, FILTER_VALIDATE_INT );
			$links->set_attribute( 'href', $number > 1 ? add_query_arg( BLOG_PAGE_KEY, $number, $base ) : $base );
		}
		return $links->get_updated_html();
	}, 30, 2 );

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
			if ( framed_preview( (int) $images->get_attribute( 'width' ), (int) $images->get_attribute( 'height' ) ) ) {
				$images->add_class( 'cs-framed' );
			}
			$eager = 1 === ++$count;
			$images->set_attribute( 'loading', $eager ? 'eager' : 'lazy' );
			$images->set_attribute( 'sizes', ( $eager ? '' : 'auto, ' ) . '(max-width: 600px) 26vw, (max-width: 768px) 46vw, (max-width: 1100px) 32vw, 240px' );
			if ( ! $eager ) {
				$images->remove_attribute( 'fetchpriority' );
			}
		}
		// Separate the translated label from the date so compact rows can omit it.
		$html = preg_replace(
			'~(<p\b[^>]*\bgb-text-52b92314\b[^>]*>)([^<]*?)(\d{4}-\d{2}-\d{2})</p>~',
			'$1<span>$2</span><time datetime="$3">$3</time></p>',
			$images->get_updated_html()
		);
		return case_search() . directory_links() . str_replace(
			array( '>阅读更多</a>', '>Previous</a>', '>Next</a>' ),
			array_map( static fn( $label ) => '>' . $label . '</a>', $labels[ $lang ] ),
			$html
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
			#latest-article .gb-text-52b92314 { gap: .25em; }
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
				.inside-article > .entry-header { padding-inline: 16px; }
				#latest-article .gb-query-loop-pagination :is(.page-numbers, .gb-text) { padding: 10px; }
				#latest-article .gb-element-733c2acb { padding: 16px; }
				#latest-article .gb-looper-e75fb7a3 { gap: 0; }
				#latest-article .gb-loop-item {
					position: relative;
					flex-direction: row;
					align-items: center;
					gap: 14px;
					padding: 16px 0;
					background: white;
					border: 0;
					border-bottom: 1px solid #dee6ef;
					border-radius: 0;
					box-shadow: none;
					transform: none;
					transition: none;
				}
				#latest-article .gb-loop-item:first-child { border-top: 1px solid #dee6ef; }
				#latest-article .gb-loop-item > a { flex: 0 0 26%; min-width: 0; }
				#latest-article .gb-media-46f33b3d { height: 76px; margin: 0; border-radius: 6px; }
				#latest-article .gb-element-8ba48021 { display: block; min-width: 0; padding: 0; text-align: left; }
				#latest-article .gb-text-52b92314 { display: block; text-align: left; font-size: 13px; line-height: 1.4; color: #526882; margin: 0 0 5px; }
				#latest-article .gb-text-52b92314 > span { display: none; }
				/* WPCode forces both the excerpt and the button to display. */
				#latest-article .gb-loop-item .gb-text-945867ce,
				#latest-article .gb-loop-item p.expert { display: none !important; }
				#latest-article .gb-loop-item .length-limit {
					font-size: 16px;
					font-weight: 600;
					text-align: left;
					text-wrap: pretty;
					margin: 0;
					overflow: visible !important;
				}
				/* Extend the native title link to the full row. */
				#latest-article .length-limit a::after { content: ""; position: absolute; inset: 0; }
				#latest-article .gb-loop-item:focus-within { outline: 2px solid #185aab; outline-offset: -2px; }
			}
		' );
	}, 20 );
} );

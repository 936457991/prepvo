<?php
/**
 * Plugin Name: CSVOPrep multilingual pages
 * Description: Localizes shared GenerateBlocks elements and optimizes homepage images.
 */

namespace CSVOPrep\Site;

defined( 'ABSPATH' ) || exit;

// Keep the editable headline, consultation line, introduction and links in Pages.
// Only enhance the existing hero block. Custom replacements pass through intact.
function home_intro( $html, $block ) {
	if ( '9eda365a' !== ( $block['attrs']['uniqueId'] ?? '' ) ||
		! preg_match( '~^(\s*<div\b[^>]*>)(.*)(</div>\s*)$~is', $html, $parts ) ||
		! str_contains( $parts[2], 'gb-text-e24a13ba' ) ) {
		return $html;
	}
	$copy = preg_replace_callback(
		'~(<p\b[^>]*\bgb-text-169e8bed\b[^>]*>)([^<>]+)<br\s*/?>(.+?)</p>~is',
		static function ( $match ) {
			$label = local_text( '团队介绍', '團隊介紹', 'Meet our team' );
			return '<div class="cs-intro">' . $match[1] . $match[2] . '</p><details><summary>' . $label .
				'</summary><p>' . $match[3] . '</p></details></div>';
		}, $parts[2], 1
	);
	// Decorative example, with no client-side editor or syntax highlighter.
	$example = <<<'HTML'
<div class="cs-example" aria-hidden="true">
	<div class="cs-file"><span></span>two_sum.py<small>Python</small></div>
	<div class="cs-lines">
		<div><b>def</b> <em>two_sum</em>(<i>nums</i>, <i>target</i>):</div>
		<div>seen = <i>{}</i></div>
		<div><b>for</b> i, n <b>in</b> <em>enumerate</em>(<i>nums</i>):</div>
		<div><b>if</b> <i>target</i> - n <b>in</b> seen:</div>
		<div><b>return</b> [seen[<i>target</i> - n], i]</div>
		<div>seen[n] = i</div>
	</div>
	<div class="cs-run"><span>two_sum([2, 7, 11], 9)</span><strong>✓ &nbsp;[0, 1]</strong></div>
</div>
HTML;
	return $parts[1] . '<div class="cs-hero-copy">' . $copy . '</div>' . $example . $parts[3];
}

// Use only the sections still present in Pages, in their published order.
function home_sections( $html ) {
	$intro = '<div class="gb-element-77cfd298">';
	if ( ! str_contains( $html, $intro ) || str_contains( $html, 'cs-home-links' ) ) {
		return $html;
	}
	$sections = array(
		'gb-text-0e0453c1' => array( 'services', local_text( '服务范围', '服務範圍', 'Services' ) ),
		'gb-text-87ab5dab' => array( 'roles', local_text( '适用岗位', '適用職缺', 'Roles' ) ),
		'gb-text-d42e626f' => array( 'team', local_text( '管理团队', '管理團隊', 'Team' ) ),
		'gb-text-20281697' => array( 'reviews', local_text( '客户评价', '客戶評價', 'Reviews' ) ),
	);
	$tags = new \WP_HTML_Tag_Processor( $html );
	$links = array();
	while ( $tags->next_tag( 'H2' ) ) {
		foreach ( $sections as $class => [ $key, $label ] ) {
			if ( ! $tags->has_class( $class ) || isset( $links[ $key ] ) ) {
				continue;
			}
			$id = $tags->get_attribute( 'id' );
			if ( ! $id ) {
				$id = 'cs-home-' . $key;
				if ( str_contains( $html, 'id="' . $id . '"' ) ) {
					continue;
				}
				$tags->set_attribute( 'id', $id );
			}
			$links[ $key ] = '<a href="#' . esc_attr( rawurlencode( $id ) ) . '">' . esc_html( $label ) . '</a>';
		}
	}
	if ( count( $links ) < 2 ) {
		return $html;
	}
	$nav = '<nav class="cs-home-links" aria-label="' . esc_attr( local_text( '快速跳转', '快速跳轉', 'Page sections' ) ) . '">' . implode( $links ) . '</nav>';
	$html = $tags->get_updated_html();
	return substr_replace( $html, $nav, strpos( $html, $intro ), 0 );
}

// Pages and AIOSEO own the homepage copy and metadata.
function home_media( $html ) {
	if ( str_contains( $html, 'gb-tabs-513a33df' ) && str_contains( $html, 'wp-block-gallery' ) ) {
		wp_enqueue_script( 'csvoprep-gallery', plugins_url( 'csvoprep-gallery.js', __FILE__ ), array(),
			filemtime( __DIR__ . '/csvoprep-gallery.js' ), true );
	}
	// Discard only the two retired backgrounds. Preserve new images and other inline styles.
	$html = str_replace( array(
		' style="--inline-bg-image: url(https://csofferprep.com/wp-content/uploads/2026/06/4685.webp)"',
		' style="--inline-bg-image: url(https://csofferprep.com/wp-content/uploads/2026/06/Microsoft-2026-SDE-Online-Assessment_cleanup-1.webp)"',
	), '', $html );

	$images = new \WP_HTML_Tag_Processor( $html );
	while ( $images->next_tag( 'IMG' ) ) {
		$images->set_attribute( 'loading', 'lazy' );
		$images->remove_attribute( 'fetchpriority' );
		if ( $images->get_attribute( 'srcset' ) ) {
			$images->set_attribute( 'sizes', 'auto, (max-width: 767px) 88vw, 280px' );
		}
	}
	return home_sections( $images->get_updated_html() );
}

function shared_blocks( $html, $block ) {
	$id = $block['attrs']['uniqueId'] ?? '';
	if ( ! in_array( $id, array( '13da7ed5', '7720e281', 'b12f2b12', '6f418cf9' ), true ) ) {
		return $html;
	}
	if ( '6f418cf9' === $id ) {
		return sidebar_contact( str_replace( ' 8617282590082</p>', ' <a href="https://wa.me/8617282590082">+86 172 8259 0082</a></p>', $html ) );
	}
	$labels = array(
		'zh' => array( '常用链接', '加入我们', '联系我们', '服务与价格' ),
		'tw' => array( '常用連結', '加入我們', '聯絡我們', '服務與價格' ),
		'en' => array( 'Quick links', 'Join us', 'Contact us', 'Services and pricing' ),
	);
	$text = $labels[ language() ];
	$home = trailingslashit( function_exists( 'pll_home_url' ) ? pll_home_url() : home_url() );
	if ( '7720e281' === $id ) {
		return '<p class="gb-text gb-text-7720e281"><a href="' . esc_url( $home . 'contact_us/' ) . '">' . $text[2] . '</a></p>';
	}
	if ( 'b12f2b12' === $id ) {
		return str_replace( '>WhatsApp', '><a href="https://wa.me/8617282590082">WhatsApp</a>', $html );
	}

	$links = '';
	foreach ( array( 'join-us/' => $text[1], 'contact_us/' => $text[2], 'price/' => $text[3] ) as $path => $label ) {
		$links .= '<li><a href="' . esc_url( $home . $path ) . '">' . esc_html( $label ) . '</a></li>';
	}
	$browse = local_text( '面试资料', '面試資料', 'Interview resources' );
	$resources = '<div class="cs-footer-resources"><a class="cs-wordmark" href="' . esc_url( $home ) . '">CSVO<span>Prep</span></a>' .
		'<nav aria-label="' . esc_attr( $browse ) . '"><a href="' . esc_url( $home . 'blog/' ) . '">' .
		esc_html( local_text( '案例分享', '案例分享', 'Interview experiences' ) ) . '</a><a href="' . esc_url( directory_url() ) . '">' .
		esc_html( local_text( '公司目录', '公司目錄', 'Company directory' ) ) . '</a></nav></div>';
	return $resources . '<div class="gb-element-13da7ed5"><h3 class="gb-text">' . $text[0] . '</h3><nav aria-label="' . $text[0] . '"><ul>' . $links . '</ul></nav></div>';
}

add_action( 'wp', static function () {
	if ( is_admin() || is_feed() || wp_is_json_request() ) {
		return;
	}
	$lang = language();
	if ( function_exists( 'pll_home_url' ) ) {
		$home = pll_home_url();
		add_filter( 'generate_logo_href', static fn() => $home );
		add_filter( 'generate_site_title_href', static fn() => $home );
	}

	add_filter( 'render_block_generateblocks/element', __NAMESPACE__ . '\\shared_blocks', 20, 2 );
	add_filter( 'render_block_generateblocks/text', __NAMESPACE__ . '\\shared_blocks', 20, 2 );
	if ( 'en' !== $lang ) {
		$search = 'tw' === $lang ? '搜尋' : '搜索';
		add_filter( 'generate_mobile_menu_label', static fn() => 'tw' === $lang ? '選單' : '菜单' );
		add_filter( 'generate_search_label', static fn() => $search );
		add_filter( 'generate_search_button', static fn() => $search );
		add_filter( 'generate_search_placeholder', static fn() => $search . '…' );
		add_filter( 'render_block_core/search', static function ( $html ) use ( $search ) {
			return str_replace( array( 'Search....', '>Search<', 'aria-label="Search"' ), array( $search . '…', '>' . $search . '<', 'aria-label="' . $search . '"' ), $html );
		} );
	}

	add_filter( 'nav_menu_item_title', static function ( $title ) {
		return '🏚 网站首页' === $title ? '网站首页' : $title;
	} );
	if ( is_front_page() ) {
		add_filter( 'render_block_generateblocks/element', __NAMESPACE__ . '\\home_intro', 25, 2 );
		add_filter( 'the_content', __NAMESPACE__ . '\\home_media', 25 );
	} elseif ( translated_page( 20 ) ) {
		$titles = array( 'zh' => '关于我们', 'tw' => '關於我們', 'en' => 'About us' );
		$descriptions = array(
			'zh' => '了解 CSVOPrep 团队的背景、海外求职辅导经历，以及我们如何帮助求职者准备笔试和技术面试。',
			'tw' => '認識 CSVOPrep 團隊及海外求職輔導經驗，了解我們如何協助求職者準備筆試與技術面試。',
			'en' => 'Meet the CSVOPrep team and learn how our mentors help candidates prepare for coding assessments and technical interviews.',
		);
		page_meta( $titles[ $lang ], $descriptions[ $lang ] );
		add_filter( 'the_content', static function ( $html ) {
			$html = str_ireplace( 'ProgramHelp', 'CSVOPrep', $html );
			if ( preg_match( '~<aside class="notice-box"[^>]*>.*?</aside>~s', $html, $notice ) ) {
				$html = str_replace( $notice[0], '', $html ) . $notice[0];
			}
			$html = str_replace( array( '我门过硬', '再计算机视觉上' ), array( '我们过硬', '在计算机视觉上' ), $html );
			$logo = wp_get_attachment_image_url( get_theme_mod( 'custom_logo' ), 'full' );
			return $logo ? str_replace( content_url( 'uploads/2025/08/cropped-logo.png' ), esc_url( $logo ), $html ) : $html;
		}, 20 );
	} elseif ( translated_page( 987 ) ) {
		add_filter( 'the_content', static function ( $html ) {
			$html = str_replace( '/best-global-universities/rankings?utm_source=chatgpt.com', '/best-global-universities/rankings', $html );
			return preg_replace( '~<figure\b[^>]*>\s*<img\b[^>]*uploads/2025/10/image-37\.png[^>]*>\s*</figure>~i', '', $html );
		}, 20 );
		add_filter( 'aioseo_description', static fn() => local_text(
			'了解 CSVOPrep 导师的申请条件、面试要求及提交材料，联系团队申请加入。',
			'瞭解 CSVOPrep 導師的申請資格、面試要求與應備資料，聯絡團隊申請加入。',
			'Explore qualifications, interview expectations and application materials for coaching roles at CSVOPrep.'
		) );
	} elseif ( translated_page( 19 ) ) {
		add_filter( 'the_content', static function ( $html ) {
			return str_replace( '>WhatsApp</div>', '><a href="https://wa.me/8617282590082">WhatsApp</a></div>', $html );
		}, 20 );
	}
} );

// A movable Shortcode block in Pages. Never inject a replacement homepage.
add_shortcode( 'csvoprep_latest', static function () {
	$args = array(
		'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false,
		'posts_per_page' => 3, 'suppress_filters' => false, 'csvoprep_article_list' => true,
	);
	if ( function_exists( 'pll_current_language' ) ) {
		$args['lang'] = pll_current_language();
	}
	$posts = get_posts( $args );
	if ( ! $posts ) {
		return '';
	}

	$html = '<section class="cs-latest"><div class="cs-latest-head"><h2>' .
		local_text( '最新笔试与面试经验', '最新筆試與面試心得', 'Latest interview and OA reports' ) . '</h2>' .
		'<a href="' . esc_url( local_url( 'blog/' ) ) . '">' . local_text( '全部案例', '全部案例', 'View all' ) . ' →</a></div>';
	$html .= '<nav class="cs-topics" aria-label="' . esc_attr( local_text( '公司专题', '公司專題', 'Company guides' ) ) . '">';
	$html .= company_row() . '</nav><div class="cs-grid">';
	foreach ( $posts as $post ) {
		$html .= article_card( $post );
	}
	return $html . '</div></section>';
} );

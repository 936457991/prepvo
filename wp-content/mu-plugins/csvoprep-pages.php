<?php
/**
 * Plugin Name: CSVOPrep multilingual pages
 * Description: Localizes shared GenerateBlocks elements and optimizes homepage images.
 */

namespace CSVOPrep\Site;

defined( 'ABSPATH' ) || exit;

// Pages and AIOSEO own the homepage copy and metadata. Only adjust media delivery.
function home_media( $html ) {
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
	return $images->get_updated_html();
}

function shared_blocks( $html, $block ) {
	$id = $block['attrs']['uniqueId'] ?? '';
	if ( ! in_array( $id, array( '13da7ed5', '7720e281', 'b12f2b12', '6f418cf9' ), true ) ) {
		return $html;
	}
	if ( '6f418cf9' === $id ) {
		return str_replace( ' 8617282590082</p>', ' <a href="https://wa.me/8617282590082">+86 172 8259 0082</a></p>', $html );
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
	return '<div class="gb-element-13da7ed5"><h3 class="gb-text">' . $text[0] . '</h3><nav aria-label="' . $text[0] . '"><ul>' . $links . '</ul></nav></div>';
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
		add_filter( 'render_block_core/search', static function ( $html ) use ( $search ) {
			return str_replace( array( 'Search....', '>Search<', 'aria-label="Search"' ), array( $search . '…', '>' . $search . '<', 'aria-label="' . $search . '"' ), $html );
		} );
	}

	if ( is_front_page() ) {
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
	} elseif ( translated_page( 22 ) ) {
		add_filter( 'the_content', static function ( $html ) {
			$headings = new \WP_HTML_Tag_Processor( $html );
			foreach ( array( 'oa', 'vo', 'support' ) as $anchor ) {
				if ( $headings->next_tag( 'H2' ) ) {
					$headings->set_attribute( 'id', $anchor );
				}
			}
			return $headings->get_updated_html();
		}, 20 );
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
	foreach ( companies() as $key => $name ) {
		$url = guide_link( $key );
		if ( $url ) {
			$html .= '<a href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a>';
		}
	}
	$html .= '</nav><div class="cs-grid">';
	foreach ( $posts as $post ) {
		$html .= article_card( $post );
	}
	return $html . '</div></section>';
} );

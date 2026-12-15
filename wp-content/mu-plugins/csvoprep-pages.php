<?php
/**
 * Plugin Name: CSVOPrep multilingual pages
 * Description: Localizes shared GenerateBlocks elements and fixes links on the three homepages.
 */

namespace CSVOPrep\Site;

defined( 'ABSPATH' ) || exit;

function home_copy( $lang ) {
	$copy = array(
		'zh' => array(
			'title'   => '海外技术面试与笔试辅导',
			'intro'   => '从简历修改、在线笔试到技术终面，和导师一起练习编程、系统设计与项目表达。首次免费语音咨询 30 分钟。',
			'scope'   => '适用岗位与面试类型',
			'detail'  => '面向海外软件开发和机器学习岗位，覆盖算法编程、系统设计、项目复盘和行为面试。',
			'privacy' => '隐私保护与后续支持',
			'team'    => '我们的面试辅导团队',
		),
		'tw' => array(
			'title'   => '海外技術面試與筆試輔導',
			'intro'   => '從履歷修改、線上筆試到技術面試，與導師一起練習程式設計、系統設計及專案說明。首次免費語音諮詢 30 分鐘。',
			'scope'   => '適用職缺與面試類型',
			'detail'  => '針對海外軟體工程與機器學習職缺，涵蓋演算法、系統設計、專案回顧及行為面試。',
			'privacy' => '隱私保護與後續支援',
			'team'    => '我們的面試輔導團隊',
		),
		'en' => array(
			'title'   => 'Technical interview and coding assessment coaching',
			'intro'   => 'Review your résumé and practice coding, system design and project discussions with a mentor. Start with a free 30-minute voice consultation.',
			'scope'   => 'Roles and interview formats',
			'detail'  => 'Prepare for software and machine learning roles abroad with coding exercises, system design practice, project reviews and behavioral interviews.',
			'privacy' => 'Privacy and ongoing support',
			'team'    => 'Our interview coaches',
		),
	);
	return $copy[ $lang ];
}

function home_blocks( $html, $block ) {
	$id = $block['attrs']['uniqueId'] ?? '';
	// The last two panels have no tab controls and point to deleted media.
	if ( in_array( $id, array( 'e9c90b20', '36de4168', 'bbe44f83' ), true ) ) {
		return '';
	}

	$fields = array(
		'e24a13ba' => 'title',
		'169e8bed' => 'intro',
		'87ab5dab' => 'scope',
		'ee938c30' => 'detail',
		'82f291f1' => 'privacy',
		'f2f3f905' => 'team',
	);
	if ( isset( $fields[ $id ] ) ) {
		$copy = home_copy( language() );
		$tag  = new \WP_HTML_Tag_Processor( $html );
		if ( $tag->next_tag( array( 'class_name' => 'gb-text-' . $id ) ) ) {
			$name = strtolower( $tag->get_tag() );
			return sprintf( '<%1$s class="gb-text gb-text-%2$s">%3$s</%1$s>', $name, $id, esc_html( $copy[ $fields[ $id ] ] ) );
		}
	}

	if ( in_array( $id, array( '0639ac5f', '0fe52152' ), true ) ) {
		// These two background images belonged to the old site.
		$tag = new \WP_HTML_Tag_Processor( $html );
		if ( $tag->next_tag( array( 'class_name' => 'gb-element-' . $id ) ) ) {
			$tag->remove_attribute( 'style' );
			return $tag->get_updated_html();
		}
	}

	return $html;
}

function home_links( $html ) {
	if ( ! str_contains( $html, 'gb-element-644ba81e' ) ) {
		return $html;
	}

	$home = trailingslashit( function_exists( 'pll_home_url' ) ? pll_home_url() : home_url() );
	$targets = array(
		'04df542a' => 'price/#oa',
		'1aa32bcf' => 'price/#vo',
		'3ee3a811' => 'price/#support',
		'3c706259' => 'contact_us/',
		'4c34f39e' => 'contact_us/',
		'335115d4' => 'about_us/',
	);
	$links = new \WP_HTML_Tag_Processor( $html );
	while ( $links->next_tag( 'A' ) ) {
		$href = $links->get_attribute( 'href' );
		if ( $home . 'contact/' === $href ) {
			$links->set_attribute( 'href', $home . 'contact_us/' );
			continue;
		}
		if ( '#' !== $href || ! preg_match( '/\bgb-element-([a-f0-9]{8})\b/', $links->get_attribute( 'class' ) ?? '', $match ) ) {
			continue;
		}
		$id = $match[1];
		if ( isset( $targets[ $id ] ) ) {
			$links->set_attribute( 'href', $home . $targets[ $id ] );
		} elseif ( in_array( $id, array( '0d2725ff', '5e4c89d8', '83eea067', '1cf72096' ), true ) ) {
			$links->set_attribute( 'href', $home . 'about_us/' );
		} else {
			$links->remove_attribute( 'href' );
		}
	}

	$html = $links->get_updated_html();
	// Translated copies still reference the former site's team portraits.
	if ( str_contains( $html, 'https://csofferprep.com/wp-content/uploads/' ) ) {
		$portraits = array(
			'2025/10/WechatIMG9866.png' => 3901,
			'2025/08/WechatIMG7956.png' => 3902,
			'2025/08/WechatIMG7954.png' => 3903,
		);
		foreach ( $portraits as $path => $id ) {
			$url = wp_get_attachment_image_url( $id, 'medium' );
			if ( $url ) {
				$html = str_replace( 'https://csofferprep.com/wp-content/uploads/' . $path, esc_url( $url ), $html );
			}
		}
	}

	// Only replace the outdated amounts so future edits to the cards take precedence.
	return strtr( $html, array(
		'199 USD起' => '300 USD', '299 USD起' => '300 USD 起', '499 USD起' => '500 USD 起',
		'199 USD 起' => '300 USD', '299 USD 起' => '300 USD 起', '499 USD 起' => '500 USD 起',
		'Starting at $199 USD' => '$300 USD', 'Starting at $299 USD' => 'Starting at $300 USD',
		'Starting at $499 USD' => 'Starting at $500 USD',
		'我们提供不限时长的免费语音咨询' => '提供 30 分钟免费语音咨询',
		'我們提供不限時長的免費語音諮詢' => '提供 30 分鐘免費語音諮詢',
		'Free voice consultations with no time limits' => 'Free 30-minute voice consultation',
	) );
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
		$copy = home_copy( $lang );
		page_meta( $copy['title'], $copy['intro'] );
		add_filter( 'render_block', __NAMESPACE__ . '\\home_blocks', 20, 2 );
		add_filter( 'the_content', __NAMESPACE__ . '\\home_links', 25 );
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
			$logo = wp_get_attachment_image_url( get_theme_mod( 'custom_logo' ), 'full' );
			return $logo ? str_replace( content_url( 'uploads/2025/08/cropped-logo.png' ), esc_url( $logo ), $html ) : $html;
		}, 20 );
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

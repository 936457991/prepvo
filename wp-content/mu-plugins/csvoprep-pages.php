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

function home_service_copy( $id ) {
	$rows = array(
		'04df542a' => array(
			'OA 笔试辅导|按目标岗位选择限时练习|拆解输入约束和边界条件|复盘代码、复杂度和测试用例',
			'OA 筆試輔導|依目標職缺安排計時練習|拆解輸入限制與邊界條件|檢討程式碼、複雜度與測試案例',
			'OA practice|Timed exercises for your role|Input constraints and edge cases|Code, complexity and test review',
		),
		'1aa32bcf' => array(
			'VO 模拟面试|按轮次模拟编程和技术追问|练习讲清项目决策与个人贡献|对照面试反馈制定练习计划',
			'VO 模擬面試|依輪次模擬程式題與技術追問|練習說明專案決策與個人貢獻|依面試回饋安排後續練習',
			'Mock interviews|Coding practice with follow-up questions|Explain decisions and project ownership|Plan your next steps with a coach',
		),
		'3ee3a811' => array(
			'面试进阶辅导|梳理系统设计的需求与取舍|深入讨论项目难点|按目标职级练习技术表达',
			'面試進階輔導|釐清系統設計的需求與取捨|深入討論專案難點|依目標職級練習技術表達',
			'Advanced coaching|System design trade-offs|Project deep dives|Practice for your target level',
		),
		'335115d4' => array(
			'首次咨询|首次免费语音咨询 30 分钟|说明目标岗位和当前进度|一起确定准备重点',
			'首次諮詢|首次免費語音諮詢 30 分鐘|說明目標職缺和目前進度|一起決定準備重點',
			'First consultation|Free 30-minute voice call|Discuss your role and timeline|Choose what to practice first',
		),
		'dcfdb50b' => array(
			'按轮次准备|了解每轮目标|选择对应练习|复盘需要改进的环节',
			'依輪次準備|了解每輪目標|選擇合適的練習|檢討需要改進的環節',
			'Prepare by round|Identify each round’s goals|Choose a matching exercise|Review what to improve',
		),
		'f952711d' => array(
			'认识导师|了解导师的项目经验|结合岗位选择练习方向|提前沟通时间与安排',
			'認識導師|了解導師的專案經驗|依職缺選擇練習方向|提前討論時間與安排',
			'Meet the team|Review coach experience|Pick a focus for your role|Confirm timing and scope',
		),
		'556bbf6d' => array(
			'隐私与后续支持|简历可先移除联系方式|练习请使用脱敏案例|预约前确认后续支持范围',
			'隱私與後續支援|履歷可先移除聯絡方式|練習請使用去識別化案例|預約前確認後續支援範圍',
			'Privacy and support|Remove personal details from your résumé|Practice with anonymized examples|Confirm follow-up arrangements',
		),
	);
	return isset( $rows[ $id ] ) ? explode( '|', local_text( ...$rows[ $id ] ) ) : array();
}

function home_blocks( $html, $block ) {
	$id = $block['attrs']['uniqueId'] ?? '';
	if ( $id && str_contains( $html, '<ul' ) ) {
		$copy = home_service_copy( $id );
		if ( $copy ) {
			$title = array_shift( $copy );
			$html = preg_replace( '~(<h3\b[^>]*>).*?(</h3>)~s', '$1' . esc_html( $title ) . '$2', $html, 1 );
			$html = preg_replace_callback( '~(<ul\b[^>]*>)(.*?)(</ul>)~s', static function ( $match ) use ( $copy ) {
				preg_match( '~<li\b[^>]*>[^<]*(?:USD|\$)[^<]*</li>~i', $match[2], $price );
				return $match[1] . '<li>' . implode( '</li><li>', array_map( 'esc_html', $copy ) ) . '</li>' . ( $price[0] ?? '' ) . $match[3];
			}, $html, 1 );
			return $html;
		}
	}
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
		'335115d4' => 'contact_us/',
	);
	$links = new \WP_HTML_Tag_Processor( $html );
	while ( $links->next_tag( 'IMG' ) ) {
		$links->set_attribute( 'loading', 'lazy' );
		$links->remove_attribute( 'fetchpriority' );
		if ( $links->get_attribute( 'srcset' ) ) {
			$links->set_attribute( 'sizes', 'auto, (max-width: 767px) 88vw, 280px' );
		}
	}
	$links = new \WP_HTML_Tag_Processor( $links->get_updated_html() );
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

	return home_legacy_text( $links->get_updated_html() );
}

function home_legacy_text( $html ) {
	$html = preg_replace_callback( '~<p class="gb-text">\s*1,?000\+[^<]*</p>~', static function () {
		$text = local_text(
			'按类别查看评价和案例。个人经历仅供参考，实际招聘流程和结果因岗位而异。',
			'依類別查看評價與案例。個人經驗僅供參考，實際流程與結果依職缺而異。',
			'Browse feedback and examples by category. Hiring processes and outcomes vary by role.'
		);
		return '<p class="gb-text">' . esc_html( $text ) . '</p>';
	}, $html );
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
		'用户評價' => '用戶評價', '再计算机视觉上' => '在计算机视觉上',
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

// Deployment only. Retire after verifying all three saved pages and AIOSEO records.
function editable_home_blocks( &$blocks, $copy, $home, &$counts, $card = array() ) {
	$fields = array(
		'e24a13ba' => 'title', '169e8bed' => 'intro', '87ab5dab' => 'scope',
		'ee938c30' => 'detail', 'f2f3f905' => 'team',
	);
	$destinations = array(
		'04df542a' => 'price/#oa', '1aa32bcf' => 'price/#vo', '3ee3a811' => 'price/#support',
		'3c706259' => 'contact_us/', '4c34f39e' => 'contact_us/', '335115d4' => 'contact_us/',
		'0d2725ff' => 'about_us/', '5e4c89d8' => 'about_us/', '83eea067' => 'about_us/', '1cf72096' => 'about_us/',
	);
	foreach ( $blocks as &$block ) {
		$id = $block['attrs']['uniqueId'] ?? '';
		$items = home_service_copy( $id );
		if ( in_array( $id, array( 'e9c90b20', '36de4168', 'bbe44f83' ), true ) ) {
			// Leave the parent's innerContent slots intact when dropping the unused panels and duplicate.
			$block = array( 'blockName' => null, 'attrs' => array(), 'innerBlocks' => array(), 'innerContent' => array() );
			continue;
		}
		if ( 'core/list' === $block['blockName'] && $card ) {
			$lines = array_slice( $card, 1 );
			if ( preg_match( '~<li>([^<]*(?:USD|\$)[^<]*)</li>~i', serialize_block( $block ), $price ) ) {
				$lines[] = $price[1];
				++$counts['prices'];
			}
			// Keep the original list styles and generate native, individually editable list items.
			$html = '';
			foreach ( $lines as $line ) {
				$html .= '<!-- wp:list-item --><li>' . esc_html( $line ) . '</li><!-- /wp:list-item -->';
			}
			$markup = preg_replace_callback( '~(<ul\b[^>]*>).*?(</ul>)~s', static fn( $m ) => $m[1] . $html . $m[2], serialize_block( $block ), 1, $n );
			$block = parse_blocks( $markup )[0];
			$counts['lists'] += $n;
			continue;
		}
		foreach ( $block['innerContent'] as &$part ) {
			if ( ! is_string( $part ) ) {
				continue;
			}
			if ( isset( $fields[ $id ] ) || ( $card && str_contains( $part, '<h3' ) ) ) {
				$value = isset( $fields[ $id ] ) ? $copy[ $fields[ $id ] ] : $card[0];
				$part = preg_replace_callback( '~(<(h[123]|p)\b[^>]*>).*?(</\2>)~s', static fn( $m ) => $m[1] . esc_html( $value ) . $m[3], $part, 1, $n );
				$counts['texts'] += $n;
			}
			if ( str_contains( $part, 'href="#"' ) && ( isset( $destinations[ $id ] ) || $items ) ) {
				if ( isset( $destinations[ $id ] ) ) {
					$url = $home . $destinations[ $id ];
					$block['attrs']['htmlAttributes']['href'] = $url;
					$part = str_replace( 'href="#"', 'href="' . esc_url( $url ) . '"', $part );
				} else {
					unset( $block['attrs']['htmlAttributes']['href'] );
					if ( empty( $block['attrs']['htmlAttributes'] ) ) {
						unset( $block['attrs']['htmlAttributes'] );
					}
					$part = str_replace( ' href="#"', '', $part );
				}
			}
			if ( 'generateblocks/media' === $block['blockName'] ) {
				foreach ( array( 'WechatIMG9866.png' => 3901, 'WechatIMG7956.png' => 3902, 'WechatIMG7954.png' => 3903 ) as $name => $media_id ) {
					$src = $block['attrs']['htmlAttributes']['src'] ?? '';
					if ( str_ends_with( $src, $name ) && str_contains( $src, 'csofferprep.com/' ) ) {
						$url = wp_get_attachment_image_url( $media_id, 'medium' );
						if ( $url ) {
							$block['attrs']['mediaId'] = $media_id;
							$block['attrs']['htmlAttributes']['src'] = $url;
							$part = str_replace( $src, $url, $part );
						}
					}
				}
			}
		}
		unset( $part );
		editable_home_blocks( $block['innerBlocks'], $copy, $home, $counts, $items ?: $card );
	}
}

function editable_home_markup( $source, $copy, $home ) {
	$blocks = parse_blocks( $source );
	$counts = array( 'texts' => 0, 'lists' => 0, 'prices' => 0 );
	editable_home_blocks( $blocks, $copy, $home, $counts );
	if ( array( 'texts' => 12, 'lists' => 7, 'prices' => 3 ) !== $counts ) {
		return false;
	}
	$content = str_replace( $home . 'contact/', $home . 'contact_us/', serialize_blocks( $blocks ) );
	$content = home_legacy_text( $content );
	if ( ! str_contains( $content, $copy['title'] ) || ! str_contains( $content, $copy['intro'] ) ||
		substr_count( $content, '<!-- wp:' ) !== substr_count( $content, '<!-- /wp:' ) + substr_count( $content, ' /-->' ) ) {
		return false;
	}
	return $content;
}

add_action( 'wp', static function () {
	global $wpdb;
	if ( is_admin() || ! is_front_page() || is_preview() || is_feed() || wp_is_json_request() ||
		'csvoprep.com' !== wp_parse_url( site_url(), PHP_URL_HOST ) || ! class_exists( \AIOSEO\Plugin\Common\Models\Post::class ) ) {
		return;
	}
	$expected = array(
		2756 => array( 'zh', '2026-12-06 19:29:39' ),
		3891 => array( 'en', '2026-12-06 19:49:20' ),
		3893 => array( 'tw', '2026-12-06 18:47:08' ),
	);
	$id = get_queried_object_id();
	$key = 'csvoprep_original_home_v1_' . $id;
	$page = get_post( $id );
	if ( ! isset( $expected[ $id ] ) || $expected[ $id ] !== array( language(), $page->post_modified ) ||
		'page' !== $page->post_type || 'publish' !== $page->post_status || get_option( $key ) ) {
		return;
	}
	$copy = home_copy( language() );
	$content = editable_home_markup( $page->post_content, $copy, trailingslashit( pll_home_url() ) );
	if ( ! $content ) {
		return;
	}
	$meta = \AIOSEO\Plugin\Common\Models\Post::getPost( $id );
	$seo = array(
		'title' => $copy['title'] . ' - CSVOPrep', 'description' => $copy['intro'],
		'og_title' => '', 'og_description' => '', 'twitter_title' => '', 'twitter_description' => '',
	);
	$backup = array( 'post_content' => $page->post_content, 'post_title' => $page->post_title );
	foreach ( $seo as $field => $value ) {
		$backup['seo'][ $field ] = $meta->$field;
	}
	if ( ! add_option( $key, $backup, '', false ) ) {
		return;
	}
	// Conditional write protects concurrent edits and preserves existing SVG/block markup verbatim.
	$changed = $wpdb->update( $wpdb->posts, array(
		'post_content' => $content, 'post_title' => $copy['title'],
		'post_modified' => current_time( 'mysql' ), 'post_modified_gmt' => current_time( 'mysql', true ),
	), array( 'ID' => $id, 'post_modified' => $page->post_modified, 'post_content' => $page->post_content, 'post_title' => $page->post_title ) );
	if ( 1 === $changed ) {
		clean_post_cache( $id );
		\AIOSEO\Plugin\Common\Models\Post::savePost( $id, $seo );
		do_action( 'litespeed_purge_post', $id );
	}
}, 1 );

<?php
/**
 * Plugin Name: CSVOPrep company guides and further reading
 */
namespace CSVOPrep\Site;

defined( 'ABSPATH' ) || exit;

function companies() {
	return array(
		'amazon' => 'Amazon', 'google' => 'Google', 'stripe' => 'Stripe',
		'tiktok' => 'TikTok', 'microsoft' => 'Microsoft', 'anthropic' => 'Anthropic', 'roblox' => 'Roblox',
	);
}

function company_intro( $key, $lang ) {
	$intro = array(
		'anthropic' => array(
			'zh' => '准备 Anthropic 面试时，先对照邀请中的岗位和轮次。Fellow 的调度练习和分词器调试来自不同场次，申请工程师岗位也可以直接看技术电话面试与终面复盘。',
			'tw' => '準備 Anthropic 面試時，先確認邀請信上的職缺與關卡。Fellow 的排程練習與分詞器除錯來自不同場次，應徵工程師也可以直接看技術電面與最終面試心得。',
			'en' => 'Match your Anthropic invitation to the role and stage below. The scheduling and tokenizer debugging accounts come from separate Fellow assessments. For engineering roles, start with the technical screen and onsite recap.',
		),
		'roblox' => array(
			'zh' => '两次 Roblox 笔试记录涵盖的模块不同。先核对邀请中列出的项目，再选择编程、造车、工厂经营或 Outpost: Mars 的练习。做模拟题时，每轮只改变一个条件，观察结果。',
			'tw' => '兩份 Roblox 筆試心得涵蓋的項目不同。先核對邀請信，再挑選程式設計、造車、工廠經營或 Outpost: Mars 的練習。模擬時每輪只改一個條件，觀察結果。',
			'en' => 'These Roblox assessment reports cover different modules. Check your invitation before choosing coding, car building, factory management or Outpost: Mars practice. In simulations, change one variable at a time and compare outcomes.',
		),
		'amazon' => array(
			'zh' => '先看 Amazon OA 的编程题和工作模拟，再对照不同岗位的面试轮次。练习时，用一个真实项目说明你如何做取舍、跟进结果。',
			'tw' => '先看 Amazon OA 的程式題與工作情境模擬，再比較各職缺的面試流程。練習用一個實際專案說明你如何取捨、追蹤成效。',
			'en' => 'Start with Amazon coding assessments and work simulations. Compare the interview rounds by role and practice explaining a project decision and its outcome.',
		),
		'google' => array(
			'zh' => '从 Google 的算法题入手，比较不同轮次的追问。写代码前先讲清输入约束，再用边界用例验证时间和空间复杂度。',
			'tw' => '從 Google 演算法題開始，比較不同輪次的追問。先釐清輸入限制，再用邊界案例測試解法，並分析時間與空間複雜度。',
			'en' => 'Compare Google coding rounds and follow-up questions. Clarify the constraints first, then test edge cases and explain the cost of your solution.',
		),
		'stripe' => array(
			'zh' => '从 Stripe 笔试到技术电话面试，重点练习把多段需求拆成可测试的小步骤。每加一条业务规则，都用已有样例做一次回归检查。',
			'tw' => '從 Stripe 筆試到技術電話面試，練習把多階段需求拆成可以測試的小步驟。每新增一條業務規則，就用既有範例重新驗證。',
			'en' => 'Compare Stripe assessments and technical screens. Break multi-part requirements into testable steps and rerun earlier examples as each new rule arrives.',
		),
		'tiktok' => array(
			'zh' => '比较 TikTok 在线笔试和技术面试的题型。限时练习时记录读题、编码和调试分别用了多久，再复盘最耗时的步骤。',
			'tw' => '比較 TikTok 線上筆試與技術面試的題型。計時練習時，記錄讀題、寫程式與除錯各花了多久，再檢討最耗時的步驟。',
			'en' => 'Explore TikTok assessments and technical interviews. Time how long you spend reading, implementing and debugging each exercise to find where you can improve.',
		),
		'microsoft' => array(
			'zh' => '对照 Microsoft 在线笔试和技术面试，练习解释解法、测试思路和项目经历。准备一个能展示你如何处理需求变化的项目案例。',
			'tw' => '對照 Microsoft 線上筆試與技術面試，練習解釋解法、測試策略和專案經驗。準備一個能說明你如何處理需求變動的例子。',
			'en' => 'Review Microsoft assessments and interviews. Practice explaining your approach and test strategy, then prepare a project example about a change in requirements.',
		),
	);
	return $intro[ $key ][ $lang ];
}

function company_name( $post ) {
	$title = $post->post_title;
	foreach ( companies() as $key => $name ) {
		if ( false !== stripos( $title, $name ) ) {
			return $key;
		}
	}
	return strtr( preg_match( '/微軟|微软|谷歌|亞馬遜|亚马逊/u', $title, $m ) ? $m[0] : '', array(
		'微軟' => 'microsoft', '微软' => 'microsoft', '谷歌' => 'google', '亞馬遜' => 'amazon', '亚马逊' => 'amazon',
	) );
}

function guide_link( $key ) {
	$ids = get_option( 'csvoprep_company_guides', array() );
	$id = $ids[ $key ][ language() ] ?? 0;
	if ( ! $id || 'publish' !== get_post_status( $id ) || '' !== get_post_field( 'post_password', $id, 'raw' ) ) {
		return '';
	}
	if ( function_exists( 'pll_get_post_language' ) && pll_get_post_language( $id ) !== pll_current_language() ) {
		return '';
	}
	return get_permalink( $id );
}

add_filter( 'csvoprep_topics', static function ( $links ) {
	foreach ( companies() as $key => $name ) {
		$url = guide_link( $key );
		if ( $url ) {
			$links[ $url ] = $name;
		}
	}
	return $links;
} );

// The index contains only published, public post titles and IDs. Use the current
// Polylang query so a fallback never links readers to another language.
function article_index() {
	static $index = null;
	if ( null !== $index ) {
		return $index;
	}
	$index = array();
	$args = array(
		'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false,
		'posts_per_page' => -1, 'suppress_filters' => false, 'csvoprep_article_list' => true,
		'update_post_term_cache' => false, 'update_post_meta_cache' => false,
	);
	if ( function_exists( 'pll_current_language' ) ) {
		$args['lang'] = pll_current_language();
	}
	// Fetch IDs through Polylang, then just the indexed fields, without
	// materializing every full post or storing partial WP_Post objects.
	$args['fields'] = 'ids';
	$ids = array_map( 'absint', get_posts( $args ) );
	if ( ! $ids ) {
		return $index;
	}
	global $wpdb;
	$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
	$posts = $wpdb->get_results( $wpdb->prepare(
		"SELECT ID, post_title FROM $wpdb->posts WHERE ID IN ($placeholders)", $ids
	), OBJECT_K );
	// Preserve the source publication order from the language-filtered query.
	foreach ( $ids as $id ) {
		if ( isset( $posts[ $id ] ) ) {
			$index[ $id ] = $posts[ $id ];
		}
	}
	return $index;
}

function company_articles( $key ) {
	$labels = array(
		'oa'   => local_text( 'OA · 在线笔试', 'OA · 線上筆試', 'OA · Online assessments' ),
		'vo'   => local_text( 'VO · 技术面试', 'VO · 技術面試', 'VO · Technical interviews' ),
		'news' => local_text( '招聘动态', '徵才動態', 'Hiring news' ),
	);
	$ids = array_keys( array_filter( article_index(), static fn( $entry ) => $key === company_name( $entry ) ) );
	if ( ! $ids ) {
		return directory_links();
	}
	// Prime just the matching articles and their thumbnails in batches, preserving
	// the language and original publication order of the lightweight title index.
	_prime_post_caches( $ids );
	$thumbs = array_unique( array_filter( array_map( 'get_post_thumbnail_id', $ids ) ) );
	if ( $thumbs ) {
		_prime_post_caches( $thumbs, false, true );
	}
	$groups = array();
	foreach ( $ids as $id ) {
		$post = get_post( $id );
		$path = wp_parse_url( get_permalink( $post ), PHP_URL_PATH );
		$group = str_contains( $path, '/oa/' ) ? 'oa' : 'vo';
		if ( str_contains( $path, '/news/' ) ) {
			$group = 'news';
		}
		$groups[ $group ][] = $post;
	}
	$html = directory_links();
	if ( count( $groups ) > 1 ) {
		$html .= '<nav class="cs-jump" aria-label="' . esc_attr( local_text( '跳到专题章节', '跳至專題段落', 'Guide sections' ) ) . '">';
		foreach ( $labels as $group => $label ) {
			if ( ! empty( $groups[ $group ] ) ) {
				$html .= '<a href="#guide-' . $group . '">' . esc_html( $label ) . ' <span>' . count( $groups[ $group ] ) . '</span></a>';
			}
		}
		$html .= '</nav>';
	}
	foreach ( $labels as $group => $label ) {
		if ( empty( $groups[ $group ] ) ) {
			continue;
		}
		$html .= '<h2 id="guide-' . $group . '">' . esc_html( $label ) . '</h2><div class="cs-grid">';
		foreach ( $groups[ $group ] as $post ) {
			$html .= article_card( $post );
		}
		$html .= '</div>';
	}
	return $html;
}

function further_reading( $current ) {
	$key = company_name( $current );
	$brand = companies()[ $key ] ?? '';
	$prefix = preg_match( '/^[A-Za-z][A-Za-z0-9.]+/', trim( $current->post_title ), $m ) ? $m[0] : '';
	$ids = array();
	foreach ( article_index() as $id => $item ) {
		if ( $current->ID === (int) $id ) {
			continue;
		}
		if ( $key ? company_name( $item ) === $key : ( $prefix && 0 === stripos( $item->post_title, $prefix ) ) ) {
			$ids[] = (int) $id;
		}
		if ( count( $ids ) === 3 ) {
			break;
		}
	}
	if ( count( $ids ) < 3 ) {
		$ids = array_merge( $ids, get_posts( array(
			'post_type' => 'post', 'fields' => 'ids', 'has_password' => false, 'suppress_filters' => false,
			'csvoprep_article_list' => true, 'posts_per_page' => 3 - count( $ids ),
			'post__not_in' => array_merge( $ids, array( $current->ID ) ),
			'category__in' => wp_get_post_categories( $current->ID ),
		) ) );
	}
	if ( ! $ids ) {
		$ids = get_posts( array(
			'post_type' => 'post', 'fields' => 'ids', 'has_password' => false, 'suppress_filters' => false,
			'csvoprep_article_list' => true, 'posts_per_page' => 3, 'post__not_in' => array( $current->ID ),
		) );
	}
	if ( ! $ids ) {
		return '';
	}
	$html = '<section class="cs-reading"><h2>' . local_text( '延伸阅读', '延伸閱讀', 'Related experiences' ) . '</h2><ul>';
	// Keep the relevance-based selection, then show the chosen articles newest first.
	foreach ( array_intersect( array_keys( article_index() ), $ids ) as $id ) {
		$html .= '<li><a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a></li>';
	}
	$html .= '</ul>';
	if ( $key && guide_link( $key ) ) {
		$html .= '<a href="' . esc_url( guide_link( $key ) ) . '">' . esc_html( $brand . local_text( ' 面试专题', ' 面試專題', ' interview guide' ) ) . ' →</a>';
	}
	return $html . '</section>';
}

add_action( 'wp', static function () {
	if ( is_admin() || wp_is_json_request() || is_feed() || ! is_singular( array( 'post', 'page' ) ) ) {
		return;
	}
	$post = get_queried_object();
	$key = get_post_meta( $post->ID, '_csvoprep_company', true );
	if ( is_page() && isset( companies()[ $key ] ) ) {
		$intro = preg_match( '~<p\b[^>]*>(.*?)</p>~is', $post->post_content, $match ) ? $match[1] : '';
		$description = wp_strip_all_tags( strip_shortcodes( $intro ), true );
		page_meta( $post->post_title, $description ?: company_intro( $key, language() ) );
		add_filter( 'generate_show_title', '__return_true', 30 );
		add_filter( 'the_content', static function ( $html ) use ( $key ) {
			return in_the_loop() && is_main_query() ? $html . company_articles( $key ) : $html;
		}, 30 );
	}
	if ( ! is_singular( 'post' ) || post_password_required( $post ) ) {
		return;
	}
	add_filter( 'render_block_generateblocks/element', static function ( $html, $block ) {
		return in_array( $block['attrs']['uniqueId'] ?? '', array( 'ad2f16b5', '3c675ca9' ), true ) ? '' : $html;
	}, 30, 2 );
	add_filter( 'the_content', static function ( $html ) use ( $post ) {
		if ( ! in_the_loop() || ! is_main_query() || get_the_ID() !== $post->ID ) {
			return $html;
		}
		$tags = new \WP_HTML_Tag_Processor( $html );
		$first = true;
		while ( $tags->next_tag( 'IMG' ) ) {
			if ( $first ) {
				$tags->add_class( 'cs-lead' );
				$tags->set_attribute( 'loading', 'eager' );
				$tags->set_attribute( 'fetchpriority', 'high' );
				$first = false;
			} else {
				$tags->set_attribute( 'loading', 'lazy' );
				$tags->remove_attribute( 'fetchpriority' );
			}
			if ( $tags->get_attribute( 'srcset' ) ) {
				$tags->set_attribute( 'sizes', ( $tags->has_class( 'cs-lead' ) ? '' : 'auto, ' ) . '(max-width: 768px) 92vw, (max-width: 1200px) 62vw, 740px' );
			}
		}
		return $tags->get_updated_html() . further_reading( $post );
	}, 30 );
	add_filter( 'litespeed_media_lazy_img_cls_excludes', static fn( $classes ) => array_merge( $classes, array( 'cs-lead' ) ) );
} );

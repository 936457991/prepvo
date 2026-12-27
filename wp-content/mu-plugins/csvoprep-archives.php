<?php
/**
 * Plugin Name: CSVOPrep localized archives
 */
namespace CSVOPrep\Site;

defined( 'ABSPATH' ) || exit;

function local_text( $zh, $tw, $en ) {
	return array( 'zh' => $zh, 'tw' => $tw, 'en' => $en )[ language() ];
}

function local_url( $path ) {
	return trailingslashit( function_exists( 'pll_home_url' ) ? pll_home_url() : home_url() ) . ltrim( $path, '/' );
}

function archive_copy() {
	$term = get_queried_object();
	$type = explode( '-', $term->slug )[0];
	$copy = array(
		'oa' => array(
			local_text( 'OA 在线笔试题解', 'OA 線上筆試題解', 'Online assessment practice' ),
			local_text( '按公司查看笔试题型、解题思路、边界条件和时间安排。', '依公司瀏覽筆試題型、解題思路、邊界條件與時間安排。', 'Explore company assessments, coding problems, edge cases and time management tips.' ),
		),
		'vo' => array(
			local_text( 'VO 技术面试经验', 'VO 技術面試經驗', 'Technical interview experiences' ),
			local_text( '从技术电话面试到终面，了解各轮编程、系统设计和行为面试的考查重点。', '從技術電話面試到終面，了解各輪程式設計、系統設計與行為面試的重點。', 'Read about technical screens, coding rounds, system design and behavioral interviews.' ),
		),
		'news' => array(
			local_text( '海外求职动态', '海外求職動態', 'Hiring news' ),
			local_text( '查看海外科技岗位、招聘流程与求职准备的最新动态。', '瀏覽海外科技職缺、招聘流程與求職準備的最新動態。', 'Updates on technology roles, hiring processes and interview preparation.' ),
		),
	);
	return $copy[ $type ] ?? array( $term->name, local_text( '浏览本分类的文章。', '瀏覽此分類的文章。', 'Browse articles in this category.' ) );
}

// Keep GeneratePress wrappers, sidebars and pagination. Use the main query rather
// than the empty GenerateBlocks loop element for taxonomy archives.
add_filter( 'generate_element_display', static function ( $show, $id ) {
	return $show && ! ( is_category() && 'loop-template' === get_post_meta( $id, '_generate_block_type', true ) );
}, 30, 2 );

// Keep non-banner media (emails, editor screenshots and diagrams) intact inside
// the same frame as purpose-made covers. Never alter the post's featured image.
function framed_preview( $width, $height ) {
	return $width > 0 && $height > 0 && abs( $width / $height - 16 / 9 ) > .1;
}

function article_card( $post ) {
	$title = get_the_title( $post );
	// Use medium previews to avoid the browser selecting full
	// screenshots from the original WordPress srcset for a wide card.
	$thumb = wp_get_attachment_image_src( get_post_thumbnail_id( $post ), 'medium' );
	$image = $thumb ? sprintf(
		'<img class="%s" src="%s" alt="" width="%d" height="%d" loading="lazy" decoding="async">',
		framed_preview( $thumb[1], $thumb[2] ) ? 'cs-framed' : 'cs-banner',
		esc_url( preview_url( $thumb[0] ) ), $thumb[1], $thumb[2]
	) : '';
	$published = article_date_post( $post );
	return sprintf(
		'<article class="cs-card"><a href="%s">%s<span><time datetime="%s">%s</time><strong>%s</strong></span></a></article>',
		esc_url( get_permalink( $post ) ), $image, esc_attr( get_the_date( 'c', $published ) ),
		esc_html( get_the_date( 'Y-m-d', $published ) ), esc_html( $title )
	);
}

function directory_links( $with_companies = true ) {
	// Compare canonical destinations so pagination never loses the current topic.
	$id = get_queried_object_id();
	$current = is_category() ? get_category_link( $id ) : get_permalink( $id );
	$links = array( local_url( 'blog/' ) => local_text( '全部案例', '全部案例', 'All experiences' ) );
	// Resolve all three from their original term IDs. A slug lookup for "news"
	// on translated pages is filtered to the current language by Polylang.
	$categories = array(
		16 => local_text( 'OA 笔试', 'OA 筆試', 'OA practice' ),
		17 => local_text( 'VO 面试', 'VO 面試', 'Interviews' ),
		18 => local_text( '招聘动态', '徵才動態', 'Hiring news' ),
	);
	foreach ( $categories as $id => $label ) {
		$term = function_exists( 'pll_get_term' ) ? pll_get_term( $id ) : $id;
		$url  = $term ? get_category_link( $term ) : '';
		if ( $url && ! is_wp_error( $url ) ) {
			$links[ $url ] = $label;
		}
	}
	$html = '<nav class="cs-topics" aria-label="' . esc_attr( local_text( '按主题浏览', '依主題瀏覽', 'Browse topics' ) ) . '">';
	$html .= '<div class="cs-topic-row">';
	foreach ( $links as $url => $label ) {
		$active = $current === $url ? ' aria-current="page"' : '';
		$html .= '<a href="' . esc_url( $url ) . '"' . $active . '>' . esc_html( $label ) . '</a>';
	}
	return $html . '</div>' . ( $with_companies ? company_row() : '' ) . '</nav>';
}

// Excluding a term at the query level would also exclude its posts.
add_filter( 'aioseo_sitemap_terms', static function ( $entries ) {
	return array_values( array_filter( $entries, static function ( $entry ) {
		return '/en/category/uncategorized/' !== wp_parse_url( $entry['loc'] ?? '', PHP_URL_PATH );
	} ) );
} );

function browse_links() {
	echo '<nav class="cs-browse" aria-label="' . esc_attr( local_text( '继续浏览', '繼續瀏覽', 'Continue browsing' ) ) . '">' .
		'<a href="' . esc_url( local_url( 'blog/' ) ) . '">' . esc_html( local_text( '全部案例', '全部案例', 'All experiences' ) ) . ' →</a>' .
		'<a href="' . esc_url( directory_url() ) . '">' . esc_html( local_text( '按公司浏览', '依公司瀏覽', 'Browse companies' ) ) . ' →</a></nav>';
}

function archive_results( $label ) {
	global $wp_query;
	echo '<div class="cs-grid">';
	foreach ( $wp_query->posts as $post ) {
		echo article_card( $post );
	}
	echo '</div>';
	the_posts_pagination( array(
		'class'              => 'cs-result-pages',
		'screen_reader_text' => $label,
		'prev_text'          => local_text( '上一页', '上一頁', 'Previous' ),
		'next_text'          => local_text( '下一页', '下一頁', 'Next' ),
	) );
}

add_action( 'wp', static function () {
	if ( is_admin() || is_feed() || wp_is_json_request() ) {
		return;
	}
	if ( is_404() ) {
		// Keep the theme's error template and the original HTTP status.
		add_filter( 'generate_404_title', static fn() => local_text( '404 · 找不到这个页面', '404 · 找不到這個頁面', '404 · Page not found' ) );
		add_filter( 'generate_404_text', static fn() => local_text( '试试搜索公司、岗位或题型。', '試試搜尋公司、職缺或題型。', 'Try a company, role or interview topic.' ) );
		add_action( 'generate_after_content', __NAMESPACE__ . '\\browse_links' );
		return;
	}
	if ( is_search() ) {
		// Preserve the main query, its ranking, and the scope of the form used.
		add_filter( 'generate_has_default_loop', '__return_false' );
		add_action( 'generate_before_main_content', static function () {
			global $wp_query;
			$count = (int) $wp_query->found_posts;
			$title = $count ? local_text( '搜索结果', '搜尋結果', 'Search results' ) : local_text( '没有匹配的结果', '沒有符合的結果', 'No results found' );
			echo '<div class="cs-archive cs-search-results"><h1>' . esc_html( $title ) .
				( $count ? ' <span>' . esc_html( number_format_i18n( $count ) ) . '</span>' : '' ) . '</h1>';
			echo case_search( 'post' === get_query_var( 'post_type' ), get_search_query( false ) );
			if ( $wp_query->posts ) {
				archive_results( local_text( '搜索结果分页', '搜尋結果分頁', 'Search result pages' ) );
			} else {
				echo '<p>' . esc_html( local_text( '试试更短的关键词，例如 Stripe 或 OA。', '試試更短的關鍵字，例如 Stripe 或 OA。', 'Try a shorter search, such as Stripe or OA.' ) ) . '</p>';
				browse_links();
			}
			echo '</div>';
		} );
		return;
	}
	if ( ! is_category() ) {
		return;
	}
	list( $title, $intro ) = archive_copy();
	$number = (int) get_query_var( 'paged' );
	$suffix = $number > 1 ? ' · ' . $number : '';
	add_filter( 'aioseo_title', static fn() => $title . $suffix . ' - CSVOPrep' );
	add_filter( 'aioseo_description', static fn() => $intro );
	if ( is_category( 1 ) || empty( $GLOBALS['wp_query']->posts ) ) {
		add_filter( 'aioseo_robots_meta', static fn( $attributes ) => array_merge( $attributes, array( 'noindex' => 'noindex' ) ) );
	} elseif ( $number > 1 && get_option( 'blog_public' ) ) {
		add_filter( 'aioseo_robots_meta', static fn( $attributes ) => array_diff_key( $attributes, array( 'noindex' => 1, 'nofollow' => 1 ) ) );
	}
	add_filter( 'generate_has_default_loop', '__return_false' );
	add_action( 'generate_before_main_content', static function () use ( $title, $intro ) {
		global $wp_query;
		echo '<div class="cs-archive"><h1>' . esc_html( $title ) . '</h1><p>' . esc_html( $intro ) . '</p>' . directory_links();
		if ( ! $wp_query->posts ) {
			echo '<p>' . esc_html( local_text( '暂无文章，请浏览其他分类。', '暫無文章，請瀏覽其他分類。', 'No posts yet. Choose another topic above.' ) ) . '</p>';
		} else {
			archive_results( local_text( '分类分页', '分類分頁', 'Category pages' ) );
		}
		echo '</div>';
	} );
} );

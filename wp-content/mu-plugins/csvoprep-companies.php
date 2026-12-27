<?php
/**
 * Plugin Name: CSVOPrep company guides and further reading
 */
namespace CSVOPrep\Site;

defined( 'ABSPATH' ) || exit;

function company_catalog() {
	static $catalog, $generation;
	$current = did_action( 'csvoprep_company_catalog_changed' );
	if ( isset( $catalog ) && $generation === $current ) {
		return $catalog;
	}
	$generation = $current;
	$catalog = array();
	$terms = get_terms( array( 'taxonomy' => COMPANY_TAX, 'hide_empty' => false ) );
	if ( is_wp_error( $terms ) ) {
		return $catalog;
	}
	$guides = get_option( 'csvoprep_company_guides', array() );
	$lang = language();
	$pages = array();
	foreach ( $terms as $term ) {
		$id = $term->term_id;
		$key = $term->slug;
		$aliases = preg_split( '/\s*[,，|]\s*/u', get_term_meta( $id, 'cs_aliases', true ), -1, PREG_SPLIT_NO_EMPTY );
		$original = get_term_meta( $id, 'cs_original_guide', true ) ?: $key;
		$page = (int) ( $guides[ $original ][ $lang ] ?? 0 );
		if ( $page ) {
			$pages[] = $page;
		}
		$catalog[ $key ] = array(
			'id' => (int) $id, 'name' => $term->name, 'aliases' => $aliases, 'page' => $page,
			'guide_key' => $original,
			'intro' => get_term_meta( $id, 'cs_intro_' . $lang, true ),
			'priority' => (int) get_term_meta( $id, 'cs_priority', true ),
		);
	}
	if ( $pages ) {
		_prime_post_caches( array_unique( $pages ) );
	}
	return $catalog;
}

function companies() {
	return array_map( static fn( $item ) => $item['name'], company_catalog() );
}

// One pattern for all known names. Match "IBM面经" but not "Meta" in "metadata".
// Prefer a full name to a shorter alias and the first company in a title.
function company_from_title( $title ) {
	static $pattern, $names, $generation;
	$current = did_action( 'csvoprep_company_catalog_changed' );
	if ( ! isset( $pattern ) || $generation !== $current ) {
		$generation = $current;
		$names = array();
		foreach ( company_catalog() as $key => $item ) {
			foreach ( $item['aliases'] as $alias ) {
				$names[ strtolower( $alias ) ] = $key;
			}
		}
		foreach ( companies() as $key => $name ) {
			$names[ strtolower( $name ) ] = $key;
		}
		uksort( $names, static fn( $a, $b ) => strlen( $b ) <=> strlen( $a ) );
		$parts = array();
		foreach ( array_keys( $names ) as $name ) {
			$parts[] = ( preg_match( '/^[a-z0-9]/', $name ) ? '(?<![a-z0-9])' : '' ) .
				preg_quote( $name, '~' ) . ( preg_match( '/[a-z0-9]$/', $name ) ? '(?![a-z0-9])' : '' );
		}
		$pattern = $parts ? '~' . implode( '|', $parts ) . '~u' : '';
	}
	$title = strtolower( preg_replace( '/\s+/u', ' ', html_entity_decode( $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	return $pattern && preg_match( $pattern, $title, $match ) ? $names[ $match[0] ] : '';
}

// Use one taxonomy query for all visible posts, even for a large directory.
// Manual assignments replace automatic matching and may cover several companies.
function company_membership( $lang = '' ) {
	static $indexes = array(), $generation;
	$current = did_action( 'csvoprep_company_index_changed' );
	if ( $generation !== $current ) {
		$indexes = array();
		$generation = $current;
	}
	$lang = $lang ?: ( function_exists( 'pll_current_language' ) ? pll_current_language() : '' );
	if ( isset( $indexes[ $lang ] ) ) {
		return $indexes[ $lang ];
	}
	$index = array( 'posts' => array(), 'companies' => array() );
	$articles = article_index( $lang );
	if ( ! $articles ) {
		return $indexes[ $lang ] = $index;
	}
	$terms = wp_get_object_terms( array_keys( $articles ), COMPANY_TAX, array(
		'fields' => 'all_with_object_id', 'update_term_meta_cache' => false,
	) );
	$assigned = array();
	if ( ! is_wp_error( $terms ) ) {
		foreach ( $terms as $term ) {
			$assigned[ $term->object_id ][] = $term->slug;
		}
	}
	foreach ( $articles as $id => $entry ) {
		$keys = $assigned[ $id ] ?? ( $entry->managed ? array() : array( company_from_title( $entry->post_title ) ) );
		foreach ( $keys as $key ) {
			if ( '' !== $key && isset( company_catalog()[ $key ] ) ) {
				$index['posts'][ $id ][] = $key;
				$index['companies'][ $key ][] = $id;
			}
		}
	}
	return $indexes[ $lang ] = $index;
}

function company_name( $post ) {
	return company_membership()['posts'][ $post->ID ][0] ?? '';
}

function company_page_key( $id ) {
	foreach ( company_catalog() as $key => $item ) {
		if ( $id && $item['page'] === (int) $id ) {
			return $key;
		}
	}
	return '';
}

function guide_link( $key ) {
	$id = company_catalog()[ $key ]['page'] ?? 0;
	if ( ! $id ) {
		return isset( company_membership()['companies'][ $key ] ) ? company_template_url( $key ) : '';
	}
	if ( 'page' !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) || '' !== get_post_field( 'post_password', $id, 'raw' ) ) {
		return '';
	}
	if ( function_exists( 'pll_get_post_language' ) && pll_get_post_language( $id ) !== pll_current_language() ) {
		return '';
	}
	return get_permalink( $id );
}

// The index contains only published, public post titles and IDs. Use the current
// Polylang query so a fallback never links readers to another language.
function article_index( $lang = '' ) {
	static $indexes = array(), $generation;
	$current = did_action( 'csvoprep_company_index_changed' );
	if ( $generation !== $current ) {
		$indexes = array();
		$generation = $current;
	}
	$lang = $lang ?: ( function_exists( 'pll_current_language' ) ? pll_current_language() : '' );
	if ( isset( $indexes[ $lang ] ) ) {
		return $indexes[ $lang ];
	}
	$index = array();
	$args = array(
		'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false,
		'posts_per_page' => -1, 'suppress_filters' => false, 'csvoprep_article_list' => true,
		'update_post_term_cache' => false, 'update_post_meta_cache' => false,
	);
	if ( $lang ) {
		$args['lang'] = $lang;
	}
	// Fetch IDs through Polylang, then just the indexed fields, without
	// materializing every full post or storing partial WP_Post objects.
	$args['fields'] = 'ids';
	$ids = array_map( 'absint', get_posts( $args ) );
	if ( ! $ids ) {
		return $indexes[ $lang ] = $index;
	}
	global $wpdb;
	$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
	$posts = $wpdb->get_results( $wpdb->prepare(
		"SELECT p.ID, p.post_title, p.post_date, p.post_date_gmt, p.post_modified, p.post_modified_gmt, EXISTS (
			SELECT 1 FROM $wpdb->postmeta m WHERE m.post_id = p.ID AND m.meta_key = '_cs_company_mode'
		) AS managed FROM $wpdb->posts p WHERE p.ID IN ($placeholders)", $ids
	), OBJECT_K );
	// Preserve the source publication order from the language-filtered query.
	foreach ( $ids as $id ) {
		if ( isset( $posts[ $id ] ) ) {
			$index[ $id ] = $posts[ $id ];
		}
	}
	return $indexes[ $lang ] = $index;
}

function company_articles( $key ) {
	$labels = array(
		'oa'   => local_text( 'OA · 在线笔试', 'OA · 線上筆試', 'OA · Online assessments' ),
		'vo'   => local_text( 'VO · 技术面试', 'VO · 技術面試', 'VO · Technical interviews' ),
		'news' => local_text( '招聘动态', '徵才動態', 'Hiring news' ),
	);
	$ids = company_membership()['companies'][ $key ] ?? array();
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
	$tools = '';
	if ( count( $groups ) > 1 ) {
		$short = array( 'oa' => 'OA', 'vo' => 'VO', 'news' => local_text( '招聘', '徵才', 'News' ) );
		$tools = '<nav class="cs-jump" aria-label="' . esc_attr( local_text( '跳到专题章节', '跳至專題段落', 'Guide sections' ) ) . '">';
		foreach ( $labels as $group => $label ) {
			if ( ! empty( $groups[ $group ] ) ) {
				$count = count( $groups[ $group ] );
				$tools .= '<a href="#guide-' . $group . '" aria-label="' . esc_attr( $label . ' (' . $count . ')' ) . '">' .
					esc_html( $short[ $group ] ) . ' <span>' . $count . '</span></a>';
			}
		}
		$tools .= '</nav>';
	}
	$tools .= company_practice( company_catalog()[ $key ] );
	$html = $tools ? '<div class="cs-guide-tools">' . $tools . '</div>' : '';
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
	// Keep the cross-topic links crawlable, below the company's own reports.
	return $html . '<div class="cs-guide-more">' . directory_links( false ) . '</div>';
}

function further_reading( $current ) {
	$key = company_name( $current );
	$brand = companies()[ $key ] ?? '';
	$ids = array();
	foreach ( article_index() as $id => $item ) {
		if ( $current->ID === (int) $id ) {
			continue;
		}
		if ( $key && in_array( $key, company_membership()['posts'][ $id ] ?? array(), true ) ) {
			$ids[] = (int) $id;
		}
		if ( count( $ids ) === 3 ) {
			break;
		}
	}
	if ( count( $ids ) < 3 ) {
		do_action( 'litespeed_tag_add', 'cs-fallback-' . language() );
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
	$dependencies = array();
	if ( $key ) {
		$dependencies[] = 'cs-peers-' . language() . '-' . company_catalog()[ $key ]['id'];
	}
	foreach ( $ids as $related ) {
		$dependencies[] = 'cs-ref-' . $related;
	}
	do_action( 'litespeed_tag_add', $dependencies );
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
	if ( is_admin() || wp_is_json_request() || is_feed() || ! is_singular( 'post' ) ) {
		return;
	}
	$post = get_queried_object();
	if ( post_password_required( $post ) ) {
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
				$width  = (int) $tags->get_attribute( 'width' );
				$height = (int) $tags->get_attribute( 'height' );
				// Only standard landscape covers are candidates for the compact
				// introduction. Keep taller screenshots and diagrams at reading size.
				if ( $width >= 640 && $height > 0 && abs( $width / $height - 16 / 9 ) < 0.035 ) {
					$tags->add_class( 'cs-wide-lead' );
				}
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

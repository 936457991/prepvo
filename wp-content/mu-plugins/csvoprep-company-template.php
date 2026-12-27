<?php
/**
 * Plugin Name: CSVOPrep shared company guide template
 */
namespace CSVOPrep\Site;

defined( 'ABSPATH' ) || exit;

function company_is_indexable( $ids ) {
	return count( $ids ) >= 2;
}

function company_template_url( $key, $lang = '' ) {
	$base = function_exists( 'pll_home_url' ) ? pll_home_url( $lang ) : home_url( '/' );
	return trailingslashit( $base ) . 'company/' . $key . '/';
}

// Use the directory Page for the theme shell only. The internal query variable
// comes from a validated URL path, never from a public query parameter.
add_filter( 'request', static function ( $vars ) {
	global $wp;
	if ( is_admin() || ! preg_match( '~^(?:(en|zh-tw)/)?company/([^/]+)$~D', $wp->request ?? '', $match ) ) {
		return $vars;
	}
	$lang = $match[1] ?: 'zh';
	$locale = 'zh-tw' === $lang ? 'tw' : $lang;
	$key = sanitize_title( rawurldecode( $match[2] ) );
	$term = get_term_by( 'slug', $key, COMPANY_TAX );
	if ( ! $term || $term->slug !== $key || rawurldecode( $key ) !== rawurldecode( $match[2] ) ) {
		return $vars;
	}
	$original = get_term_meta( $term->term_id, 'cs_original_guide', true ) ?: $key;
	if ( ! empty( get_option( 'csvoprep_company_guides', array() )[ $original ][ $locale ] ) ) {
		// Permalink Manager owns existing, independently editable Pages.
		return $vars;
	}
	$id = get_option( 'csvoprep_directory_pages', array() )[ $locale ] ?? 0;
	if ( ! $id || 'publish' !== get_post_status( $id ) || '' !== get_post_field( 'post_password', $id, 'raw' ) ||
		( function_exists( 'pll_get_post_language' ) && pll_get_post_language( $id ) !== $lang ) ) {
		return $vars;
	}
	return array( 'page_id' => $id, 'lang' => $lang, 'cs_company_template' => $key, 'do_not_redirect' => 1 );
}, 20 );

// Empty terms and missing translations must never render the directory as a guide.
add_filter( 'pre_handle_404', static function ( $handled, $query ) {
	$key = $query->get( 'cs_company_template' );
	if ( $key && ! isset( company_membership()['companies'][ $key ] ) ) {
		$query->set_404();
		status_header( 404 );
		nocache_headers();
		add_filter( 'do_redirect_guess_404_permalink', '__return_false' );
		return true;
	}
	return $handled;
}, 10, 2 );

function company_template_meta( $key, $title, $description ) {
	$url = company_template_url( $key );
	$base = directory_url();
	add_filter( 'redirect_canonical', '__return_false' );
	add_filter( 'pll_check_canonical_url', '__return_false', 99 );
	add_filter( 'permalink_manager_filter_redirect', '__return_false' );
	add_filter( 'single_post_title', static fn( $name, $post ) => get_queried_object_id() === $post->ID ? $title : $name, 20, 2 );
	add_filter( 'get_canonical_url', static fn( $link, $post ) => get_queried_object_id() === $post->ID ? $url : $link, 20, 2 );
	add_filter( 'aioseo_canonical_url', static fn() => $url, 30 );
	add_filter( 'aioseo_facebook_tags', static fn( $tags ) => array_merge( $tags, array( 'og:url' => $url ) ), 30 );
	add_filter( 'aioseo_schema_output', static function ( $nodes ) use ( $url, $base, $title, $description ) {
		foreach ( $nodes as &$node ) {
			if ( ( $node['url'] ?? '' ) === $base && 'WebPage' === ( $node['@type'] ?? '' ) ) {
				$node['url'] = $url;
				$node['@id'] = $url . '#webpage';
				$node['name'] = $title;
				$node['description'] = $description;
			}
		}
		return $nodes;
	}, 30 );
	add_filter( 'pll_translation_url', static function ( $link, $lang ) use ( $key ) {
		return $link && isset( company_membership( $lang )['companies'][ $key ] )
			? company_template_url( $key, $lang ) : null;
	}, 20, 2 );
	// Never offer the shared directory as the edit target for a single company.
	add_filter( 'get_edit_post_link', static fn( $link, $id ) => get_queried_object_id() === $id ? null : $link, 20, 2 );
}

function company_summary( $key, $ids ) {
	$name = company_catalog()[ $key ]['name'];
	$count = count( $ids );
	$latest = wp_strip_all_tags( article_index()[ $ids[0] ]->post_title );
	return local_text(
		"共收录 {$count} 篇 {$name} 求职案例，最新一篇是《{$latest}》。",
		"共收錄 {$count} 篇 {$name} 求職案例，最新一篇是《{$latest}》。",
		sprintf( '%d %s %s. Latest report: %s', $count, $name, 1 === $count ? 'report' : 'reports', $latest )
	);
}

// Decorate the existing GeneratePress title, keeping the Page's H1 and SEO
// metadata independent of the presentation. A text mark also works for new terms.
function company_guide_header( $name, $ids ) {
	add_action( 'generate_before_page_title', static function () use ( $name ) {
		if ( in_the_loop() && is_main_query() && get_the_ID() === get_queried_object_id() ) {
			preg_match( '/[\p{L}\p{N}]/u', $name, $initial );
			echo '<span class="cs-guide-mark" aria-hidden="true">' . esc_html( $initial[0] ?? '#' ) . '</span>';
		}
	} );
	add_action( 'generate_after_page_title', static function () use ( $ids ) {
		if ( ! in_the_loop() || ! is_main_query() || get_the_ID() !== get_queried_object_id() ) {
			return;
		}
		$count = count( $ids );
		$reports = local_text( "共 {$count} 篇案例", "共 {$count} 篇案例", sprintf( '%d %s', $count, 1 === $count ? 'report' : 'reports' ) );
		$date = get_the_date( 'Y-m-d', article_date_post( $ids[0] ) );
		$latest = local_text( '最近发布于', '最近發表於', 'Latest post' );
		echo '<p class="cs-guide-summary">' . esc_html( $reports ) . '<span> · ' . esc_html( $latest ) .
			' <time datetime="' . esc_attr( $date ) . '">' . esc_html( $date ) . '</time></span></p>';
		company_script();
		add_action( 'wp_footer', __NAMESPACE__ . '\company_dialog', 9 );
		echo '<a class="cs-guide-switch cs-company-more" href="' . esc_url( directory_url() ) . '">' .
			esc_html( local_text( '切换公司', '切換公司', 'Switch company' ) ) . '</a>';
	} );
}

// One renderer for both legacy Pages and companies that only have a term.
add_action( 'wp', static function () {
	if ( is_admin() || ! is_page() || is_feed() || wp_is_json_request() || post_password_required() ) {
		return;
	}
	$key = selected_company();
	if ( '' === $key || ! isset( company_catalog()[ $key ] ) ) {
		return;
	}
	$company = company_catalog()[ $key ];
	do_action( 'litespeed_tag_add', 'cs-guide-' . $company['id'] );
	$ids = company_membership()['companies'][ $key ] ?? array();
	$virtual = (bool) get_query_var( 'cs_company_template' );
	$page = get_queried_object();
	$title = $virtual ? $company['name'] . local_text( ' 笔试与面试专题', ' 筆試與面試專題', ' assessments and interviews' ) : $page->post_title;
	$intro = $company['intro'];
	if ( ! $virtual && preg_match( '~<p\b[^>]*>(.*?)</p>~is', $page->post_content, $match ) ) {
		$intro = wp_strip_all_tags( strip_shortcodes( $match[1] ), true );
	}
	if ( '' === $intro && $ids ) {
		$intro = company_summary( $key, $ids );
	}
	page_meta( $title, $intro );
	if ( $virtual ) {
		company_template_meta( $key, $title, $intro );
	}
	if ( ! company_is_indexable( $ids ) ) {
		company_noindex();
	}
	add_filter( 'generate_show_title', '__return_true', 30 );
	if ( $ids ) {
		company_guide_header( $company['name'], $ids );
	}
	add_filter( 'the_content', static function ( $html ) use ( $key, $virtual, $company ) {
		if ( ! in_the_loop() || ! is_main_query() || get_the_ID() !== get_queried_object_id() ) {
			return $html;
		}
		if ( $virtual ) {
			$html = '' !== $company['intro'] ? '<p>' . esc_html( $company['intro'] ) . '</p>' : '';
		}
		return $html . company_articles( $key );
	}, 30 );
}, 8 );

<?php
/**
 * Plugin Name: CSVOPrep article navigation
 */
namespace CSVOPrep\Site;

defined( 'ABSPATH' ) || exit;

// Estimate from the post itself, excluding the generated directory, links and
// consultation panels. A mixed-language article can contain both Han and Latin text.
function article_read_minutes() {
	static $minutes = array();
	$id = get_the_ID();
	if ( ! isset( $minutes[ $id ] ) ) {
		$html = get_post_field( 'post_content', $id, 'raw' );
		$text = html_entity_decode( wp_strip_all_tags( str_replace( '>', '> ', $html ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$characters = preg_match_all( '/\p{Han}/u', $text );
		$words = preg_match_all( '/[\p{Latin}\p{N}_]+/u', $text );
		$minutes[ $id ] = (int) ceil( $characters / 320 + $words / 220 );
	}
	return $minutes[ $id ];
}

// Keep the estimated time with the native date and author, even without JS.
add_filter( 'generate_post_author_output', static function ( $byline ) {
	if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ||
		get_the_ID() !== get_queried_object_id() || post_password_required() ) {
		return $byline;
	}
	$minutes = article_read_minutes();
	if ( ! $minutes ) {
		return $byline;
	}
	$label = sprintf( local_text( '约 %d 分钟', '約 %d 分鐘', '%d min read' ), $minutes );
	return $byline . '<span class="cs-read-time">' . esc_html( $label ) . '</span>';
}, 30 );

// Work on the rendered article only, before related reading and consultation
// panels. Preserve anchors from the editor and leave existing TOCs alone.
function article_sections( $html, &$toc = '' ) {
	$toc = '';
	if ( substr_count( strtolower( $html ), '<h2' ) < 3 ||
		preg_match( '/(?:wp-block-(?:aioseo-table-of-contents|table-of-contents)|ez-toc-container|cs-toc|lwptoc)/i', $html ) ) {
		return $html;
	}

	$tags = new \WP_HTML_Tag_Processor( $html );
	$sections = array();
	$used = array();
	$heading = null;
	while ( $tags->next_token() ) {
		if ( '#text' === $tags->get_token_type() && null !== $heading ) {
			$heading['text'] .= $tags->get_modifiable_text();
			continue;
		}
		if ( '#tag' !== $tags->get_token_type() ) {
			continue;
		}
		if ( ! $tags->is_tag_closer() ) {
			$id = (string) $tags->get_attribute( 'id' );
			if ( '' !== $id ) {
				$used[ $id ] = true;
			}
			if ( 'H2' === $tags->get_tag() ) {
				$heading = array( 'id' => $id, 'text' => '' );
			} elseif ( null !== $heading && 'BR' === $tags->get_tag() ) {
				$heading['text'] .= ' ';
			}
		} elseif ( 'H2' === $tags->get_tag() && null !== $heading ) {
			$heading['text'] = trim( $heading['text'] );
			$sections[] = $heading;
			$heading = null;
		}
	}

	$links = array();
	$tags = new \WP_HTML_Tag_Processor( $html );
	foreach ( $sections as $index => $section ) {
		if ( ! $tags->next_tag( 'H2' ) ) {
			return $html;
		}
		if ( '' === $section['text'] ) {
			continue;
		}
		$id = $section['id'];
		if ( '' === $id ) {
			$id = 'cs-section-' . ( $index + 1 );
			while ( isset( $used[ $id ] ) ) {
				$id .= '-1';
			}
			$tags->set_attribute( 'id', $id );
		}
		$used[ $id ] = true;
		$links[ $id ] = '<li><a href="#' . esc_attr( rawurlencode( $id ) ) . '">' . esc_html( $section['text'] ) . '</a></li>';
	}
	if ( count( $links ) < 3 ) {
		return $html;
	}
	$label = local_text( '本文目录', '文章目錄', 'On this page' );
	$toc = '<details class="cs-toc"><summary>' . $label . ' <span>(' . count( $links ) . ')</span></summary>' .
		'<nav aria-label="' . esc_attr( $label ) . '"><ol>' . implode( '', $links ) . '</ol></nav></details>';
	return $tags->get_updated_html();
}

add_filter( 'the_content', static function ( $html ) {
	if ( is_admin() || is_feed() || wp_is_json_request() || ! is_singular( 'post' ) ||
		! in_the_loop() || ! is_main_query() || get_the_ID() !== get_queried_object_id() || post_password_required() ) {
		return $html;
	}
	$key = company_name( get_queried_object() );
	$guide = $key ? guide_link( $key ) : '';
	$link = $guide ? '<a class="cs-guide-link" href="' . esc_url( $guide ) . '">' .
		esc_html( companies()[ $key ] . local_text( ' 面试专题', ' 面試專題', ' interview guide' ) ) . ' →</a>' : '';
	$html = article_sections( $html, $toc );
	if ( $toc || article_read_minutes() > 1 ) {
		wp_enqueue_script( 'csvoprep-reader', plugins_url( 'csvoprep-reader.js', __FILE__ ), array(),
			filemtime( __DIR__ . '/csvoprep-reader.js' ), true );
	}
	$tools = $link || $toc ? '<div class="cs-article-tools">' . $link . $toc . '</div>' : '';
	return $tools . $html;
}, 25 );

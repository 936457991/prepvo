<?php
namespace CSVOPrep\Translations;

use WpOrg\Requests\Iri;
use WP_HTML_Tag_Processor;

function absolute_link( $href, $base ) {
	if ( ! $base || ! $href || preg_match( '/^[a-z][a-z0-9+.-]*:/i', $href ) ) {
		return $href;
	}
	$absolute = Iri::absolutize( $base, $href );
	return $absolute ? (string) $absolute : $href;
}

function contains_anchor( $post, $fragment ) {
	$anchor = rawurldecode( $fragment );
	$html = new WP_HTML_Tag_Processor( $post->post_content );
	while ( $html->next_tag() ) {
		if ( $html->get_attribute( 'id' ) === $anchor || ( 'A' === $html->get_tag() && $html->get_attribute( 'name' ) === $anchor ) ) {
			return true;
		}
	}
	return false;
}

function link_with_suffix( $permalink, $parts ) {
	// Routing parameters come from the translated permalink. Preserve the other pairs verbatim,
	// including repeat keys, tracking values and their encoding.
	foreach ( explode( '&', $parts['query'] ?? '' ) as $pair ) {
		$key = rawurldecode( explode( '=', $pair, 2 )[0] );
		if ( '' !== $pair && ! in_array( $key, array( 'p', 'page_id', 'name', 'pagename', 'lang' ), true ) ) {
			$permalink .= ( false === strpos( $permalink, '?' ) ? '?' : '&' ) . $pair;
		}
	}
	return $permalink . ( isset( $parts['fragment'] ) ? '#' . $parts['fragment'] : '' );
}

function is_site_home_link( $parts ) {
	$root = wp_parse_url( get_option( 'home' ), PHP_URL_PATH );
	if ( untrailingslashit( $parts['path'] ?? '' ) !== untrailingslashit( (string) $root ) ) {
		return false;
	}
	// Root URLs can also route to a post, search, feed or plugin action.
	foreach ( explode( '&', $parts['query'] ?? '' ) as $pair ) {
		$key = rawurldecode( explode( '=', $pair, 2 )[0] );
		if ( '' !== $key && ! preg_match( '/^(?:utm_.*|lang|gclid|fbclid)$/D', $key ) ) {
			return false;
		}
	}
	return true;
}

function localized_href( $href, $base, $lang ) {
	if ( ! $href || '#' === $href[0] ) {
		return $href;
	}
	$url = absolute_link( $href, $base );
	$parts = wp_parse_url( $url );
	$site = wp_parse_url( $base );
	if ( ! $parts || ! in_array( $parts['scheme'] ?? '', array( 'https', 'http' ), true )
		|| strcasecmp( $parts['host'] ?? '', $site['host'] ?? '' ) || isset( $parts['user'] )
		|| ( $parts['port'] ?? null ) !== ( $site['port'] ?? null ) ) {
		return $href;
	}
	if ( is_site_home_link( $parts ) ) {
		if ( ! empty( $parts['fragment'] ) ) {
			$front = (int) get_option( 'page_on_front' );
			$translated = $front && 'page' === get_option( 'show_on_front' ) ? pll_get_post( $front, $lang ) : 0;
			$page = $translated ? get_post( $translated ) : null;
			if ( ! $page || 'publish' !== $page->post_status || ! contains_anchor( $page, $parts['fragment'] ) ) {
				return $href;
			}
		}
		$home = pll_home_url( $lang );
		return $home ? link_with_suffix( $home, $parts ) : $href;
	}
	$id = url_to_postid( $url );
	if ( ! $id || ! in_array( get_post_type( $id ), array( 'page', 'post' ), true ) ) {
		return $href;
	}
	$target_id = pll_get_post( $id, $lang );
	$target = $target_id ? get_post( $target_id ) : null;
	if ( ! $target || 'publish' !== $target->post_status || $target->post_password !== '' ) {
		return $href;
	}
	if ( ! empty( $parts['fragment'] ) && ! contains_anchor( $target, $parts['fragment'] ) ) {
		return $href;
	}
	$permalink = get_permalink( $target );
	if ( ! $permalink ) {
		return $href;
	}
	// Polylang can resolve a source URL directly to its translated ID inside the Loop.
	// Compare the URL itself before deciding whether it already points to that language.
	$localized = link_with_suffix( $permalink, $parts );
	return $localized === $url ? $href : $localized;
}

function localize_links( $content, $post, $lang ) {
	$html = new WP_HTML_Tag_Processor( $content );
	$base = get_permalink( $post );
	$skip = array();
	while ( $html->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
		$tag = $html->get_tag();
		if ( in_array( $tag, array( 'PRE', 'CODE', 'SVG', 'MATH', 'TEMPLATE', 'NOSCRIPT', 'KBD', 'SAMP' ), true ) ) {
			if ( $html->is_tag_closer() && end( $skip ) === $tag ) {
				array_pop( $skip );
			} elseif ( ! $html->is_tag_closer() && ! $html->has_self_closing_flag() ) {
				$skip[] = $tag;
			}
		}
		if ( $skip || $html->is_tag_closer() || 'A' !== $tag ) {
			continue;
		}
		$href = $html->get_attribute( 'href' );
		if ( ! is_string( $href ) || null !== $html->get_attribute( 'download' ) ) {
			continue;
		}
		$target = localized_href( $href, $base, $lang );
		if ( $target !== $href ) {
			$html->set_attribute( 'href', $target );
		}
	}
	return $html->get_updated_html();
}

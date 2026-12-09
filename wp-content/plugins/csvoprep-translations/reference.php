<?php
namespace CSVOPrep\Translations;

use Shuchkin\SimpleXLSXGen;

function readable_text( $html ) {
	// MathML often contains both the visual tree and a TeX annotation for the same expression.
	$html = preg_replace( '~<math\b[^>]*>.*?<annotation\b[^>]*encoding=["\']application/x-tex["\'][^>]*>(.*?)</annotation>.*?</math>(?:\1(?![a-z0-9_]))?~is', '$1', $html );
	$html = preg_replace( '~<br\b[^>]*>~i', "\n", $html );
	return html_entity_decode( strip_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

/** Key each link by its opening byte offset, even when its label spans several blocks. */
function reference_links( $html, $base ) {
	$tags = new SourceTokens( $html );
	$links = array();
	$start = null;
	while ( $tags->next_token() ) {
		if ( 'A' !== $tags->get_tag() ) {
			continue;
		}
		$span = $tags->span();
		if ( $tags->is_tag_closer() ) {
			if ( null !== $start ) {
				$label = readable_text( substr( $html, $inner, $span->start - $inner ) );
				$links[ $start ] = array( $label, $url );
				$start = null;
			}
			continue;
		}
		$href = $tags->get_attribute( 'href' );
		if ( is_string( $href ) ) {
			$start = $span->start;
			$inner = $start + $span->length;
			$url = absolute_link( $href, $base );
		}
	}
	return $links;
}

function context_rows( $post, $context, $description ) {
	$rows = array();
	$index = 0;
	$extra = 0;
	foreach ( FIELDS as $field => $label ) {
		if ( 'post_content' === $field && ! empty( $context['featured'] ) ) {
			$rows[] = array( '封面', '特色图', $context['featured']['alt'], $context['featured']['url'] );
		}
		$links = reference_links( $post->$field, $context['url'] );
		foreach ( segment_field( $post->$field, true ) as $segment ) {
			$id = $segment['translatable'] ? sprintf( 'S%04d', ++$index ) : sprintf( 'R%04d', ++$extra );
			$html = substr( $post->$field, $segment['start'], $segment['end'] - $segment['start'] );
			$plain = readable_text( $html );
			$kind = $label;
			if ( preg_match( '~<h([1-6])\b[^>]*>\s*$~i', substr( $post->$field, max( 0, $segment['start'] - 512 ), min( 512, $segment['start'] ) ), $m ) ) {
				$kind = 'H' . $m[1];
			}
			if ( '' !== trim( $plain ) ) {
				$rows[] = array( $id, $kind, $plain, '' );
			}

			$tags = new SourceTokens( $html );
			while ( $tags->next_token() ) {
				$tag = $tags->get_tag();
				if ( 'A' === $tag && ! $tags->is_tag_closer() ) {
					$offset = $segment['start'] + $tags->span()->start;
					if ( isset( $links[ $offset ] ) ) {
						list( $label_text, $href ) = $links[ $offset ];
						$rows[] = array( $id, '超链接', $label_text, $href );
					}
				} elseif ( 'IMG' === $tag && ! $tags->is_tag_closer() ) {
					$image_id = (int) $tags->get_attribute( 'data-id' );
					if ( ! $image_id && preg_match( '/\bwp-image-(\d+)\b/', (string) $tags->get_attribute( 'class' ), $m ) ) {
						$image_id = (int) $m[1];
					}
					$url = $context['images'][ $image_id ] ?? '';
					if ( ! $url && $image_id && function_exists( 'wp_get_original_image_url' ) ) {
						$url = wp_get_original_image_url( $image_id );
					}
					$url = $url ?: absolute_link( (string) $tags->get_attribute( 'src' ), $context['url'] );
					$rows[] = array( $id, '正文图片', (string) $tags->get_attribute( 'alt' ), $url );
				}
			}
			if ( $segment['translatable'] ) {
				foreach ( $segment['protected'] as $key => $raw ) {
					$value = readable_text( $raw );
					$rows[] = array( $id, $key, '' !== trim( $value ) ? $value : $raw, '' );
				}
			}
		}
	}
	if ( null === $description ) {
		$rows[] = array( 'SEO', 'SEO 描述未取得', '请从启用 AIOSEO 的 WordPress 后台重新导出。', '' );
	} elseif ( '' !== $description ) {
		$rows[] = array( 'SEO', 'SEO 描述', $description, '' );
	}
	return $rows;
}

function reference_cells( $post_id, $row ) {
	list( $id, $kind, $value, $url ) = $row;
	// Let the workbook writer create real HTTP hyperlinks; keep all other values literal.
	$link = preg_match( '~^https?://[^\s<>"\x00-\x1f]+$~iD', $url ) ? $url : SimpleXLSXGen::raw( $url );
	// Leave room for supplementary Unicode characters and split long code samples losslessly.
	foreach ( mb_str_split( '' === $value ? ' ' : $value, 15000 ) as $i => $part ) {
		yield array( $post_id, $id, $kind, workbook_text( $part, 85 ), 0 === $i ? $link : '' );
	}
}

<?php
namespace CSVOPrep\Translations;

use RuntimeException;
use WP_HTML_Tag_Processor;

/** Expose the original byte span so untouched block markup is never serialized again. */
final class SourceTokens extends WP_HTML_Tag_Processor {
	public function span() {
		$this->set_bookmark( 'segment' );
		return $this->bookmarks['segment'];
	}
}

const FIELDS = array( 'post_title' => '标题', 'post_excerpt' => '摘要', 'post_content' => '正文' );

function fingerprint( $post ) {
	$values = array();
	foreach ( FIELDS as $field => $label ) {
		$values[] = str_replace( array( "\r\n", "\r" ), "\n", $post->$field );
	}
	return hash( 'sha256', serialize( $values ) );
}

function segment_field( $html, $include_reference = false ) {
	$tokens = new SourceTokens( $html );
	$segments = array();
	$parts = array();
	$start = 0;
	$end = 0;
	$add = static function ( $offset, $raw, $protected ) use ( &$parts, &$start, &$end ) {
		if ( ! $parts ) {
			$start = $offset;
		}
		$parts[] = array( $raw, $protected );
		$end = $offset + strlen( $raw );
	};
	$flush = static function () use ( &$parts, &$segments, &$start, &$end, $include_reference ) {
		$text = '';
		$visible = '';
		$protected = array();
		foreach ( $parts as list( $raw, $literal ) ) {
			if ( $literal ) {
				$key = '⟦' . ( count( $protected ) + 1 ) . '⟧';
				$protected[ $key ] = $raw;
				$text .= $key;
			} else {
				$decoded = html_entity_decode( $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$decoded = str_replace( array( "\r\n", "\r" ), "\n", $decoded );
				$text .= $decoded;
				$visible .= $decoded;
			}
		}
		$translatable = (bool) preg_match( '/[\p{L}\p{N}]/u', $visible );
		if ( $translatable || ( $include_reference && ( $protected || '' !== trim( $visible ) ) ) ) {
			if ( preg_match( '/⟦\d+⟧/u', $visible ) ) {
				throw new RuntimeException( '原文含保留的片段标记。' );
			}
			$segments[] = compact( 'start', 'end', 'text', 'protected', 'translatable' );
		}
		$parts = array();
	};

	$inline = array( 'A', 'STRONG', 'B', 'EM', 'I', 'U', 'S', 'DEL', 'INS', 'SPAN', 'MARK', 'SUB', 'SUP', 'BR', 'IMG', 'SMALL' );
	$opaque = array( 'PRE', 'CODE', 'KBD', 'SAMP', 'SVG', 'MATH', 'TEMPLATE', 'NOSCRIPT' );
	$skip = array();
	$opaque_start = 0;
	while ( $tokens->next_token() ) {
		$type = $tokens->get_token_type();
		$tag = $tokens->get_tag();
		$span = $tokens->span();
		$offset = $span->start;
		$raw = substr( $html, $offset, $span->length );
		if ( $skip || in_array( $tag, $opaque, true ) ) {
			if ( ! $skip ) {
				$opaque_start = $offset;
			}
			if ( in_array( $tag, $opaque, true ) ) {
				if ( $tokens->is_tag_closer() && end( $skip ) === $tag ) {
					array_pop( $skip );
				} elseif ( ! $tokens->is_tag_closer() && ! $tokens->has_self_closing_flag() ) {
					$skip[] = $tag;
				}
			}
			if ( ! $skip ) {
				$add( $opaque_start, substr( $html, $opaque_start, $offset + $span->length - $opaque_start ), true );
			}
		} elseif ( '#text' === $type ) {
			// Protect references, shortcode delimiters, common template tokens and inline code.
			$pattern = '~(\R[\t ]*\R(?:[\t ]*\R)*|https?://[^\s<>]+|\[\[?/?[\w-]+(?:\s+[^\]\r\n]*)?/?\]\]?|\{\{[^{}\n]+\}\}|\{[\w.-]+\}|%(?:\d+\$)?[sdif]|\x60[^\x60\n]+\x60)~u';
			$pieces = preg_split( $pattern, $raw, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_OFFSET_CAPTURE );
			foreach ( $pieces as $index => list( $piece, $at ) ) {
				if ( '' === $piece ) {
					continue;
				}
				if ( $index % 2 && preg_match( '/^\R/u', $piece ) ) {
					$flush();
				} else {
					$add( $offset + $at, $piece, (bool) ( $index % 2 ) );
				}
			}
		} elseif ( in_array( $tag, $inline, true ) ) {
			$add( $offset, $raw, true );
		} else {
			$flush();
		}
	}
	if ( $tokens->paused_at_incomplete_token() || $skip ) {
		throw new RuntimeException( '原文有未闭合的标记或代码块，请先检查原文。' );
	}
	$flush();
	return $segments;
}

function segments( $post ) {
	$result = array();
	foreach ( FIELDS as $field => $label ) {
		foreach ( segment_field( $post->$field ) as $segment ) {
			$id = sprintf( 'S%04d', count( $result ) + 1 );
			$result[ $id ] = $segment + compact( 'field', 'label' );
		}
	}
	return $result;
}

function translated_fields( $post, $segments, $rows, $column ) {
	$fields = array();
	foreach ( FIELDS as $field => $label ) {
		$fields[ $field ] = $post->$field;
	}
	foreach ( array_reverse( $segments, true ) as $id => $segment ) {
		$value = $rows[ $id ][ $column ];
		if ( '' === trim( $value ) || DONE === trim( $value ) ) {
			throw new RuntimeException( "$id 缺少译文。" );
		}
		preg_match_all( '/⟦\d+⟧/u', $value, $matches );
		if ( $matches[0] !== array_keys( $segment['protected'] ) ) {
			throw new RuntimeException( "$id 的占位符缺失、重复或顺序发生变化。" );
		}
		// Excel supplies plain text. Only trusted source tokens become markup or shortcodes.
		$value = htmlspecialchars( $value, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8' );
		$value = str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), $value );
		$value = strtr( $value, $segment['protected'] );
		$field = $segment['field'];
		$fields[ $field ] = substr_replace( $fields[ $field ], $value, $segment['start'], $segment['end'] - $segment['start'] );
	}
	return $fields;
}

<?php
namespace CSVOPrep\Translations;

use RuntimeException;
use Shuchkin\SimpleXLSXGen;
use ZipArchive;

require_once __DIR__ . '/links.php';
require_once __DIR__ . '/reference.php';

const DONE = '已有译文';
const HEADERS = array( '文章 ID', '片段编号', '类型', '简体原文', 'English', '繁體中文（台灣）' );
const PROMPT = '先按文章 ID 和片段编号阅读「原文对照」，查阅图片、链接和占位符。仅在「翻译」表填写 English 和繁體中文（台灣）两列，并翻译单独的 SEO 描述。英文采用自然的技术面试表达，繁体采用台湾常用术语。保留事实、公司名、题号、代码、数字和已有的英文术语。原样保留每个 ⟦数字⟧ 占位符及其顺序。已有译文的格子保持原样。输出同一份 Excel，保留所有工作表、文章 ID 和片段编号。';

function sheet_header( $name, $editable = false ) {
	$color = $editable ? '#156859' : '#244864';
	return '<style bgcolor="' . $color . '" color="#FFFFFF" height="24"><b>' . $name . '</b></style>';
}

function workbook_text( $text, $width = 65 ) {
	$lines = 0;
	foreach ( explode( "\n", $text ) as $line ) {
		$lines += max( 1, (int) ceil( mb_strwidth( $line, 'UTF-8' ) / max( 1, $width - 5 ) ) );
	}
	$height = min( 409, 17 * $lines + 5 );
	return false === strpos( $text, "\n" )
		? '<style height="' . $height . '"><top><wraptext><raw>' . htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ) . '</raw></wraptext></top></style>'
		: SimpleXLSXGen::raw( $text );
}

function seo_fingerprint( $source_hash, $description ) {
	return 'v2:' . hash( 'sha256', $source_hash . "\0" . $description );
}

function post_description( $post ) {
	if ( ! function_exists( 'aioseo' ) ) {
		return null;
	}
	return html_entity_decode( aioseo()->meta->description->getPostDescription( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

function live_context( $post ) {
	$context = array( 'url' => get_permalink( $post ), 'description' => post_description( $post ) );
	$image = get_post_thumbnail_id( $post );
	if ( $image ) {
		$context['featured'] = array( 'url' => (string) wp_get_original_image_url( $image ), 'alt' => get_post_meta( $image, '_wp_attachment_image_alt', true ) );
	}
	return $context;
}

function workbook( iterable $articles ) {
	if ( ! class_exists( SimpleXLSXGen::class ) ) {
		require_once __DIR__ . '/vendor/simplexlsxgen/SimpleXLSXGen.php';
	}
	$rows = array( array_map( static function ( $name ) {
		return sheet_header( $name, in_array( $name, array( HEADERS[4], HEADERS[5] ), true ) );
	}, HEADERS ) );
	$notes = array( array( '复制给 AI 的提示词' ), array( '<style height="94"><top><wraptext>' . PROMPT . '</wraptext></top></style>' ), array( '文章 ID', '原文版本（导入校验）' ) );
	$reference = array( array_map( __NAMESPACE__ . '\\sheet_header', array( '文章 ID', '片段编号', '类型 / 占位符', '原文对照', '目标网址 / 原图' ) ) );
	foreach ( $articles as $article ) {
		list( $post, $has_en, $has_tw ) = $article;
		$context = $article[3] ?? live_context( $post );
		$description = $context['description'];
		$source_hash = fingerprint( $post );
		$notes[] = array( $post->ID, null === $description ? 'unavailable:' . $source_hash : seo_fingerprint( $source_hash, $description ) );
		foreach ( context_rows( $post, $context, $description ) as $row ) {
			foreach ( reference_cells( $post->ID, $row ) as $cells ) {
				$reference[] = $cells;
			}
		}
		foreach ( segments( $post ) as $id => $segment ) {
			if ( strlen( iconv( 'UTF-8', 'UTF-16LE', $segment['text'] ) ) > 65534 ) {
				throw new RuntimeException( "文章 $post->ID 的片段 $id 超过 Excel 单元格上限，请先拆段。" );
			}
			$rows[] = array( $post->ID, $id, $segment['label'], workbook_text( $segment['text'] ), $has_en ? DONE : '', $has_tw ? DONE : '' );
		}
		if ( null !== $description && '' !== $description ) {
			$rows[] = array( $post->ID, 'SEO', 'SEO 描述', workbook_text( $description ), $has_en ? DONE : '', $has_tw ? DONE : '' );
		}
	}
	if ( count( $rows ) === 1 ) {
		throw new RuntimeException( '没有找到待翻译的文章片段。' );
	}
	$book = SimpleXLSXGen::fromArray( $rows, '翻译' )->freezePanes( 'D2' )->autoFilter( 'A1:F' . count( $rows ) );
	foreach ( array( 12, 14, 10, 65, 55, 55 ) as $i => $width ) {
		$book->setColWidth( $i + 1, $width );
	}
	$book->addSheet( $reference, '原文对照' )->freezePanes( 'D2' )->autoFilter( 'A1:E' . count( $reference ) );
	foreach ( array( 12, 14, 18, 85, 75 ) as $i => $width ) {
		$book->setColWidth( $i + 1, $width );
	}
	return $book->addSheet( $notes, '使用说明' )->setColWidth( 1, 88 )->setColWidth( 2, 68 );
}

function xml_part( $zip, $path ) {
	$stat = $zip->statName( $path );
	if ( ! $stat || $stat['size'] > 24 * 1024 * 1024 ) {
		throw new RuntimeException( '工作簿缺少必要数据或工作表太大，请分批导入。' );
	}
	// Leave headroom for the XML buffer, parsed rows and WordPress's error response
	// on hosts that do not allow raising the PHP limit.
	if ( function_exists( 'wp_convert_hr_to_bytes' ) ) {
		$limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
		if ( $limit > 0 && $limit - memory_get_usage( true ) < 2 * $stat['size'] + 2 * MB_IN_BYTES ) {
			throw new RuntimeException( 'PHP 可用内存不足，无法解压工作簿。请分批导入或提高 PHP 内存上限。' );
		}
	}
	$data = $zip->getFromName( $path );
	if ( false === $data || false !== stripos( $data, '<!DOCTYPE' ) || false !== strpos( $data, "\0" ) ) {
		throw new RuntimeException( '工作簿 XML 格式不受支持。' );
	}
	$xml = simplexml_load_string( $data, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
	if ( false === $xml ) {
		throw new RuntimeException( '无法读取工作簿 XML。' );
	}
	return $xml;
}

function cell_text( $node ) {
	return implode( '', array_map( 'strval', $node->xpath( './*[local-name()="t"] | ./*[local-name()="r"]/*[local-name()="t"]' ) ?: array() ) );
}

function sheet_rows( $zip, $path, $strings, $columns ) {
	$xml = xml_part( $zip, $path );
	foreach ( $xml->sheetData->row as $row ) {
		$values = array_fill( 0, $columns, '' );
		foreach ( $row->c as $cell ) {
			if ( ! preg_match( '/^([A-Z]+)\d+$/D', (string) $cell['r'], $match ) || strlen( $match[1] ) !== 1 ) {
				continue;
			}
			$i = ord( $match[1] ) - 65;
			if ( $i >= $columns ) {
				continue;
			}
			if ( isset( $cell->f ) || 'e' === (string) $cell['t'] ) {
				throw new RuntimeException( '请将公式和错误单元格替换为纯文本。' );
			}
			$v = (string) $cell->v;
			switch ( (string) $cell['t'] ) {
				case 'inlineStr':
					$v = cell_text( $cell->is );
					break;
				case 's':
					if ( ! isset( $strings[ $v ] ) ) {
						throw new RuntimeException( '单元格引用的文本不存在。' );
					}
					$v = $strings[ $v ];
			}
			$values[ $i ] = $v;
		}
		if ( implode( '', $values ) !== '' ) {
			yield $values;
		}
	}
}

function read_workbook( $file ) {
	$zip = new ZipArchive();
	if ( true !== $zip->open( $file ) ) {
		throw new RuntimeException( '请选择有效的 .xlsx 工作簿。' );
	}
	try {
		$paths = array();
		foreach ( xml_part( $zip, 'xl/_rels/workbook.xml.rels' )->Relationship as $rel ) {
			$target = (string) $rel['Target'];
			$paths[ (string) $rel['Id'] ] = '/' === substr( $target, 0, 1 ) ? ltrim( $target, '/' ) : 'xl/' . $target;
		}
		$sheets = array();
		foreach ( xml_part( $zip, 'xl/workbook.xml' )->sheets->sheet as $sheet ) {
			$id = (string) $sheet->attributes( 'http://schemas.openxmlformats.org/officeDocument/2006/relationships' )->id;
			$sheets[ (string) $sheet['name'] ] = $paths[ $id ] ?? '';
		}
		if ( empty( $sheets['翻译'] ) || empty( $sheets['使用说明'] ) ) {
			throw new RuntimeException( '请保留「翻译」和「使用说明」两张工作表。' );
		}
		$strings = array();
		if ( false !== $zip->locateName( 'xl/sharedStrings.xml' ) ) {
			foreach ( xml_part( $zip, 'xl/sharedStrings.xml' )->si as $item ) {
				$strings[] = cell_text( $item );
			}
			// The last SimpleXML child otherwise keeps the entire shared string tree alive.
			unset( $item );
		}
		$hashes = array();
		foreach ( sheet_rows( $zip, $sheets['使用说明'], $strings, 2 ) as list( $id, $hash ) ) {
			if ( ctype_digit( $id ) && preg_match( '/^(?:v2:|unavailable:)?[a-f0-9]{64}$/D', $hash ) ) {
				$hashes[ $id ] = $hash;
			}
		}
		$groups = array();
		foreach ( sheet_rows( $zip, $sheets['翻译'], $strings, 6 ) as $n => $row ) {
			if ( 0 === $n ) {
				if ( HEADERS !== $row ) {
					throw new RuntimeException( '请保留「翻译」表的六列表头及其顺序。' );
				}
				continue;
			}
			list( $post, $segment ) = $row;
			if ( ! isset( $hashes[ $post ] ) || ! preg_match( '/^(?:S\d+|SEO)$/D', $segment ) || isset( $groups[ $post ]['rows'][ $segment ] ) ) {
				throw new RuntimeException( '文章版本、片段编号缺失或重复，请核对原工作簿。' );
			}
			$groups[ $post ]['id'] = (int) $post;
			$groups[ $post ]['hash'] = $hashes[ $post ];
			$groups[ $post ]['rows'][ $segment ] = $row;
		}
		if ( ! $groups ) {
			throw new RuntimeException( '工作簿中没有文章。' );
		}
		return array_values( $groups );
	} finally {
		$zip->close();
	}
}

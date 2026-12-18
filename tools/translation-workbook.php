<?php
/**
 * Convert a WordPress Posts export without connecting to the site database.
 * php tools/translation-workbook.php posts.xml translations.xlsx [simplified-language-slug]
 */
namespace CSVOPrep\Translations;

if ( PHP_SAPI !== 'cli' ) {
	exit;
}
if ( $argc < 3 || $argc > 4 ) {
	fwrite( STDERR, "Usage: php tools/translation-workbook.php posts.xml translations.xlsx [simplified-language-slug]\n" );
	exit( 1 );
}
$root = dirname( __DIR__ );
require_once "$root/wp-includes/class-wp-token-map.php";
require_once "$root/wp-includes/html-api/html5-named-character-references.php";
require_once "$root/wp-includes/compat-utf8.php";
require_once "$root/wp-includes/utf8.php";
require_once "$root/wp-includes/Requests/src/Autoload.php";
\WpOrg\Requests\Autoload::register();
foreach ( array( 'span', 'attribute-token', 'decoder', 'tag-processor' ) as $class ) {
	require_once "$root/wp-includes/html-api/class-wp-html-$class.php";
}
require_once "$root/wp-content/plugins/csvoprep-translations/segments.php";
require_once "$root/wp-content/plugins/csvoprep-translations/workbook.php";

function wxr_posts( $path, $source_slug ) {
	$data = file_get_contents( $path );
	if ( false === $data || false !== stripos( $data, '<!DOCTYPE' ) || false !== strpos( $data, "\0" ) ) {
		throw new \RuntimeException( '无法读取 WordPress XML。' );
	}
	$xml = simplexml_load_string( $data, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA );
	if ( ! $xml || ! isset( $xml->channel ) ) {
		throw new \RuntimeException( '请选择 WordPress 导出的 WXR 文件。' );
	}
	$articles = array();
	$groups = array();
	$images = array();
	$featured = array();
	foreach ( $xml->channel->item as $item ) {
		$wp = $item->children( 'wp', true );
		if ( 'attachment' === (string) $wp->post_type ) {
			$images[ (int) $wp->post_id ] = (string) $wp->attachment_url;
		}
		if ( 'post' !== (string) $wp->post_type ) {
			continue;
		}
		$lang = '';
		$group = '';
		foreach ( $item->category as $term ) {
			if ( 'language' === (string) $term['domain'] ) {
				$lang = strtolower( str_replace( '_', '-', (string) $term['nicename'] ) );
			}
			if ( 'post_translations' === (string) $term['domain'] ) {
				$group = (string) $term['nicename'];
			}
		}
		if ( $group ) {
			$groups[ $group ][ $lang ] = true;
		}
		$is_source = $source_slug ? $lang === $source_slug : in_array( $lang, array( '', 'zh', 'zh-cn', 'zh-hans', 'cn' ), true );
		if ( ! $is_source || 'publish' !== (string) $wp->status ) {
			continue;
		}
		$post = (object) array(
			'ID' => (int) $wp->post_id,
			'post_title' => (string) $item->title,
			'post_excerpt' => (string) $item->children( 'excerpt', true )->encoded,
			'post_content' => (string) $item->children( 'content', true )->encoded,
		);
		$context = array( 'url' => (string) $item->link, 'description' => null );
		foreach ( $wp->postmeta as $meta ) {
			$value = (string) $meta->meta_value;
			if ( '_aioseo_description' === (string) $meta->meta_key && '' !== trim( $value ) && ! preg_match( '/#[a-zA-Z]/', $value ) ) {
				$context['description'] = trim( readable_text( $value ) );
			}
			if ( '_thumbnail_id' === (string) $meta->meta_key ) {
				$featured[ $post->ID ] = (int) $value;
			}
		}
		$articles[ $post->ID ] = array( $post, $group, $context );
	}
	ksort( $articles, SORT_NUMERIC );
	foreach ( $articles as list( $post, $group, $context ) ) {
		$members = array_keys( $groups[ $group ] ?? array() );
		$en = (bool) preg_grep( '/^en(?:-|$)/', $members );
		$tw = (bool) array_intersect( array( 'tw', 'zh-tw', 'zh-hant' ), $members );
		if ( ! $en || ! $tw ) {
			$context['images'] = $images;
			if ( isset( $featured[ $post->ID ] ) ) {
				$image = $featured[ $post->ID ];
				$context['featured'] = array( 'alt' => "媒体 #$image", 'url' => $images[ $image ] ?? '' );
			}
			yield array( $post, $en, $tw, $context );
		}
	}
}

try {
	$source_slug = strtolower( str_replace( '_', '-', $argv[3] ?? '' ) );
	if ( ! workbook( wxr_posts( $argv[1], $source_slug ) )->saveAs( $argv[2] ) ) {
		throw new \RuntimeException( '写入 Excel 文件失败。' );
	}
} catch ( \Throwable $e ) {
	fwrite( STDERR, $e->getMessage() . "\n" );
	exit( 1 );
}

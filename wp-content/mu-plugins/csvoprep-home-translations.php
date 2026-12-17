<?php
/**
 * Plugin Name: CSVOPrep homepage translations (December 2026)
 * Description: Copy the reviewed front page blocks into the two existing translations once.
 */

namespace CSVOPrep\HomeTranslations;

defined( 'ABSPATH' ) || exit;

const SOURCE_ID = 2756;
const TARGETS   = array( 3891 => 'en', 3893 => 'zh-TW' );
const BACKUP    = 'csvoprep_home_before_block_sync_20261218_';

/**
 * Translate only text tokens in a copy of the original Gutenberg markup. Preserve
 * the original line breaks, list-item blocks, image IDs, SVGs, tabs and block styles.
 */
function translated_content( string $source, array $rows, string $language ): ?string {
	$lines = array();
	foreach ( $rows as list( $tag, $text ) ) {
		$parts = 'ul' === $tag ? $text : preg_split( '/\n+/', $text );
		array_push( $lines, ...$parts );
	}

	$html = new \WP_HTML_Tag_Processor( $source );
	$original = array();
	while ( $html->next_token() ) {
		if ( '#text' !== $html->get_token_type() ) {
			continue;
		}
		$line = trim( $html->get_modifiable_text() );
		if ( '' === $line ) {
			continue;
		}
		$translation = $lines[ count( $original ) ] ?? '';
		if ( '' === $translation || ! $html->set_modifiable_text( $translation ) ) {
			return null;
		}
		$original[] = $line;
	}

	// Compare the reviewed text independently of WordPress typography and whitespace.
	$letters = preg_replace( '/[^\p{L}\p{N}]+/u', '', implode( $original ) );
	if ( count( $original ) !== count( $lines ) ||
		'5aef2f8b9118a94f93e56a897a33c990c15b24acdff8463db21e0875e8cff98b' !== hash( 'sha256', $letters ) ) {
		return null;
	}

	// Keep GenerateBlocks' serialized attributes in sync with its saved HTML.
	$replace = array();
	foreach ( array( 'contact_us/', 'price/', 'about_us/' ) as $path ) {
		$replace[ 'https://csvoprep.com/' . $path ] = 'https://csvoprep.com/' . strtolower( $language ) . '/' . $path;
	}
	$labels = 'en' === $language
		? array( 'Xuezhang portrait', 'Roger portrait', 'James portrait', 'Isaac portrait', 'VO case ' )
		: array( '學長頭像', 'roger頭像', 'james頭像', 'isaac頭像', 'vo案例 ' );
	foreach ( array( '学长头像', 'roger头像', 'james头像', 'isaac头像', 'vo案例 ' ) as $i => $label ) {
		foreach ( array( 'alt="', '"alt":"' ) as $prefix ) {
			$replace[ $prefix . $label ] = $prefix . $labels[ $i ];
		}
	}
	return strtr( $html->get_updated_html(), $replace );
}

function import_page( int $id, string $source ): bool {
	global $wpdb;
	$language = TARGETS[ $id ] ?? null;
	if ( ! $language ) {
		return false;
	}
	$page = get_post( $id );
	if ( ! $page || $id !== (int) $page->ID || 'page' !== $page->post_type || 'publish' !== $page->post_status ||
		'2026-12-15 16:45:55' !== $page->post_modified || $id !== (int) pll_get_post( SOURCE_ID, strtolower( $language ) ) ) {
		return false;
	}

	$lock = get_post_meta( $id, '_edit_lock', true );
	if ( (int) $lock > time() - 150 ) {
		return false;
	}
	$copy = wp_json_file_decode( __DIR__ . "/home-translations/$language.json", array( 'associative' => true ) );
	if ( empty( $copy['title'] ) || empty( $copy['content'] ) ) {
		return false;
	}
	$content = translated_content( $source, $copy['content'], $language );
	if ( ! $content ) {
		error_log( 'CSVOPrep: source no longer matches the homepage translation for ' . $language );
		return false;
	}

	// Store a separate non-autoloaded backup. Compare all original fields again at write time.
	$before = array(
		'ID'            => $id,
		'post_type'     => 'page',
		'post_status'   => 'publish',
		'post_modified' => $page->post_modified,
		'post_title'    => $page->post_title,
		'post_content'  => $page->post_content,
	);
	$key = BACKUP . $id;
	if ( ! add_option( $key, $before, '', false ) ) {
		return false;
	}
	$written = $wpdb->update( $wpdb->posts, array(
		'post_title'        => $copy['title'],
		'post_content'      => $content,
		'post_modified'     => current_time( 'mysql' ),
		'post_modified_gmt' => current_time( 'mysql', true ),
	), $before );
	if ( 1 !== $written ) {
		delete_option( $key );
		return false;
	}
	clean_post_cache( $id );
	do_action( 'litespeed_purge_post', $id );
	return true;
}

// Run before the main query so the first render and GenerateBlocks CSS use the saved blocks.
add_action( 'wp_loaded', static function () {
	$done = 'csvoprep_home_block_sync_20261218';
	if ( get_option( $done ) || ! function_exists( 'pll_get_post' ) ||
		'csvoprep.com' !== wp_parse_url( site_url(), PHP_URL_HOST ) ) {
		return;
	}
	$source = get_post( SOURCE_ID );
	if ( ! $source || '2026-12-17 21:58:05' !== $source->post_modified ||
		'CSVOPrep 面试辅助 | VO辅助 | OA辅导 | 无Offer无费用' !== $source->post_title ||
		'page' !== $source->post_type || 'publish' !== $source->post_status ) {
		return;
	}
	$complete = true;
	foreach ( array_keys( TARGETS ) as $id ) {
		$backup = get_option( BACKUP . $id );
		if ( $backup ) {
			// A concurrent request may still be between creating the backup and writing the post.
			if ( get_post_field( 'post_modified', $id, 'raw' ) === $backup['post_modified'] ) {
				$complete = false;
			}
		} elseif ( ! import_page( $id, $source->post_content ) ) {
			$complete = false;
		}
	}
	if ( $complete ) {
		add_option( $done, 1 );
	}
}, 99 );

<?php
/**
 * Plugin Name: CSVOPrep homepage translations (December 2026)
 * Description: One-time import of the two translated homepages when an administrator visits the dashboard.
 */

namespace CSVOPrep\HomeTranslations;

defined( 'ABSPATH' ) || exit;

/**
 * Use the translated page's existing blocks, links, artwork and tab controls.
 * The translation rows follow the saved reading order. Reject any structural mismatch.
 */
function translated_content( string $html, array $rows ): ?string {
	$pattern = '~<!--.*?-->(*SKIP)(*F)|(<(h[1-4]|p|ul|a(?=\b[^>]*wp-block-button__link)|span(?=\b[^>]*gb-text))\b[^>]*>)(.*?)(</\2>)~s';
	$index = 0;
	$valid = true;
	$result = preg_replace_callback( $pattern, static function ( $match ) use ( $rows, &$index, &$valid ) {
		list( , $open, $tag, $old, $close ) = $match;
		list( $expected, $text ) = $rows[ $index++ ] ?? array( null, null );
		if ( $tag !== $expected || empty( $text ) ) {
			$valid = false;
			return $match[0];
		}

		if ( 'ul' === $tag ) {
			// The source has more bullets than the old translations. Keep native list-item blocks.
			$items = str_replace( array( '<!-- wp:list-item -->', '<!-- /wp:list-item -->' ), '', $old );
			if ( ! is_array( $text ) || ! preg_match( '~^(?:\s*<li>[^<]*</li>)+\s*$~', $items ) ) {
				$valid = false;
				return $match[0];
			}
			$body = '';
			foreach ( $text as $item ) {
				$body .= '<!-- wp:list-item --><li>' . esc_html( $item ) . '</li><!-- /wp:list-item -->';
			}
		} else {
			// Never remove nested links, media or child blocks.
			if ( ! is_string( $text ) || preg_match( '~<(?!/?strong>|br\s*/?>)~i', $old ) ) {
				$valid = false;
				return $match[0];
			}
			$body = str_replace( "\n", '<br>', esc_html( $text ) );
			if ( preg_match( '~^<strong>[^<]*</strong>$~s', trim( $old ) ) ) {
				$body = '<strong>' . $body . '</strong>';
			}
		}
		return $open . $body . $close;
	}, $html );

	return $valid && 45 === $index && count( $rows ) === $index ? $result : null;
}

function import_page( int $id ): void {
	global $wpdb;
	$language = array( 3891 => 'en', 3893 => 'zh-TW' )[ $id ] ?? null;
	if ( ! $language ) {
		return;
	}
	$key = 'csvoprep_home_before_translation_20261218_' . $id;
	$page = get_post( $id );
	if ( ! $page || 'page' !== $page->post_type || 'publish' !== $page->post_status ||
		'2026-12-15 16:45:55' !== $page->post_modified || get_option( $key ) ||
		! current_user_can( 'edit_post', $id ) || wp_check_post_lock( $id ) ) {
		return;
	}

	$slug = pll_get_post_language( $id );
	$locale = pll_get_post_language( $id, 'locale' );
	if ( ! $slug || $id !== pll_get_post( 2756, $slug ) ||
		( 'zh-TW' === $language ? 'zh_TW' !== $locale : ! str_starts_with( (string) $locale, 'en_' ) ) ) {
		return;
	}

	$copy = wp_json_file_decode( __DIR__ . "/home-translations/$language.json", array( 'associative' => true ) );
	if ( empty( $copy['title'] ) || empty( $copy['content'] ) ) {
		return;
	}
	$content = translated_content( $page->post_content, $copy['content'] );
	if ( ! $content ) {
		return;
	}

	// Retain an exact, non-autoloaded backup. Compare the saved fields again during the write.
	$before = array(
		'ID'            => $id,
		'post_status'   => 'publish',
		'post_modified' => $page->post_modified,
		'post_title'    => $page->post_title,
		'post_content'  => $page->post_content,
	);
	if ( ! add_option( $key, $before, '', false ) ) {
		return;
	}
	$written = $wpdb->update( $wpdb->posts, array(
		'post_title'        => $copy['title'],
		'post_content'      => $content,
		'post_modified'     => current_time( 'mysql' ),
		'post_modified_gmt' => current_time( 'mysql', true ),
	), $before );
	if ( 1 === $written ) {
		clean_post_cache( $id );
		do_action( 'litespeed_purge_post', $id );
	} else {
		delete_option( $key );
	}
}

add_action( 'load-index.php', static function () {
	if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'pll_get_post_language' ) ||
		'csvoprep.com' !== wp_parse_url( site_url(), PHP_URL_HOST ) ) {
		return;
	}
	$source = get_post( 2756 );
	if ( ! $source || '2026-12-17 21:58:05' !== $source->post_modified ||
		'CSVOPrep 面试辅助 | VO辅助 | OA辅导 | 无Offer无费用' !== $source->post_title ||
		'publish' !== $source->post_status || wp_check_post_lock( 2756 ) ) {
		return;
	}
	import_page( 3891 );
	import_page( 3893 );
} );

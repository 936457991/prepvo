<?php
/**
 * Plugin Name: CSVOPrep lightweight image previews
 */
namespace CSVOPrep\Site;

defined( 'ABSPATH' ) || exit;

// Only use the existing WP thumbnail if it is advertised by this exact widget.
// Preserve the original as a link for scanning or saving at full resolution.
function sidebar_code( $html ) {
	if ( ! str_contains( $html, 'wp-image-3269' ) ) {
		return $html;
	}
	return preg_replace_callback( '~<figure\b[^>]*>\s*(<img\b[^>]*>)\s*</figure>~i', static function ( $match ) {
		$image = new \WP_HTML_Tag_Processor( $match[1] );
		if ( ! $image->next_tag( array( 'class_name' => 'wp-image-3269' ) ) ) {
			return $match[0];
		}
		$src = (string) $image->get_attribute( 'src' );
		$small = str_replace( '/2026/07/image-34.png', '/2026/07/image-34-300x294.png', $src );
		if ( $small === $src || ! str_contains( (string) $image->get_attribute( 'srcset' ), $small . ' 300w' ) ) {
			return $match[0];
		}
		$image->set_attribute( 'src', $small );
		$image->set_attribute( 'width', '300' );
		$image->set_attribute( 'height', '294' );
		$image->remove_attribute( 'srcset' );
		$image->remove_attribute( 'sizes' );
		$link = '<a href="' . esc_url( $src ) . '">' . $image->get_updated_html() . '</a>';
		return str_replace( $match[1], $link, $match[0] );
	}, $html );
}
add_filter( 'generate_do_block_element_content', __NAMESPACE__ . '\sidebar_code', 40 );
add_filter( 'widget_block_content', __NAMESPACE__ . '\sidebar_code', 40 );
add_filter( 'widget_text_content', __NAMESPACE__ . '\sidebar_code', 40 );

// Keep separate from LiteSpeed's .png.webp files. Never change attachment
// metadata, download links, social images or the editor's copy of the content.
const PREVIEW_SUFFIX = '.csvoprep.webp';
const PREVIEW_PATH = '~^\d{4}/\d{2}/[^/\\\\\x00]+\.png$~iD';

function preview_tag( $relative ) {
	// All responsive sizes of a screenshot share one cache tag.
	$relative = preg_replace( '~-\d+x\d+(?=\.png$)~i', '', $relative );
	return 'cs-img-' . substr( md5( $relative ), 0, 12 );
}

function preview_url( $url ) {
	if ( ! preg_match( '~\.png$~i', $url ) ) {
		return $url;
	}
	$uploads = wp_get_upload_dir();
	$base = trailingslashit( $uploads['baseurl'] );
	if ( ! str_starts_with( $url, $base ) ) {
		return $url;
	}
	$relative = rawurldecode( substr( $url, strlen( $base ) ) );
	if ( ! preg_match( PREVIEW_PATH, $relative ) ) {
		return $url;
	}
	do_action( 'litespeed_tag_add', preview_tag( $relative ) );
	$file = trailingslashit( $uploads['basedir'] ) . $relative;
	$preview = $file . PREVIEW_SUFFIX;
	if ( is_file( $preview ) && filesize( $preview ) && is_file( $file ) && filemtime( $preview ) >= filemtime( $file ) ) {
		return $url . PREVIEW_SUFFIX;
	}
	return $url;
}

function preview_images( $html ) {
	if ( false === stripos( $html, '.png' ) || is_admin() || is_feed() || wp_is_json_request() ) {
		return $html;
	}
	$images = new \WP_HTML_Tag_Processor( $html );
	while ( $images->next_tag( 'IMG' ) ) {
		if ( $images->has_class( 'wp-image-3269' ) ) {
			continue;
		}
		foreach ( array( 'src', 'srcset' ) as $attr ) {
			$value = $images->get_attribute( $attr );
			if ( ! is_string( $value ) || false === stripos( $value, '.png' ) ) {
				continue;
			}
			$updated = 'src' === $attr ? preview_url( $value ) : preg_replace_callback(
				'~https?://[^\s,]+\.png(?=\s|,|$)~i', static fn( $m ) => preview_url( $m[0] ), $value
			);
			if ( $updated !== $value ) {
				$images->set_attribute( $attr, $updated );
			}
		}
	}
	return $images->get_updated_html();
}
add_filter( 'the_content', __NAMESPACE__ . '\preview_images', 45 );

// Background work only. Bound image size and publish atomically after verifying
// the encoder really produced a smaller WebP of the same dimensions.
function make_preview( $relative ) {
	$base = realpath( wp_get_upload_dir()['basedir'] );
	if ( ! $base || ! preg_match( PREVIEW_PATH, $relative ) ) {
		return;
	}
	$file = trailingslashit( $base ) . $relative;
	$preview = $file . PREVIEW_SUFFIX;
	if ( realpath( $file ) !== $file || ! is_file( $file ) || filesize( $file ) < 16384 || filesize( $file ) > 6 * MB_IN_BYTES ||
		( is_file( $preview ) && filesize( $preview ) && filemtime( $preview ) >= filemtime( $file ) ) ) {
		return;
	}
	$size = wp_getimagesize( $file );
	if ( ! $size || 'image/png' !== $size['mime'] || max( $size[0], $size[1] ) > 1600 ||
		str_contains( (string) file_get_contents( $file, false, null, 0, 65536 ), 'acTL' ) ) {
		return;
	}
	$editor = wp_get_image_editor( $file );
	if ( is_wp_error( $editor ) || is_wp_error( $editor->set_quality( 90 ) ) ) {
		return;
	}
	$temp = $file . '.' . wp_generate_uuid4() . '.webp';
	$saved = $editor->save( $temp, 'image/webp' );
	if ( ! is_wp_error( $saved ) && $temp === $saved['path'] && is_file( $temp ) &&
		$size[0] === $saved['width'] && $size[1] === $saved['height'] && 'image/webp' === wp_get_image_mime( $temp ) &&
		filesize( $temp ) < filesize( $file ) && rename( $temp, $preview ) ) {
		do_action( 'litespeed_purge', preview_tag( $relative ) );
	} elseif ( is_file( $temp ) ) {
		wp_delete_file( $temp );
	}
}

// Retire our derived files alongside their source during media deletion.
add_filter( 'wp_delete_file', static function ( $file ) {
	if ( ! is_string( $file ) || ! preg_match( '~\.png$~i', $file ) ) {
		return $file;
	}
	$base = trailingslashit( wp_get_upload_dir()['basedir'] );
	$relative = substr( $file, strlen( $base ) );
	if ( str_starts_with( $file, $base ) && preg_match( PREVIEW_PATH, $relative ) && is_file( $file . PREVIEW_SUFFIX ) ) {
		wp_delete_file_from_directory( $file . PREVIEW_SUFFIX, $base );
		do_action( 'litespeed_purge', preview_tag( $relative ) );
	}
	return $file;
} );

function attachment_previews( $id ) {
	if ( 3269 === (int) $id || 'image/png' !== get_post_mime_type( $id ) ) {
		return;
	}
	$meta = wp_get_attachment_metadata( $id );
	if ( empty( $meta['file'] ) ) {
		return;
	}
	foreach ( array( 'medium', 'medium_large', 'large' ) as $size ) {
		if ( isset( $meta['sizes'][ $size ]['file'] ) ) {
			make_preview( dirname( $meta['file'] ) . '/' . $meta['sizes'][ $size ]['file'] );
		}
	}
	make_preview( $meta['file'] );
}
add_action( 'csvoprep_attachment_previews', __NAMESPACE__ . '\attachment_previews' );
add_filter( 'wp_generate_attachment_metadata', static function ( $meta, $id ) {
	if ( 'image/png' === get_post_mime_type( $id ) && ! wp_next_scheduled( 'csvoprep_attachment_previews', array( $id ) ) ) {
		wp_schedule_single_event( time() + 30, 'csvoprep_attachment_previews', array( $id ) );
	}
	return $meta;
}, 20, 2 );

// One existing attachment per cron run, newest first. Keep a cursor so a
// missed event does not restart the media library scan.
add_action( 'wp', static function () {
	if ( get_option( 'csvoprep_png_cursor', -1 ) && ! wp_next_scheduled( 'csvoprep_preview_batch' ) ) {
		wp_schedule_single_event( time() + 60, 'csvoprep_preview_batch' );
	}
} );
add_action( 'csvoprep_preview_batch', static function () {
	global $wpdb;
	$cursor = (int) get_option( 'csvoprep_png_cursor', -1 );
	if ( ! $cursor || ! wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
		update_option( 'csvoprep_png_cursor', 0 );
		return;
	}
	$id = (int) $wpdb->get_var( $wpdb->prepare(
		"SELECT ID FROM $wpdb->posts WHERE post_type = 'attachment' AND post_status = 'inherit'
		AND post_mime_type = 'image/png' AND ID < %d ORDER BY ID DESC LIMIT 1",
		$cursor < 0 ? PHP_INT_MAX : $cursor
	) );
	update_option( 'csvoprep_png_cursor', $id );
	if ( $id ) {
		wp_schedule_single_event( time() + 60, 'csvoprep_preview_batch' );
		attachment_previews( $id );
	}
} );

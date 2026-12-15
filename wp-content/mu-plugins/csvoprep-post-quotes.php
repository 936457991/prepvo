<?php
/**
 * Plugin Name: CSVOPrep article styles
 * Description: Reading styles for individual blog posts.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'wp_enqueue_scripts', static function () {
	if ( ! is_singular( 'post' ) ) {
		return;
	}

	wp_enqueue_style(
		'csvoprep-post',
		plugins_url( 'csvoprep-post.css', __FILE__ ),
		array( 'generate-style' ),
		filemtime( __DIR__ . '/csvoprep-post.css' )
	);
}, 30 );

<?php
/**
 * Plugin Name: CSVOPrep article styles
 * Description: Reading styles and collapsible code blocks for individual blog posts.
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
	wp_enqueue_script(
		'csvoprep-post-code',
		plugins_url( 'csvoprep-post-code.js', __FILE__ ),
		array(),
		filemtime( __DIR__ . '/csvoprep-post-code.js' ),
		true
	);
}, 30 );

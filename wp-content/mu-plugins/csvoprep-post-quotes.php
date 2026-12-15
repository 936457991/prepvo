<?php
/**
 * Plugin Name: CSVOPrep reading styles
 * Description: Typography and responsive layouts for posts and non-front pages.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'wp_enqueue_scripts', static function () {
	// Polylang translates the static front page ID for the current language.
	if ( is_front_page() || is_home() || ! is_singular( array( 'post', 'page' ) ) ) {
		return;
	}

	wp_enqueue_style(
		'csvoprep-reading',
		plugins_url( 'csvoprep-reading.css', __FILE__ ),
		array( 'generate-style' ),
		filemtime( __DIR__ . '/csvoprep-reading.css' )
	);
}, 20 );

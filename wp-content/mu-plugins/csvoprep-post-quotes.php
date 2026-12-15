<?php
/**
 * Plugin Name: CSVOPrep article quote styles
 * Description: Keeps quotations compact in article content.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'wp_enqueue_scripts', static function () {
	if ( ! is_singular( 'post' ) ) {
		return;
	}

	wp_add_inline_style( 'generate-style', '
		.single-post .entry-content blockquote {
			margin: 0 0 0.85em;
			padding: 6px 12px;
			border-inline-start: 3px solid #d6d9dc;
			font-size: 0.95em;
			font-style: normal;
			line-height: 1.6;
		}
		.single-post .entry-content blockquote > p {
			margin-block: 0 0.5em;
			font-size: inherit;
			font-style: inherit;
			line-height: inherit;
		}
		.single-post .entry-content blockquote > :last-child {
			margin-block-end: 0;
		}
	' );
}, 20 );
